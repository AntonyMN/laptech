<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_sitemap_xml_returns_valid_xml_response(): void
    {
        $category = Category::create([
            'name' => 'Laptops',
            'slug' => 'laptops',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Lenovo ThinkPad X1 Carbon',
            'slug' => 'lenovo-thinkpad-x1-carbon',
            'description' => 'Flagship ultrabook',
            'price' => 120000,
            'stock' => 5,
            'is_archived' => false,
        ]);

        $blogCat = \App\Models\BlogCategory::create([
            'name' => 'Guides',
            'slug' => 'guides',
        ]);

        $post = BlogPost::create([
            'blog_category_id' => $blogCat->id,
            'title' => 'Top Laptops for Developers in 2026',
            'slug' => 'top-laptops-for-developers-2026',
            'excerpt' => 'Developer buyer guide',
            'content' => 'Full review of developer laptops...',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $serviceCategory = ServiceCategory::create([
            'name' => 'Maintenance',
            'slug' => 'maintenance',
        ]);

        $service = Service::create([
            'service_category_id' => $serviceCategory->id,
            'name' => 'Laptop Dust Cleaning',
            'slug' => 'laptop-dust-cleaning',
            'description' => 'Thermal paste replacement and fan cleaning',
            'features' => ['Thermal Paste', 'Fan Clean'],
            'icon' => 'fas fa-fan',
        ]);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));
        $this->assertNull($response->headers->get('X-Robots-Tag'), 'Sitemap must not send X-Robots-Tag header');

        $content = $response->getContent();
        $xml = simplexml_load_string($content);

        $this->assertNotFalse($xml, 'Sitemap output is not valid XML');
        $this->assertStringContainsString('lenovo-thinkpad-x1-carbon', $content);
        $this->assertStringContainsString('/products/category/laptops', $content);
        $this->assertStringContainsString('top-laptops-for-developers-2026', $content);
        $this->assertStringContainsString('laptop-dust-cleaning', $content);
        $this->assertStringNotContainsString('/compare', $content);
    }

    public function test_sitemap_excludes_out_of_market_products(): void
    {
        $category = Category::create([
            'name' => 'Audio Visual',
            'slug' => 'audio-visual',
        ]);

        Product::create([
            'category_id' => $category->id,
            'name' => 'XDOBO X8 Max',
            'slug' => 'xdobo-x8-max',
            'description' => '100W Bluetooth speaker',
            'price' => 12100,
            'is_archived' => false,
            'is_out_of_market' => false,
        ]);

        Product::create([
            'category_id' => $category->id,
            'name' => 'Discontinued Speaker',
            'slug' => 'discontinued-speaker',
            'description' => 'Old model',
            'price' => 5000,
            'is_archived' => false,
            'is_out_of_market' => true,
        ]);

        $res = $this->get('/sitemap.xml');
        $res->assertOk();
        $this->assertStringContainsString('xdobo-x8-max', $res->getContent());
        $this->assertStringNotContainsString('discontinued-speaker', $res->getContent());
    }

    public function test_sitemap_automatically_updates_when_product_is_added_or_archived(): void
    {
        $category = Category::create([
            'name' => 'Monitors',
            'slug' => 'monitors',
        ]);

        $product1 = Product::create([
            'category_id' => $category->id,
            'name' => 'Dell UltraSharp 27',
            'slug' => 'dell-ultrasharp-27',
            'description' => '4K USB-C monitor',
            'price' => 75000,
            'stock' => 10,
            'is_archived' => false,
        ]);

        // First check
        $res1 = $this->get('/sitemap.xml');
        $this->assertStringContainsString('dell-ultrasharp-27', $res1->getContent());
        $this->assertStringNotContainsString('samsung-odyssey-g9', $res1->getContent());

        // Create a new product - cache should be busted and new product included
        $product2 = Product::create([
            'category_id' => $category->id,
            'name' => 'Samsung Odyssey G9',
            'slug' => 'samsung-odyssey-g9',
            'description' => 'Curved gaming monitor',
            'price' => 180000,
            'stock' => 2,
            'is_archived' => false,
        ]);

        $res2 = $this->get('/sitemap.xml');
        $this->assertStringContainsString('samsung-odyssey-g9', $res2->getContent());

        // Archive product2 - it should be excluded from sitemap
        $product2->update(['is_archived' => true, 'archived_at' => now()]);

        $res3 = $this->get('/sitemap.xml');
        $this->assertStringNotContainsString('samsung-odyssey-g9', $res3->getContent());
        $this->assertStringContainsString('dell-ultrasharp-27', $res3->getContent());
    }

    public function test_sitemap_automatically_updates_with_blog_posts(): void
    {
        $blogCat = \App\Models\BlogCategory::create([
            'name' => 'News',
            'slug' => 'news',
        ]);

        $post = BlogPost::create([
            'blog_category_id' => $blogCat->id,
            'title' => 'Draft Blog Post',
            'slug' => 'draft-blog-post',
            'excerpt' => 'Not published yet',
            'content' => 'Content...',
            'is_published' => false,
        ]);

        // Unpublished post should NOT appear in sitemap
        $res1 = $this->get('/sitemap.xml');
        $this->assertStringNotContainsString('draft-blog-post', $res1->getContent());

        // Publish post - cache should be cleared and post included
        $post->update([
            'is_published' => true,
            'published_at' => now(),
        ]);

        $res2 = $this->get('/sitemap.xml');
        $this->assertStringContainsString('draft-blog-post', $res2->getContent());
    }

    public function test_sitemap_redirects_from_short_url(): void
    {
        $response = $this->get('/sitemap');
        $response->assertRedirect('/sitemap.xml');
        $response->assertStatus(301);
    }
}
