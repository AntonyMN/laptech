<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_homepage_renders_server_side_seo_meta_and_organization_schema(): void
    {
        $res = $this->get('/');
        $res->assertOk();

        $html = $res->getContent();
        $this->assertStringContainsString('Laptech Solutions — Laptops, Servers, Speakers &amp; IT Services in Nairobi', $html);
        $this->assertStringContainsString('<link inertia="canonical" rel="canonical"', $html);
        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringContainsString('+254722964566', $html);
        $this->assertStringContainsString('laptechsolutions.ke@gmail.com', $html);
        $this->assertStringNotContainsString('+254-700-000-000', $html);
        $this->assertStringContainsString('SearchAction', $html);
    }

    public function test_product_page_renders_server_side_meta_and_product_json_ld(): void
    {
        $category = Category::create(['name' => 'Audio Visual', 'slug' => 'audio-visual']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'XDOBO X8 Max',
            'slug' => 'xdobo-x8-max',
            'description' => '<p>100W high-power portable Bluetooth speaker.</p>',
            'price' => 12100,
            'image' => '/images/xdobo/xdobo-x8-max.jpg',
            'status' => 'Brand new',
            'specifications' => ['Brand' => 'XDOBO', 'Output Power' => '100W'],
        ]);

        $res = $this->get("/products/{$product->slug}");
        $res->assertOk();

        $html = $res->getContent();
        $this->assertStringContainsString('<title inertia>XDOBO X8 Max — Laptech Solutions</title>', $html);
        $this->assertStringContainsString('100W high-power portable Bluetooth speaker.', $html);
        $this->assertStringContainsString('/images/xdobo/xdobo-x8-max.jpg', $html);
        $this->assertStringContainsString('"@type":"Product"', $html);
        $this->assertStringContainsString('"priceCurrency":"KES"', $html);
        $this->assertStringContainsString('"price":"12100"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
    }

    public function test_category_slug_route_and_legacy_query_redirect(): void
    {
        $category = Category::create([
            'name' => 'Audio Visual',
            'slug' => 'audio-visual',
            'description' => 'TVs, displays, and Bluetooth speakers.',
        ]);

        Product::create([
            'category_id' => $category->id,
            'name' => 'XDOBO X8 Max',
            'slug' => 'xdobo-x8-max',
            'description' => '100W Bluetooth speaker',
            'price' => 12100,
        ]);

        // Legacy ?category=<id> redirects 301 to /products/category/{slug}
        $legacy = $this->get("/products?category={$category->id}");
        $legacy->assertStatus(301);
        $legacy->assertRedirect(route('products.category', 'audio-visual'));

        // Clean category route returns 200 with category SEO metadata
        $res = $this->get('/products/category/audio-visual');
        $res->assertOk();
        $html = $res->getContent();
        $this->assertStringContainsString('Audio Visual in Nairobi, Kenya — Laptech Solutions', $html);
        $this->assertStringContainsString('CollectionPage', $html);
    }

    public function test_service_and_blog_pages_render_structured_data(): void
    {
        $srvCat = ServiceCategory::create(['name' => 'Infrastructure', 'slug' => 'infrastructure']);
        $service = Service::create([
            'service_category_id' => $srvCat->id,
            'name' => 'Server Room Setup',
            'slug' => 'server-room-setup',
            'description' => 'Enterprise server room architecture.',
        ]);

        $srvRes = $this->get("/services/{$service->slug}");
        $srvRes->assertOk();
        $this->assertStringContainsString('"@type":"Service"', $srvRes->getContent());

        $blogCat = BlogCategory::create(['name' => 'Guides', 'slug' => 'guides']);
        $post = BlogPost::create([
            'blog_category_id' => $blogCat->id,
            'title' => 'Enterprise Server Buyer Guide',
            'slug' => 'enterprise-server-buyer-guide',
            'excerpt' => 'How to size servers for Kenyan SMEs.',
            'content' => '<p>Detailed guide content</p>',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $blogRes = $this->get("/blog/{$post->slug}");
        $blogRes->assertOk();
        $this->assertStringContainsString('"@type":"BlogPosting"', $blogRes->getContent());
    }

    public function test_private_and_utility_routes_render_noindex(): void
    {
        foreach (['/login', '/register', '/compare', '/checkout'] as $path) {
            $res = $this->get($path);
            $res->assertOk();
            $this->assertStringContainsString('content="noindex, nofollow"', $res->getContent(), "Expected noindex on {$path}");
        }
    }
}
