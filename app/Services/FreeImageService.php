<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FreeImageService
{
    /**
     * Search royalty-free stock imagery using Unsplash (when configured) or Wikimedia Commons fallback.
     */
    public function search(string $query, int $limit = 6, int $page = 1): array
    {
        $cleanQuery = trim(preg_replace('/\s+/', ' ', strip_tags($query)) ?? '');
        if ($cleanQuery === '') {
            $cleanQuery = 'modern laptop workspace';
        }

        $unsplashKey = trim((string) (Setting::get('unsplash_access_key') ?: config('services.unsplash.access_key', '')));

        $queriesToTry = [$cleanQuery];
        $words = preg_split('/\s+/', $cleanQuery) ?: [];
        if (count($words) > 3) {
            $queriesToTry[] = implode(' ', array_slice($words, 0, 3));
        }
        if (count($words) > 2) {
            $queriesToTry[] = implode(' ', array_slice($words, 0, 2));
        }

        if ($unsplashKey !== '') {
            foreach (array_values(array_unique($queriesToTry)) as $candidateQuery) {
                $results = $this->searchUnsplash($candidateQuery, $unsplashKey, $limit, $page);
                if (empty($results) && $page > 1) {
                    $results = $this->searchUnsplash($candidateQuery, $unsplashKey, $limit, 1);
                }
                if (! empty($results)) {
                    return $results;
                }
            }
        }

        foreach (array_values(array_unique($queriesToTry)) as $candidateQuery) {
            $results = $this->searchWikimedia($candidateQuery, $limit);
            if (! empty($results)) {
                return $results;
            }
        }

        return [];
    }

    /**
     * Search Unsplash Photos API.
     */
    protected function searchUnsplash(string $query, string $accessKey, int $limit, int $page = 1, string $orientation = 'landscape'): array
    {
        try {
            $resp = Http::timeout(10)
                ->withHeaders([
                    'Accept-Version' => 'v1',
                    'Authorization' => "Client-ID {$accessKey}",
                ])
                ->get('https://api.unsplash.com/search/photos', [
                    'query' => $query,
                    'per_page' => max(1, min($limit, 12)),
                    'page' => max(1, $page),
                    'orientation' => $orientation,
                ]);

            if (! $resp->successful()) {
                Log::warning('Unsplash search failed: ' . $resp->status() . ' ' . $resp->body());
                return [];
            }

            $items = [];
            foreach ($resp->json('results', []) as $photo) {
                $url = $photo['urls']['regular'] ?? ($photo['urls']['small'] ?? null);
                if (! $url) {
                    continue;
                }
                $items[] = [
                    'id' => $photo['id'] ?? Str::random(8),
                    'thumb' => $photo['urls']['small'] ?? $url,
                    'url' => $url,
                    'alt' => $photo['alt_description'] ?? $photo['description'] ?? $query,
                    'credit' => ($photo['user']['name'] ?? 'Unsplash Contributor') . ' / Unsplash',
                    'source' => 'unsplash',
                ];
            }

            return $items;
        } catch (\Throwable $e) {
            Log::warning('Unsplash search exception: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Keyless royalty-free image search fallback via Wikimedia Commons API.
     */
    protected function searchWikimedia(string $query, int $limit): array
    {
        try {
            $resp = Http::timeout(10)
                ->withHeaders(['User-Agent' => 'LaptechSolutions/1.0 (https://laptech.co.ke)'])
                ->get('https://commons.wikimedia.org/w/api.php', [
                    'action' => 'query',
                    'generator' => 'search',
                    'gsrsearch' => $query,
                    'gsrnamespace' => 6,
                    'gsrlimit' => max(4, min($limit * 2, 16)),
                    'prop' => 'imageinfo',
                    'iiprop' => 'url|mime|size',
                    'iiurlwidth' => 1000,
                    'format' => 'json',
                ]);

            if (! $resp->successful()) {
                return [];
            }

            $pages = $resp->json('query.pages', []);
            if (! is_array($pages)) {
                return [];
            }

            $landscape = [];
            $fallback = [];

            foreach ($pages as $page) {
                $info = $page['imageinfo'][0] ?? null;
                if (! $info) {
                    continue;
                }

                $mime = $info['mime'] ?? '';
                if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                    continue;
                }

                $url = $info['thumburl'] ?? $info['url'] ?? null;
                if (! $url) {
                    continue;
                }

                $title = preg_replace('/^File:|\.[a-z0-9]+$/i', '', (string) ($page['title'] ?? $query));
                $entry = [
                    'id' => (string) ($page['pageid'] ?? Str::random(8)),
                    'thumb' => $url,
                    'url' => $url,
                    'alt' => trim(str_replace('_', ' ', (string) $title)),
                    'credit' => 'Wikimedia Commons',
                    'source' => 'wikimedia',
                ];

                $w = (int) ($info['width'] ?? 0);
                $h = (int) ($info['height'] ?? 0);
                if ($w > 0 && $w >= $h) {
                    $landscape[] = $entry;
                } else {
                    $fallback[] = $entry;
                }
            }

            return array_slice(array_merge($landscape, $fallback), 0, $limit);
        } catch (\Throwable $e) {
            Log::warning('Wikimedia image search exception: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Validate that downloaded bytes form a non-blank, usable raster image (JPEG/PNG/WebP).
     */
    public function isValidImageBytes(string $bytes, ?string $contentType = null): bool
    {
        if (strlen($bytes) < 1500) {
            return false;
        }

        if ($contentType !== null && $contentType !== '') {
            $ct = strtolower($contentType);
            if (! str_contains($ct, 'image/') || str_contains($ct, 'svg')) {
                return false;
            }
        }

        if (! extension_loaded('gd')) {
            return true;
        }

        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return false;
        }

        $width = imagesx($img);
        $height = imagesy($img);

        if ($width < 200 || $height < 120) {
            imagedestroy($img);
            return false;
        }

        // Sample a grid across the frame to detect solid/blank placeholder images
        $stepX = max(1, intdiv($width, 10));
        $stepY = max(1, intdiv($height, 10));
        $rVals = [];
        $gVals = [];
        $bVals = [];
        $buckets = [];

        for ($x = 0; $x < $width; $x += $stepX) {
            for ($y = 0; $y < $height; $y += $stepY) {
                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $rVals[] = $r;
                $gVals[] = $g;
                $bVals[] = $b;
                $buckets[intdiv($r, 24) . '_' . intdiv($g, 24) . '_' . intdiv($b, 24)] = true;
            }
        }

        imagedestroy($img);

        if (count($buckets) < 3) {
            return false;
        }

        $stddev = static function (array $vals): float {
            $n = count($vals);
            if ($n <= 1) {
                return 0.0;
            }
            $mean = array_sum($vals) / $n;
            $sumSq = 0.0;
            foreach ($vals as $v) {
                $sumSq += ($v - $mean) ** 2;
            }
            return sqrt($sumSq / $n);
        };

        if ($stddev($rVals) < 3.0 && $stddev($gVals) < 3.0 && $stddev($bVals) < 3.0) {
            return false;
        }

        return true;
    }

    /**
     * Download a remote stock image locally into public/images/... after verifying it is valid and non-blank.
     */
    public function downloadToPublic(string $remoteUrl, string $publicSubdir = 'images/products/ai', string $slugPrefix = 'stock'): ?string
    {
        try {
            $resp = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'LaptechSolutions/1.0 (https://laptech.co.ke)'])
                ->get($remoteUrl);

            $contentType = strtolower((string) $resp->header('Content-Type'));
            if (! $resp->successful() || ! $this->isValidImageBytes($resp->body(), $contentType)) {
                Log::info('Skipped invalid/blank remote image: ' . $remoteUrl);
                return null;
            }

            $ext = match (true) {
                str_contains($contentType, 'png') => 'png',
                str_contains($contentType, 'webp') => 'webp',
                default => 'jpg',
            };

            $filename = Str::slug($slugPrefix ?: 'image') . '_' . Str::random(6) . '.' . $ext;
            $dir = public_path(trim($publicSubdir, '/'));
            if (! File::exists($dir)) {
                File::makeDirectory($dir, 0755, true, true);
            }

            File::put($dir . '/' . $filename, $resp->body());
            app(ImageWatermarkService::class)->applyToFile($dir . '/' . $filename);

            return '/' . trim($publicSubdir, '/') . '/' . $filename;
        } catch (\Throwable $e) {
            Log::warning('Failed downloading stock image: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Download a remote stock image into Laravel public storage disk after verifying it is valid and non-blank.
     */
    public function downloadToStorage(string $remoteUrl, string $diskDir = 'blog', string $slugPrefix = 'blog'): ?string
    {
        try {
            $resp = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'LaptechSolutions/1.0 (https://laptech.co.ke)'])
                ->get($remoteUrl);

            $contentType = strtolower((string) $resp->header('Content-Type'));
            if (! $resp->successful() || ! $this->isValidImageBytes($resp->body(), $contentType)) {
                Log::info('Skipped invalid/blank remote blog image: ' . $remoteUrl);
                return null;
            }

            $ext = match (true) {
                str_contains($contentType, 'png') => 'png',
                str_contains($contentType, 'webp') => 'webp',
                default => 'jpg',
            };

            $path = trim($diskDir, '/') . '/' . Str::slug($slugPrefix ?: 'post') . '_' . Str::random(6) . '.' . $ext;
            Storage::disk('public')->put($path, $resp->body());
            app(ImageWatermarkService::class)->applyToPublicDiskPath($path);

            return '/storage/' . $path;
        } catch (\Throwable $e) {
            Log::warning('Failed storing stock image to disk: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Convenience: search stock providers and persist the first valid, non-blank photo locally.
     */
    public function searchAndSaveProductImage(string $query, string $slugPrefix = 'product', bool $refetch = false): ?string
    {
        $page = $refetch ? random_int(1, 3) : 1;
        foreach (array_unique([$query, 'modern laptop hardware studio']) as $searchQuery) {
            $candidates = $this->search($searchQuery, 10, $page);
            if ($refetch && count($candidates) > 1) {
                shuffle($candidates);
            }
            foreach ($candidates as $candidate) {
                if (! empty($candidate['url'])) {
                    $local = $this->downloadToPublic($candidate['url'], 'images/products/ai', $slugPrefix);
                    if ($local) {
                        return $local;
                    }
                }
            }
        }

        return null;
    }

    public function searchAndSaveBlogImage(string $query, string $slugPrefix = 'blog', bool $refetch = false): ?string
    {
        $page = $refetch ? random_int(1, 3) : 1;
        foreach (array_unique([$query, 'modern technology workspace laptop']) as $searchQuery) {
            $candidates = $this->search($searchQuery, 10, $page);
            if ($refetch && count($candidates) > 1) {
                shuffle($candidates);
            }
            foreach ($candidates as $candidate) {
                if (! empty($candidate['url'])) {
                    $local = $this->downloadToStorage($candidate['url'], 'blog', $slugPrefix);
                    if ($local) {
                        return $local;
                    }
                }
            }
        }

        return null;
    }
}
