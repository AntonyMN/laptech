<?php

namespace App\Console\Commands;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Setting;
use App\Services\GeminiService;
use App\Services\RssFeedService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GenerateDailyBlogPost extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'blog:generate-daily {--force : Run even if auto-blogging is disabled or already ran today}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate a daily AI blog post using RSS feeds (Free Tier) or Google Search Grounding (Pro Tier)';

    /**
     * Execute the console command.
     */
    public function handle(GeminiService $gemini, RssFeedService $rss): int
    {
        $force = (bool) $this->option('force');
        $enabled = filter_var(Setting::get('blog_auto_enabled', false), FILTER_VALIDATE_BOOLEAN);

        if (! $enabled && ! $force) {
            $this->info('Daily auto-blogging is disabled. Use --force to override.');
            return self::SUCCESS;
        }

        if (empty($gemini->getApiKey())) {
            $this->warn('Gemini API key is not configured. Skipping daily blog generation.');
            return self::FAILURE;
        }

        // Prevent duplicate automated runs on the same day unless --force is passed
        $nairobiNow = now('Africa/Nairobi');
        $lastRun = Setting::get('blog_auto_last_run');
        if (! $force && is_array($lastRun) && ! empty($lastRun['date']) && $lastRun['date'] === $nairobiNow->toDateString()) {
            $this->info('Daily blog post already generated today (' . $lastRun['date'] . ').');
            return self::SUCCESS;
        }

        $tier = $gemini->getTier();
        $isPro = $gemini->isProTier();
        $existingTitles = BlogPost::latest()->limit(20)->pluck('title')->toArray();

        $rssItem = null;
        if (! $isPro) {
            $items = $rss->fetchLatestItems(null, 10, true);
            $rssItem = $items[0] ?? null;
        }

        $length = Setting::get('blog_auto_length', 'medium');
        $tone = Setting::get('blog_auto_tone', 'professional');
        $targetMarket = Setting::get('blog_auto_target_market', 'SMEs & Startups');
        $location = Setting::get('blog_auto_location', 'Nairobi, Kenya');
        $expertise = Setting::get('blog_auto_expertise', 'intermediate');
        $availableCategories = BlogCategory::orderBy('name')->pluck('name', 'slug')->all();

        $generated = $gemini->generateStructuredBlogPost([
            'topic' => $rssItem['title'] ?? '',
            'notes' => $rssItem
                ? "Expand thoughtfully on this industry development for our customers in {$location}: {$rssItem['summary']}"
                : "Identify one timely enterprise hardware, laptop, server, backup power, or commercial audio insight for {$targetMarket} in {$location}.",
            'length' => $length,
            'tone' => $tone,
            'target_market' => $targetMarket,
            'location' => $location,
            'expertise' => $expertise,
            'rss_item' => $rssItem,
            'existing_titles' => $existingTitles,
            'categories' => $availableCategories,
            'use_rss' => ! $isPro,
            'date' => $nairobiNow,
        ]);

        if (empty($generated['content']) || empty($generated['title'])) {
            $this->error('Gemini did not return valid structured blog content.');
            return self::FAILURE;
        }

        // Resolve category: explicit setting wins, else AI-matched category slug, else first available
        $categoryId = Setting::get('blog_auto_category_id');
        if (! $categoryId || ! BlogCategory::where('id', $categoryId)->exists()) {
            $matchedCategory = ! empty($generated['category_slug'])
                ? BlogCategory::where('slug', $generated['category_slug'])->first()
                : null;
            $categoryId = $matchedCategory?->id ?: BlogCategory::first()?->id;
            if (! $categoryId) {
                $defaultCat = BlogCategory::create([
                    'name' => 'Hardware Buying Guides',
                    'slug' => 'hardware-buying-guides',
                ]);
                $categoryId = $defaultCat->id;
            }
        }

        // Ensure unique slug
        $baseSlug = Str::slug($generated['slug'] ?: $generated['title']);
        if ($baseSlug === '') {
            $baseSlug = 'ai-insight-' . now()->format('Y-m-d');
        }
        $slug = $baseSlug;
        $counter = 1;
        while (BlogPost::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        // Resolve featured image (Pro -> Imagen, Free -> Unsplash/Wikimedia stock lookup)
        $featuredImage = $gemini->resolveBlogFeaturedImage(
            $generated['title'],
            $generated['image_query'] ?? $generated['title'],
            'auto'
        );

        $autoPublish = filter_var(Setting::get('blog_auto_publish', false), FILTER_VALIDATE_BOOLEAN);
        $hitlMinutes = (int) Setting::get('blog_auto_hitl_minutes', 60);
        $autoPublishAt = (! $autoPublish && $hitlMinutes > 0)
            ? now()->addMinutes($hitlMinutes)
            : null;

        $post = BlogPost::create([
            'blog_category_id' => $categoryId,
            'title' => Str::limit($generated['title'], 250, ''),
            'slug' => $slug,
            'excerpt' => $generated['excerpt'] ?? Str::limit(strip_tags($generated['content']), 155),
            'content' => $generated['content'],
            'featured_image' => $featuredImage,
            'is_published' => $autoPublish,
            'published_at' => $autoPublish ? now() : null,
            'auto_publish_at' => $autoPublishAt,
            'auto_publish_cancelled' => false,
            'ai_generated' => true,
            'source_url' => $generated['source_url'] ?? null,
            'generation_meta' => [
                'tier' => $tier,
                'length' => $length,
                'tone' => $tone,
                'target_market' => $targetMarket,
                'location' => $location,
                'expertise' => $expertise,
                'automated' => true,
                'hitl_minutes' => $autoPublish ? 0 : $hitlMinutes,
                'image_query' => $generated['image_query'] ?? null,
                'observances' => $generated['observances'] ?? [],
            ],
        ]);

        if (! $autoPublish && $autoPublishAt) {
            try {
                event(new \App\Events\BlogDraftReadyForReview($post, $hitlMinutes, $generated['observances'] ?? []));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Failed broadcasting BlogDraftReadyForReview: ' . $e->getMessage());
            }
        }

        Setting::set('blog_auto_last_run', [
            'date' => $nairobiNow->toDateString(),
            'at' => $nairobiNow->toIso8601String(),
            'post_id' => $post->id,
            'post_title' => $post->title,
            'tier' => $tier,
            'published' => $autoPublish,
            'auto_publish_at' => $autoPublishAt?->toIso8601String(),
        ], 'json');

        $statusNote = $autoPublish
            ? 'published'
            : ($autoPublishAt ? "draft with {$hitlMinutes}m HITL countdown" : 'draft');

        $this->info("Created daily AI blog post #{$post->id}: {$post->title} (tier: {$tier}, status: {$statusNote})");

        return self::SUCCESS;
    }
}
