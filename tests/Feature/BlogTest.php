<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BlogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_blog_index_filters_by_search_category_and_archive(): void
    {
        $infra = BlogCategory::create(['name' => 'Infrastructure', 'slug' => 'infrastructure']);
        $security = BlogCategory::create(['name' => 'Cybersecurity', 'slug' => 'cybersecurity']);

        BlogPost::create([
            'blog_category_id' => $infra->id,
            'title' => 'Nairobi Server Rack Checklist',
            'slug' => 'nairobi-server-rack-checklist',
            'excerpt' => 'How to plan cooling and power redundancy.',
            'content' => '<p>Detailed rack sizing notes.</p>',
            'is_published' => true,
            'published_at' => Carbon::create(2026, 12, 15, 9, 0, 0),
        ]);

        BlogPost::create([
            'blog_category_id' => $security->id,
            'title' => 'Endpoint Protection for SMEs',
            'slug' => 'endpoint-protection-smes',
            'excerpt' => 'Securing hybrid teams across Kenya.',
            'content' => '<p>Zero-trust practices for laptops.</p>',
            'is_published' => true,
            'published_at' => Carbon::create(2026, 8, 21, 10, 0, 0),
        ]);

        BlogPost::create([
            'blog_category_id' => $infra->id,
            'title' => 'Draft Should Stay Hidden',
            'slug' => 'draft-hidden',
            'excerpt' => 'Unpublished draft.',
            'content' => '<p>Not live yet.</p>',
            'is_published' => false,
            'published_at' => null,
        ]);

        // All published articles + archives
        $this->get('/blog')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Blog/Index')
                ->has('posts.data', 2)
                ->where('totalPublishedCount', 2)
                ->has('archives', 2)
                ->where('archives.0.key', '2026-12')
                ->where('archives.0.label', 'December 2026')
                ->where('archives.0.count', 1)
                ->where('archives.1.key', '2026-08')
            );

        // Search filter
        $this->get('/blog?search=Redundancy')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('posts.data', 1)
                ->where('posts.data.0.slug', 'nairobi-server-rack-checklist')
                ->where('filters.search', 'Redundancy')
            );

        // Category filter + empty category param safety
        $this->get('/blog?category=cybersecurity')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('posts.data', 1)
                ->where('posts.data.0.slug', 'endpoint-protection-smes')
            );

        $this->get('/blog?category=')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('posts.data', 2));

        // Archive filter
        $this->get('/blog?archive=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('posts.data', 1)
                ->where('posts.data.0.slug', 'endpoint-protection-smes')
                ->where('filters.archive', '2026-08')
            );
    }

    public function test_blog_show_includes_archives_categories_and_recent_posts(): void
    {
        $infra = BlogCategory::create(['name' => 'Infrastructure', 'slug' => 'infrastructure']);

        $first = BlogPost::create([
            'blog_category_id' => $infra->id,
            'title' => 'Primary Article',
            'slug' => 'primary-article',
            'excerpt' => 'Lead excerpt.',
            'content' => '<h2>Section</h2><p>Body paragraph.</p>',
            'is_published' => true,
            'published_at' => Carbon::create(2026, 12, 22, 12, 0, 0),
        ]);

        $second = BlogPost::create([
            'blog_category_id' => $infra->id,
            'title' => 'Older Related Article',
            'slug' => 'older-related-article',
            'excerpt' => 'Second excerpt.',
            'content' => '<p>Another article.</p>',
            'is_published' => true,
            'published_at' => Carbon::create(2026, 8, 10, 12, 0, 0),
        ]);

        $this->get("/blog/{$first->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Blog/Show')
                ->where('post.slug', $first->slug)
                ->has('relatedPosts', 1)
                ->where('relatedPosts.0.slug', $second->slug)
                ->has('recentPosts', 1)
                ->where('recentPosts.0.slug', $second->slug)
                ->has('archives', 2)
                ->has('categories', 1)
                ->where('categories.0.posts_count', 2)
            );
    }

    public function test_admin_can_update_blog_post_via_post_method_spoofing_and_patch(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $infra = BlogCategory::create(['name' => 'Infrastructure', 'slug' => 'infrastructure']);
        $post = BlogPost::create([
            'blog_category_id' => $infra->id,
            'title' => 'Original Title',
            'slug' => 'original-title',
            'excerpt' => 'Original excerpt.',
            'content' => '<p>Original content.</p>',
            'is_published' => true,
            'published_at' => now(),
        ]);

        // Inertia multipart form submission (POST + _method=PATCH)
        $this->actingAs($admin)
            ->post(route('admin.blog-posts.update', $post->id), [
                '_method' => 'PATCH',
                'blog_category_id' => $infra->id,
                'title' => 'Updated Via Spoofed Patch',
                'slug' => 'updated-via-spoofed-patch',
                'excerpt' => 'Updated excerpt.',
                'content' => '<p>Updated content.</p>',
                'is_published' => true,
            ])
            ->assertRedirect(route('admin.blog-posts.index'));

        $this->assertSame('Updated Via Spoofed Patch', $post->fresh()->title);

        // Direct PATCH request also supported
        $this->actingAs($admin)
            ->patch(route('admin.blog-posts.update', $post->id), [
                'blog_category_id' => $infra->id,
                'title' => 'Updated Directly With Patch',
                'slug' => 'updated-directly-with-patch',
                'excerpt' => 'Updated excerpt 2.',
                'content' => '<p>Updated content 2.</p>',
                'is_published' => true,
            ])
            ->assertRedirect(route('admin.blog-posts.index'));

        $this->assertSame('Updated Directly With Patch', $post->fresh()->title);
    }

    public function test_shared_navbar_dropdown_categories_are_included_on_public_pages(): void
    {
        $productCat = Category::create(['name' => 'Laptops', 'slug' => 'laptops']);
        Product::create([
            'category_id' => $productCat->id,
            'name' => 'ThinkPad X1',
            'slug' => 'thinkpad-x1',
            'description' => '<p>Laptop.</p>',
            'price' => 45000,
            'status' => 'Ex-UK',
        ]);

        $serviceCat = ServiceCategory::create(['name' => 'Repairs', 'slug' => 'repairs']);
        Service::create([
            'service_category_id' => $serviceCat->id,
            'name' => 'Motherboard Repair',
            'slug' => 'motherboard-repair',
            'description' => 'Component diagnostics',
        ]);

        $blogCat = BlogCategory::create(['name' => 'Guides', 'slug' => 'guides']);
        BlogPost::create([
            'blog_category_id' => $blogCat->id,
            'title' => 'Buying Guide',
            'slug' => 'buying-guide',
            'excerpt' => 'How to choose.',
            'content' => '<p>Content.</p>',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('navCategories.0.slug', 'laptops')
                ->where('navCategories.0.active_products_count', 1)
                ->where('navServiceCategories.0.slug', 'repairs')
                ->where('navServiceCategories.0.services_count', 1)
                ->where('navBlogCategories.0.slug', 'guides')
                ->where('navBlogCategories.0.posts_count', 1)
            );
    }
}
