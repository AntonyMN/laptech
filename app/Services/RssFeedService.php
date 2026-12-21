<?php

namespace App\Services;

use App\Models\BlogPost;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RssFeedService
{
    /**
     * Default curated technology & East Africa IT feeds for Free-tier news grounding.
     */
    public static function getDefaultFeeds(): array
    {
        return [
            'https://techcrunch.com/feed/',
            'https://www.theverge.com/rss/index.xml',
            'https://feeds.arstechnica.com/arstechnica/technology-lab',
            'https://techweez.com/feed/',
        ];
    }

    /**
     * Get configured RSS feed URLs from settings.
     */
    public function getConfiguredFeeds(): array
    {
        $stored = Setting::get('ai_rss_feeds');

        if (is_array($stored) && ! empty($stored)) {
            return array_values(array_filter(array_map('trim', $stored)));
        }

        if (is_string($stored) && trim($stored) !== '') {
            $decoded = json_decode($stored, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map('trim', $decoded)));
            }
            $lines = preg_split('/[\r\n,]+/', $stored) ?: [];
            $clean = array_values(array_filter(array_map('trim', $lines)));
            if (! empty($clean)) {
                return $clean;
            }
        }

        return self::getDefaultFeeds();
    }

    /**
     * Fetch latest headlines across configured RSS/Atom feeds.
     */
    public function fetchLatestItems(?array $feedUrls = null, int $limit = 15, bool $excludeUsed = true): array
    {
        $feeds = $feedUrls ?: $this->getConfiguredFeeds();
        $allItems = [];

        foreach ($feeds as $feedUrl) {
            if (! filter_var($feedUrl, FILTER_VALIDATE_URL)) {
                continue;
            }
            $items = $this->fetchSingleFeed($feedUrl);
            foreach ($items as $item) {
                $allItems[] = $item;
            }
        }

        if ($excludeUsed && ! empty($allItems)) {
            $usedUrls = BlogPost::whereNotNull('source_url')
                ->pluck('source_url')
                ->flip()
                ->all();

            $allItems = array_values(array_filter(
                $allItems,
                fn ($item) => empty($item['link']) || ! isset($usedUrls[$item['link']])
            ));
        }

        usort($allItems, function ($a, $b) {
            return ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0);
        });

        return array_slice($allItems, 0, $limit);
    }

    /**
     * Fetch and parse a single RSS/Atom XML feed with 30-minute caching.
     */
    protected function fetchSingleFeed(string $feedUrl): array
    {
        $cacheKey = 'rss_feed_' . md5($feedUrl);

        return Cache::remember($cacheKey, 1800, function () use ($feedUrl) {
            try {
                $resp = Http::timeout(10)
                    ->withHeaders(['User-Agent' => 'LaptechSolutionsBot/1.0 (+https://laptech.co.ke)'])
                    ->get($feedUrl);

                if (! $resp->successful() || empty($resp->body())) {
                    return [];
                }

                $prevErrors = libxml_use_internal_errors(true);
                $xml = simplexml_load_string($resp->body(), 'SimpleXMLElement', LIBXML_NOCDATA);
                libxml_clear_errors();
                libxml_use_internal_errors($prevErrors);

                if (! $xml) {
                    return [];
                }

                $sourceHost = parse_url($feedUrl, PHP_URL_HOST) ?: 'RSS Feed';
                $items = [];

                // RSS 2.0 format
                if (isset($xml->channel->item)) {
                    $sourceName = trim((string) ($xml->channel->title ?? $sourceHost));
                    foreach ($xml->channel->item as $entry) {
                        $title = trim(html_entity_decode(strip_tags((string) ($entry->title ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $link = trim((string) ($entry->link ?? ''));
                        $summaryRaw = (string) ($entry->description ?? '');
                        $summary = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($summaryRaw), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
                        $pubDate = trim((string) ($entry->pubDate ?? ''));

                        if ($title === '' || $link === '') {
                            continue;
                        }

                        $ts = $pubDate ? (strtotime($pubDate) ?: time()) : time();
                        $items[] = [
                            'title' => $title,
                            'link' => $link,
                            'summary' => mb_substr($summary, 0, 320),
                            'source' => $sourceName,
                            'published_at' => Carbon::createFromTimestamp($ts)->toDateTimeString(),
                            'timestamp' => $ts,
                        ];
                    }
                }
                // Atom format
                elseif (isset($xml->entry)) {
                    $sourceName = trim((string) ($xml->title ?? $sourceHost));
                    foreach ($xml->entry as $entry) {
                        $title = trim(html_entity_decode(strip_tags((string) ($entry->title ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $link = '';
                        foreach ($entry->link as $lnk) {
                            $attrs = $lnk->attributes();
                            if (! empty($attrs['href'])) {
                                $link = (string) $attrs['href'];
                                break;
                            }
                        }
                        $summaryRaw = (string) ($entry->summary ?? $entry->content ?? '');
                        $summary = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($summaryRaw), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
                        $pubDate = trim((string) ($entry->updated ?? $entry->published ?? ''));

                        if ($title === '' || $link === '') {
                            continue;
                        }

                        $ts = $pubDate ? (strtotime($pubDate) ?: time()) : time();
                        $items[] = [
                            'title' => $title,
                            'link' => $link,
                            'summary' => mb_substr($summary, 0, 320),
                            'source' => $sourceName,
                            'published_at' => Carbon::createFromTimestamp($ts)->toDateTimeString(),
                            'timestamp' => $ts,
                        ];
                    }
                }

                return array_slice($items, 0, 10);
            } catch (\Throwable $e) {
                Log::warning("RSS feed fetch failed for {$feedUrl}: " . $e->getMessage());
                return [];
            }
        });
    }
}
