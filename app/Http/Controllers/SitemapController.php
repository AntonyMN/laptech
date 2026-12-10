<?php

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use App\Support\SeoBuilder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    public const CACHE_KEY = 'sitemap_xml';

    /**
     * Clear the cached sitemap XML.
     */
    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Return the dynamic sitemap XML.
     */
    public function index(Request $request): Response
    {
        if ($request->has('refresh') || $request->has('fresh') || app()->environment('testing')) {
            self::clearCache();
        }

        $xml = Cache::remember(self::CACHE_KEY, 3600, function () {
            return $this->generateSitemapXml();
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Generate the XML string for all indexable URLs.
     */
    protected function generateSitemapXml(): string
    {
        $baseUrl = $this->resolveBaseUrl();

        $urls = [];

        // 1. Static Core Landing & Hub Pages
        $urls[] = [
            'loc' => $baseUrl,
            'lastmod' => now()->format('Y-m-d'),
            'changefreq' => 'daily',
            'priority' => '1.0',
        ];

        $latestProductUpdate = Product::storefront()->max('updated_at');
        $urls[] = [
            'loc' => "{$baseUrl}/products",
            'lastmod' => $latestProductUpdate ? Carbon::parse($latestProductUpdate)->format('Y-m-d') : now()->format('Y-m-d'),
            'changefreq' => 'daily',
            'priority' => '0.9',
        ];

        $latestServiceUpdate = Service::max('updated_at');
        $urls[] = [
            'loc' => "{$baseUrl}/services",
            'lastmod' => $latestServiceUpdate ? Carbon::parse($latestServiceUpdate)->format('Y-m-d') : now()->format('Y-m-d'),
            'changefreq' => 'weekly',
            'priority' => '0.8',
        ];

        $latestBlogUpdate = BlogPost::where('is_published', true)->max('updated_at');
        $urls[] = [
            'loc' => "{$baseUrl}/blog",
            'lastmod' => $latestBlogUpdate ? Carbon::parse($latestBlogUpdate)->format('Y-m-d') : now()->format('Y-m-d'),
            'changefreq' => 'daily',
            'priority' => '0.8',
        ];

        $urls[] = [
            'loc' => "{$baseUrl}/quotes/create",
            'lastmod' => null,
            'changefreq' => 'monthly',
            'priority' => '0.7',
        ];

        // 2. Active Storefront Categories
        $categories = Category::has('activeProducts')
            ->withMax('activeProducts', 'updated_at')
            ->orderBy('name')
            ->get();

        foreach ($categories as $category) {
            $lastmod = $category->active_products_max_updated_at
                ? Carbon::parse($category->active_products_max_updated_at)->format('Y-m-d')
                : optional($category->updated_at)->format('Y-m-d');

            $urls[] = [
                'loc' => "{$baseUrl}/products/category/{$category->slug}",
                'lastmod' => $lastmod,
                'changefreq' => 'daily',
                'priority' => '0.8',
            ];
        }

        // 3. Dynamic Storefront Products (non-archived AND in-market)
        $products = Product::storefront()
            ->select('name', 'slug', 'image', 'is_featured', 'updated_at', 'created_at')
            ->orderBy('updated_at', 'desc')
            ->get();

        foreach ($products as $product) {
            $lastmod = ($product->updated_at ?? $product->created_at)?->format('Y-m-d');
            $imageUrl = $this->formatImageUrl($product->image, $baseUrl);

            $urls[] = [
                'loc' => "{$baseUrl}/products/{$product->slug}",
                'lastmod' => $lastmod,
                'changefreq' => 'weekly',
                'priority' => $product->is_featured ? '0.9' : '0.8',
                'image' => $imageUrl,
                'image_title' => $product->name,
            ];
        }

        // 4. Dynamic Published Blog Posts
        $posts = BlogPost::where('is_published', true)
            ->select('title', 'slug', 'featured_image', 'published_at', 'updated_at', 'created_at')
            ->orderBy('published_at', 'desc')
            ->get();

        foreach ($posts as $post) {
            $lastmod = ($post->updated_at ?? $post->published_at ?? $post->created_at)?->format('Y-m-d');
            $imageUrl = $this->formatImageUrl($post->featured_image, $baseUrl);

            $urls[] = [
                'loc' => "{$baseUrl}/blog/{$post->slug}",
                'lastmod' => $lastmod,
                'changefreq' => 'weekly',
                'priority' => '0.7',
                'image' => $imageUrl,
                'image_title' => $post->title,
            ];
        }

        // 5. Dynamic Services
        $services = Service::select('name', 'slug', 'updated_at', 'created_at')
            ->orderBy('updated_at', 'desc')
            ->get();

        foreach ($services as $service) {
            $lastmod = ($service->updated_at ?? $service->created_at)?->format('Y-m-d');

            $urls[] = [
                'loc' => "{$baseUrl}/services/{$service->slug}",
                'lastmod' => $lastmod,
                'changefreq' => 'monthly',
                'priority' => '0.7',
            ];
        }

        return view('sitemap', [
            'urls' => $urls,
        ])->render();
    }

    /**
     * Resolve the canonical base URL (https://laptech.co.ke in production).
     */
    protected function resolveBaseUrl(): string
    {
        return SeoBuilder::baseUrl(request());
    }

    /**
     * Ensure image URLs are fully qualified and valid.
     */
    protected function formatImageUrl(?string $image, string $baseUrl): ?string
    {
        if (empty($image)) {
            return null;
        }

        if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
            return $image;
        }

        return $baseUrl . '/' . ltrim($image, '/');
    }
}
