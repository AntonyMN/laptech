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
    public function search(string $query, int $limit = 6): array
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
                $results = $this->searchUnsplash($candidateQuery, $unsplashKey, $limit);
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
    protected function searchUnsplash(string $query, string $accessKey, int $limit): array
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
            $items = [];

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
                $items[] = [
                    'id' => (string) ($page['pageid'] ?? Str::random(8)),
                    'thumb' => $url,
                    'url' => $url,
                    'alt' => trim(str_replace('_', ' ', (string) $title)),
                    'credit' => 'Wikimedia Commons',
                    'source' => 'wikimedia',
                ];

                if (count($items) >= $limit) {
                    break;
                }
            }

            return $items;
        } catch (\Throwable $e) {
            Log::warning('Wikimedia image search exception: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Download a remote stock image locally into either public/images/... or storage/app/public/...
     */
    public function downloadToPublic(string $remoteUrl, string $publicSubdir = 'images/products/ai', string $slugPrefix = 'stock'): ?string
    {
        try {
            $resp = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'LaptechSolutions/1.0 (https://laptech.co.ke)'])
                ->get($remoteUrl);

            if (! $resp->successful() || empty($resp->body())) {
                return null;
            }

            $contentType = strtolower((string) $resp->header('Content-Type'));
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
     * Download a remote stock image into Laravel public storage disk (e.g. for blog posts).
     */
    public function downloadToStorage(string $remoteUrl, string $diskDir = 'blog', string $slugPrefix = 'blog'): ?string
    {
        try {
            $resp = Http::timeout(20)
                ->withHeaders(['User-Agent' => 'LaptechSolutions/1.0 (https://laptech.co.ke)'])
                ->get($remoteUrl);

            if (! $resp->successful() || empty($resp->body())) {
                return null;
            }

            $contentType = strtolower((string) $resp->header('Content-Type'));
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
     * Convenience: search stock providers and persist the top valid photo locally.
     */
    public function searchAndSaveProductImage(string $query, string $slugPrefix = 'product'): ?string
    {
        $candidates = $this->search($query, 4);
        foreach ($candidates as $candidate) {
            if (! empty($candidate['url'])) {
                $local = $this->downloadToPublic($candidate['url'], 'images/products/ai', $slugPrefix);
                if ($local) {
                    return $local;
                }
            }
        }

        return null;
    }

    public function searchAndSaveBlogImage(string $query, string $slugPrefix = 'blog'): ?string
    {
        $candidates = $this->search($query, 4);
        foreach ($candidates as $candidate) {
            if (! empty($candidate['url'])) {
                $local = $this->downloadToStorage($candidate['url'], 'blog', $slugPrefix);
                if ($local) {
                    return $local;
                }
            }
        }

        return null;
    }
}
