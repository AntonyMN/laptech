<?php

namespace App\Support;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Http\Request;

class SeoBuilder
{
    public const BRAND_NAME = 'Laptech Solutions';

    /**
     * Resolve the canonical production-safe base URL (never www or localhost in production).
     */
    public static function baseUrl(?Request $request = null): string
    {
        $request ??= request();
        $host = $request?->getHost() ?? '';

        if ($host && (str_contains($host, 'laptech.co.ke'))) {
            return 'https://laptech.co.ke';
        }

        $appUrl = config('app.url');
        if (!empty($appUrl) && !str_contains($appUrl, 'localhost') && !str_contains($appUrl, '127.0.0.1')) {
            return str_replace('://www.laptech.co.ke', '://laptech.co.ke', rtrim($appUrl, '/'));
        }

        if ($request && $request->getSchemeAndHttpHost()) {
            return rtrim($request->getSchemeAndHttpHost(), '/');
        }

        return 'https://laptech.co.ke';
    }

    /**
     * Resolve a fully-qualified image URL with the branded 1200x630 Open Graph fallback.
     */
    public static function imageUrl(?string $path, string $baseUrl): string
    {
        if (empty($path)) {
            return "{$baseUrl}/images/og-cover.jpg";
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return $baseUrl . '/' . ltrim($path, '/');
    }

    /**
     * Strip HTML and normalize whitespace for meta descriptions.
     */
    public static function cleanText(?string $html, int $limit = 160): string
    {
        $text = strip_tags((string) $html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text) ?? '';
        $text = trim($text);

        if ($limit > 0 && mb_strlen($text) > $limit) {
            return rtrim(mb_substr($text, 0, $limit - 1)) . '…';
        }

        return $text;
    }

    /**
     * Core Organization + LocalStore JSON-LD schema.
     */
    public static function organizationSchema(string $baseUrl): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => ['Organization', 'ComputerStore'],
            'name' => self::BRAND_NAME,
            'url' => $baseUrl,
            'logo' => "{$baseUrl}/images/logo.png",
            'image' => "{$baseUrl}/images/og-cover.jpg",
            'description' => 'Premier store for laptops, enterprise servers, audio-visual speakers, networking hardware, and expert IT services in Nairobi, Kenya.',
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => 'Lyric House, 7th Floor, Kimathi Street',
                'addressLocality' => 'Nairobi',
                'addressCountry' => 'KE',
            ],
            'telephone' => '+254722964566',
            'email' => 'laptechsolutions.ke@gmail.com',
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'telephone' => '+254-722-964566',
                'contactType' => 'sales',
                'email' => 'laptechsolutions.ke@gmail.com',
                'areaServed' => 'KE',
            ],
        ];
    }

    /**
     * WebSite schema with SearchAction for site search box eligibility.
     */
    public static function websiteSchema(string $baseUrl): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => self::BRAND_NAME,
            'url' => $baseUrl,
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => "{$baseUrl}/products?search={search_term_string}",
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * BreadcrumbList schema builder.
     */
    public static function breadcrumbSchema(array $items): array
    {
        $list = [];
        foreach (array_values($items) as $index => $item) {
            $entry = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $item['name'],
            ];
            if (!empty($item['url'])) {
                $entry['item'] = $item['url'];
            }
            $list[] = $entry;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $list,
        ];
    }

    public static function forHome(?Request $request = null): array
    {
        $baseUrl = self::baseUrl($request);

        return [
            'title' => 'Laptech Solutions — Laptops, Servers, Speakers & IT Services in Nairobi',
            'description' => 'Shop quality laptops, enterprise servers, XDOBO speakers, desktops, monitors, and expert IT services at Laptech Solutions, Nairobi. Nationwide delivery across Kenya.',
            'keywords' => 'Laptech Solutions, laptops Nairobi, enterprise servers Kenya, XDOBO Bluetooth speakers Kenya, refurbished laptops, IT services Nairobi, monitors, Logitech accessories',
            'canonical' => $baseUrl,
            'robots' => 'index, follow',
            'ogType' => 'website',
            'image' => "{$baseUrl}/images/og-cover.jpg",
            'schemas' => [
                self::organizationSchema($baseUrl),
                self::websiteSchema($baseUrl),
            ],
        ];
    }

    public static function forProducts(?Category $category = null, ?Request $request = null): array
    {
        $baseUrl = self::baseUrl($request);
        $pageNum = (int) ($request?->input('page', 1) ?? 1);

        if ($category) {
            $basePath = "{$baseUrl}/products/category/{$category->slug}";
            $canonical = $pageNum > 1 ? "{$basePath}?page={$pageNum}" : $basePath;
            $title = "{$category->name} in Nairobi, Kenya — Laptech Solutions";
            $desc = self::cleanText($category->description, 155);
            if (mb_strlen($desc) < 40) {
                $desc = "Shop {$category->name} at Laptech Solutions in Nairobi, Kenya. Brand new & certified hardware with genuine warranty and nationwide delivery.";
            }

            $breadcrumbs = [
                ['name' => 'Home', 'url' => $baseUrl],
                ['name' => 'Shop', 'url' => "{$baseUrl}/products"],
                ['name' => $category->name, 'url' => $basePath],
            ];
        } else {
            $basePath = "{$baseUrl}/products";
            $canonical = $pageNum > 1 ? "{$basePath}?page={$pageNum}" : $basePath;
            $title = 'Shop Laptops, Servers, Audio & Accessories | Laptech Solutions';
            $desc = 'Browse brand new and certified refurbished laptops, enterprise servers, XDOBO speakers, monitors, and IT accessories in Nairobi with nationwide delivery.';

            $breadcrumbs = [
                ['name' => 'Home', 'url' => $baseUrl],
                ['name' => 'Shop', 'url' => $basePath],
            ];
        }

        // Prevent indexing infinite internal search/filter combinations
        $hasFacetParams = $request && ($request->filled('search') || $request->filled('min_price') || $request->filled('max_price') || $request->filled('sort') || $request->filled('status'));

        return [
            'title' => $title,
            'description' => $desc,
            'keywords' => $category
                ? "{$category->name}, {$category->name} Kenya, buy {$category->name} Nairobi, Laptech Solutions"
                : 'Laptech Solutions shop, laptops Kenya, servers Nairobi, Bluetooth speakers Kenya, monitors, IT hardware',
            'canonical' => $canonical,
            'robots' => $hasFacetParams ? 'noindex, follow' : 'index, follow',
            'ogType' => 'website',
            'image' => "{$baseUrl}/images/og-cover.jpg",
            'schemas' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => $title,
                    'description' => $desc,
                    'url' => $canonical,
                ],
                self::breadcrumbSchema($breadcrumbs),
            ],
        ];
    }

    public static function forProduct(Product $product, ?Request $request = null): array
    {
        $baseUrl = self::baseUrl($request);
        $canonical = "{$baseUrl}/products/{$product->slug}";
        $image = self::imageUrl($product->image, $baseUrl);
        $title = "{$product->name} — Laptech Solutions";
        $desc = self::cleanText($product->description, 160);
        if ($desc === '') {
            $desc = "Buy {$product->name} at Laptech Solutions in Nairobi, Kenya. Genuine quality hardware with warranty and nationwide delivery.";
        }

        $brand = $product->specifications['Brand'] ?? null;
        if (!$brand && preg_match('/^(XDOBO|SINOBAND|BMTL|Logitech|Dell|HP|HPE|Lenovo|ASUS|Cisco|Microsoft|LG)\b/i', $product->name, $m)) {
            $brand = strtoupper($m[1]) === 'XDOBO' || strtoupper($m[1]) === 'SINOBAND' || strtoupper($m[1]) === 'BMTL' || strtoupper($m[1]) === 'HPE' || strtoupper($m[1]) === 'LG' || strtoupper($m[1]) === 'HP' || strtoupper($m[1]) === 'ASUS'
                ? strtoupper($m[1])
                : ucfirst(strtolower($m[1]));
        }

        $condition = $product->status === 'Brand new'
            ? 'https://schema.org/NewCondition'
            : 'https://schema.org/RefurbishedCondition';

        $productSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'description' => $desc,
            'image' => [$image],
            'sku' => $product->slug,
            'url' => $canonical,
            'offers' => [
                '@type' => 'Offer',
                'url' => $canonical,
                'priceCurrency' => 'KES',
                'price' => (string) $product->price,
                'availability' => 'https://schema.org/InStock',
                'itemCondition' => $condition,
                'seller' => [
                    '@type' => 'Organization',
                    'name' => self::BRAND_NAME,
                ],
            ],
        ];

        if ($brand) {
            $productSchema['brand'] = [
                '@type' => 'Brand',
                'name' => $brand,
            ];
        }

        if ($product->category) {
            $productSchema['category'] = $product->category->name;
        }

        $breadcrumbs = [
            ['name' => 'Home', 'url' => $baseUrl],
            ['name' => 'Shop', 'url' => "{$baseUrl}/products"],
        ];
        if ($product->category) {
            $breadcrumbs[] = [
                'name' => $product->category->name,
                'url' => "{$baseUrl}/products/category/{$product->category->slug}",
            ];
        }
        $breadcrumbs[] = ['name' => $product->name, 'url' => $canonical];

        return [
            'title' => $title,
            'description' => $desc,
            'keywords' => trim("{$product->name}, " . ($product->category?->name ?? '') . ', Laptech Solutions, Nairobi, Kenya', ', '),
            'canonical' => $canonical,
            'robots' => 'index, follow',
            'ogType' => 'product',
            'image' => $image,
            'schemas' => [
                $productSchema,
                self::breadcrumbSchema($breadcrumbs),
            ],
        ];
    }

    public static function forServices(?Request $request = null): array
    {
        $baseUrl = self::baseUrl($request);
        $canonical = "{$baseUrl}/services";

        return [
            'title' => 'IT Services — Repair, Infrastructure & Support | Laptech Solutions',
            'description' => 'Professional IT services including server room setup, laptop & PC repair, network architecture, CCTV security, and managed IT support in Nairobi, Kenya.',
            'keywords' => 'IT services Nairobi, computer repair Kenya, server setup Nairobi, CCTV installation, managed IT services, Laptech Solutions',
            'canonical' => $canonical,
            'robots' => 'index, follow',
            'ogType' => 'website',
            'image' => "{$baseUrl}/images/og-cover.jpg",
            'schemas' => [
                self::breadcrumbSchema([
                    ['name' => 'Home', 'url' => $baseUrl],
                    ['name' => 'Services', 'url' => $canonical],
                ]),
            ],
        ];
    }

    public static function forService(Service $service, ?Request $request = null): array
    {
        $baseUrl = self::baseUrl($request);
        $canonical = "{$baseUrl}/services/{$service->slug}";
        $title = "{$service->name} — Laptech Solutions IT Services";
        $desc = self::cleanText($service->description, 160)
            ?: "Professional {$service->name} services delivered by certified Laptech Solutions technicians in Nairobi, Kenya.";

        return [
            'title' => $title,
            'description' => $desc,
            'keywords' => "{$service->name}, IT services Nairobi, Kenya, Laptech Solutions",
            'canonical' => $canonical,
            'robots' => 'index, follow',
            'ogType' => 'website',
            'image' => "{$baseUrl}/images/og-cover.jpg",
            'schemas' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Service',
                    'name' => $service->name,
                    'description' => $desc,
                    'url' => $canonical,
                    'areaServed' => [
                        '@type' => 'Country',
                        'name' => 'Kenya',
                    ],
                    'provider' => [
                        '@type' => 'Organization',
                        'name' => self::BRAND_NAME,
                        'url' => $baseUrl,
                    ],
                ],
                self::breadcrumbSchema([
                    ['name' => 'Home', 'url' => $baseUrl],
                    ['name' => 'Services', 'url' => "{$baseUrl}/services"],
                    ['name' => $service->name, 'url' => $canonical],
                ]),
            ],
        ];
    }

    public static function forBlog(?Request $request = null): array
    {
        $baseUrl = self::baseUrl($request);
        $canonical = "{$baseUrl}/blog";

        return [
            'title' => 'Blog — Tech Tips, Guides & News | Laptech Solutions',
            'description' => 'Buying guides, IT infrastructure insights, audio reviews, and hardware tips from Laptech Solutions in Nairobi, Kenya.',
            'keywords' => 'Laptech Solutions blog, tech buying guide Kenya, laptop tips Nairobi, server architecture',
            'canonical' => $canonical,
            'robots' => 'index, follow',
            'ogType' => 'website',
            'image' => "{$baseUrl}/images/og-cover.jpg",
            'schemas' => [
                self::breadcrumbSchema([
                    ['name' => 'Home', 'url' => $baseUrl],
                    ['name' => 'Blog', 'url' => $canonical],
                ]),
            ],
        ];
    }

    public static function forBlogPost(BlogPost $post, ?Request $request = null): array
    {
        $baseUrl = self::baseUrl($request);
        $canonical = "{$baseUrl}/blog/{$post->slug}";
        $image = self::imageUrl($post->featured_image, $baseUrl);
        $title = "{$post->title} — Laptech Solutions Blog";
        $desc = self::cleanText($post->excerpt ?: $post->content, 160) ?: $post->title;

        return [
            'title' => $title,
            'description' => $desc,
            'keywords' => trim("{$post->title}, " . ($post->category?->name ?? '') . ', Laptech Solutions Blog, Kenya', ', '),
            'canonical' => $canonical,
            'robots' => 'index, follow',
            'ogType' => 'article',
            'image' => $image,
            'schemas' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BlogPosting',
                    'headline' => $post->title,
                    'description' => $desc,
                    'image' => [$image],
                    'mainEntityOfPage' => $canonical,
                    'datePublished' => optional($post->published_at ?? $post->created_at)->toIso8601String(),
                    'dateModified' => optional($post->updated_at ?? $post->published_at ?? $post->created_at)->toIso8601String(),
                    'author' => [
                        '@type' => 'Organization',
                        'name' => self::BRAND_NAME,
                    ],
                    'publisher' => [
                        '@type' => 'Organization',
                        'name' => self::BRAND_NAME,
                        'logo' => [
                            '@type' => 'ImageObject',
                            'url' => "{$baseUrl}/images/logo.png",
                        ],
                    ],
                ],
                self::breadcrumbSchema([
                    ['name' => 'Home', 'url' => $baseUrl],
                    ['name' => 'Blog', 'url' => "{$baseUrl}/blog"],
                    ['name' => $post->title, 'url' => $canonical],
                ]),
            ],
        ];
    }

    public static function forQuotes(?Request $request = null): array
    {
        $baseUrl = self::baseUrl($request);
        $canonical = "{$baseUrl}/quotes/create";

        return [
            'title' => 'Request a Quote — Laptech Solutions',
            'description' => 'Get a tailored hardware or IT services quote from Laptech Solutions in Nairobi, Kenya. Response within 24 hours.',
            'keywords' => 'IT quote Nairobi, laptop bulk quote Kenya, server deployment quote, Laptech Solutions',
            'canonical' => $canonical,
            'robots' => 'index, follow',
            'ogType' => 'website',
            'image' => "{$baseUrl}/images/og-cover.jpg",
            'schemas' => [
                self::breadcrumbSchema([
                    ['name' => 'Home', 'url' => $baseUrl],
                    ['name' => 'Request a Quote', 'url' => $canonical],
                ]),
            ],
        ];
    }

    /**
     * Fallback SEO resolver for non-catalog / auth / private / utility routes.
     */
    public static function forRequest(?Request $request = null): array
    {
        $request ??= request();
        $baseUrl = self::baseUrl($request);
        $path = trim($request?->path() ?? '', '/');

        $isPrivate = $path !== '' && preg_match(
            '#^(admin|login|register|forgot-password|reset-password|verify-email|confirm-password|checkout|orders|compare|wishlist|dashboard|profile)(/|$)#i',
            $path
        );

        $canonical = $path === '' ? $baseUrl : "{$baseUrl}/{$path}";

        return [
            'title' => 'Laptech Solutions — Laptops, Servers, Speakers & IT Services in Nairobi',
            'description' => 'Laptech Solutions is your premier store for laptops, enterprise servers, audio-visual gear, and precision IT services in Nairobi, Kenya.',
            'keywords' => 'Laptech Solutions, laptops, enterprise servers, speakers, networking, IT services, Nairobi, Kenya',
            'canonical' => $canonical,
            'robots' => $isPrivate ? 'noindex, nofollow' : 'index, follow',
            'ogType' => 'website',
            'image' => "{$baseUrl}/images/og-cover.jpg",
            'schemas' => $isPrivate ? [] : [self::organizationSchema($baseUrl)],
        ];
    }
}
