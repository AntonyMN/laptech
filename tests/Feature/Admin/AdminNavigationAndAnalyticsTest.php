<?php

namespace Tests\Feature\Admin;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminNavigationAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->admin->assignRole('admin');
    }

    public function test_public_page_views_and_referrers_are_tracked_while_admin_routes_are_excluded(): void
    {
        // Google search referral on mobile
        $this->withHeaders([
            'Referer' => 'https://www.google.com/search?q=laptops+nairobi',
            'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) Mobile Safari/537.36',
        ])->get('/')->assertOk();

        // Direct visit to products page (explicitly clear persistent test header)
        $this->withHeaders([
            'Referer' => '',
            'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36',
        ])->get('/products')->assertOk();

        // Admin & sitemap routes must NOT pollute public page_views
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
        $this->get('/sitemap.xml')->assertOk();

        $this->assertDatabaseCount('page_views', 2);

        $homeView = PageView::where('path', '/')->firstOrFail();
        $this->assertSame('welcome', $homeView->route_name);
        $this->assertSame('google.com', $homeView->referrer_host);
        $this->assertSame('https://www.google.com/search?q=laptops+nairobi', $homeView->referrer);
        $this->assertSame('mobile', $homeView->device_type);

        $productsView = PageView::where('path', '/products')->firstOrFail();
        $this->assertSame('products.index', $productsView->route_name);
        $this->assertSame('Direct / Bookmark', $productsView->referrer_host);
        $this->assertSame('desktop', $productsView->device_type);
    }

    public function test_admin_analytics_dashboard_and_page_views_endpoints_return_filtered_data(): void
    {
        PageView::create([
            'path' => '/blog/nairobi-server-guide',
            'route_name' => 'blog.show',
            'referrer' => 'https://linkedin.com/feed',
            'referrer_host' => 'linkedin.com',
            'ip_address' => '197.232.10.1',
            'device_type' => 'desktop',
        ]);

        PageView::create([
            'path' => '/products',
            'route_name' => 'products.index',
            'referrer' => null,
            'referrer_host' => 'Direct / Bookmark',
            'ip_address' => '197.232.10.2',
            'device_type' => 'mobile',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Analytics/Index')
                ->where('summary.total_views', 2)
                ->where('summary.unique_visitors', 2)
                ->has('topPages', 2)
                ->has('topReferrers', 2)
                ->has('dailyTrend', 14)
                ->has('views.data', 2)
            );

        $this->actingAs($this->admin)
            ->get(route('admin.analytics.index', ['search' => 'linkedin']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_views', 1)
                ->has('views.data', 1)
                ->where('views.data.0.referrer_host', 'linkedin.com')
            );

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Dashboard')
                ->where('analytics.views_7d', 2)
                ->has('analytics.top_pages', 2)
                ->has('analytics.top_referrers', 2)
            );
    }

    public function test_admin_blogs_services_orders_quotes_and_audit_support_search_and_pagination(): void
    {
        $blogCat = BlogCategory::create(['name' => 'Security', 'slug' => 'security']);
        BlogPost::create([
            'blog_category_id' => $blogCat->id,
            'title' => 'Firewall Hardening Guide',
            'slug' => 'firewall-hardening-guide',
            'excerpt' => 'Protect branch offices.',
            'content' => '<p>Body.</p>',
            'is_published' => true,
            'published_at' => now(),
        ]);
        BlogPost::create([
            'blog_category_id' => $blogCat->id,
            'title' => 'Unpublished Backup Draft',
            'slug' => 'unpublished-backup-draft',
            'excerpt' => 'Draft summary.',
            'content' => '<p>Draft.</p>',
            'is_published' => false,
        ]);

        $srvCat = ServiceCategory::create(['name' => 'Networking', 'slug' => 'networking']);
        $service = Service::create([
            'service_category_id' => $srvCat->id,
            'name' => 'Enterprise Wi-Fi Cabling',
            'slug' => 'enterprise-wifi-cabling',
            'description' => 'Structured Cat6A setup',
            'icon' => 'fas fa-network-wired',
        ]);
        Service::create([
            'service_category_id' => $srvCat->id,
            'name' => 'Laptop Screen Replacement',
            'slug' => 'laptop-screen-replacement',
            'description' => 'Panel swap',
            'icon' => 'fas fa-laptop',
        ]);

        Order::create([
            'total' => 54000,
            'status' => 'pending',
            'shipping_address' => ['name' => 'Jane Wanjiku', 'email' => 'jane@example.com', 'phone' => '0712000111'],
            'items' => [['name' => 'ThinkPad T14', 'price' => 54000, 'quantity' => 1]],
        ]);
        Order::create([
            'total' => 12000,
            'status' => 'delivered',
            'shipping_address' => ['name' => 'Brian Otieno', 'email' => 'brian@example.com', 'phone' => '0722000222'],
            'items' => [['name' => 'SSD 1TB', 'price' => 12000, 'quantity' => 1]],
        ]);

        Quote::create([
            'service_id' => $service->id,
            'name' => 'Acme Kenya Ltd',
            'email' => 'it@acme.co.ke',
            'phone' => '0733000333',
            'details' => 'Need 24-port switch installation in Westlands.',
            'status' => 'pending',
        ]);
        Quote::create([
            'service_id' => null,
            'name' => 'Peter Kamau',
            'email' => 'peter@example.com',
            'phone' => '0744000444',
            'details' => 'Routine keyboard clean.',
            'status' => 'closed',
        ]);

        // Blogs paginated + search/status filter
        $this->actingAs($this->admin)
            ->get(route('admin.blog-posts.index', ['search' => 'Firewall', 'status' => 'published']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Blog/Posts/Index')
                ->has('posts.data', 1)
                ->where('posts.data.0.slug', 'firewall-hardening-guide')
                ->has('posts.links')
            );

        // Services paginated + search filter
        $this->actingAs($this->admin)
            ->get(route('admin.services.index', ['search' => 'Wi-Fi', 'category' => $srvCat->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Services/Index')
                ->has('services.data', 1)
                ->where('services.data.0.slug', 'enterprise-wifi-cabling')
                ->has('services.links')
            );

        // Orders paginated + search/status filter
        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['search' => 'Wanjiku', 'status' => 'pending']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Orders/Index')
                ->has('orders.data', 1)
                ->where('orders.data.0.shipping_address.name', 'Jane Wanjiku')
                ->has('orders.links')
            );

        // Quotes paginated + search/status filter
        $this->actingAs($this->admin)
            ->get(route('admin.quotes.index', ['search' => 'Westlands', 'status' => 'pending']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Quotes/Index')
                ->has('quotes.data', 1)
                ->where('quotes.data.0.name', 'Acme Kenya Ltd')
                ->has('quotes.links')
            );

        // Users includes role definitions & Audit supports search
        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Index')
                ->has('roleDefinitions', 3)
            );

        $this->actingAs($this->admin)
            ->get(route('admin.audit.index', ['search' => 'Firewall']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Audit/Index')
                ->where('filters.search', 'Firewall')
            );
    }

    public function test_admin_can_download_mobile_apk_and_see_mobile_app_metadata(): void
    {
        $this->get(route('admin.mobile-app.download'))->assertRedirect(route('login'));

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mobileApp.filename', 'laptech-admin.apk')
                ->where('mobileApp.available', is_file(public_path('downloads/laptech-admin.apk')))
            );

        if (is_file(public_path('downloads/laptech-admin.apk'))) {
            $res = $this->actingAs($this->admin)->get(route('admin.mobile-app.download'));
            $res->assertOk();
            $this->assertStringContainsString('laptech-admin.apk', (string) $res->headers->get('content-disposition'));
        }
    }
}
