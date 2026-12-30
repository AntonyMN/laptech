<?php

namespace Tests\Feature\Admin;

use App\Jobs\ProcessAiTaskJob;
use App\Models\AiTask;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Setting;
use App\Models\User;
use App\Services\GeminiService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GeminiTieredAutomationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Category $category;
    protected BlogCategory $blogCategory;
    protected array $createdPublicFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->admin->assignRole('admin');

        $this->category = Category::create([
            'name' => 'Laptops',
            'slug' => 'laptops',
        ]);

        $this->blogCategory = BlogCategory::create([
            'name' => 'Tech Insights',
            'slug' => 'tech-insights',
        ]);

        Setting::set('gemini_api_key', 'test-gemini-key');
        Setting::set('gemini_model', 'gemini-2.0-flash');
        Setting::set('gemini_fallback_model', 'gemini-1.5-flash');
        Setting::set('gemini_image_model', 'imagen-3.0-generate-002');
    }

    protected function tearDown(): void
    {
        foreach ($this->createdPublicFiles as $path) {
            if ($path && File::exists($path)) {
                File::delete($path);
            }
        }
        parent::tearDown();
    }

    protected function makeSampleJpegBytes(bool $blank = false): string
    {
        $im = imagecreatetruecolor(320, 240);
        if ($blank) {
            $white = imagecolorallocate($im, 255, 255, 255);
            imagefilledrectangle($im, 0, 0, 319, 239, $white);
        } else {
            for ($x = 0; $x < 320; $x += 32) {
                $col = imagecolorallocate($im, ($x * 3) % 255, (100 + $x) % 255, (220 + $x) % 255);
                imagefilledrectangle($im, $x, 0, $x + 31, 239, $col);
            }
        }
        ob_start();
        imagejpeg($im, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($im);
        return $bytes ?: '';
    }

    public function test_admin_settings_persist_tier_rss_and_auto_blog_preferences(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'gemini_api_key' => 'AIzaTestUpdatedKey',
            'gemini_tier' => 'pro',
            'gemini_model' => 'gemini-2.0-flash',
            'unsplash_access_key' => 'unsplash-demo-key',
            'ai_rss_feeds' => "https://example.com/rss.xml\nhttps://tech.example.org/feed",
            'blog_auto_enabled' => true,
            'blog_auto_time' => '09:30',
            'blog_auto_publish' => true,
            'blog_auto_category_id' => $this->blogCategory->id,
            'blog_auto_length' => 'long',
            'blog_auto_tone' => 'technical',
            'blog_auto_target_market' => 'Enterprise IT Teams',
            'blog_auto_location' => 'Mombasa, Kenya',
            'blog_auto_expertise' => 'expert',
        ]);

        $response->assertRedirect();
        $this->assertSame('pro', Setting::get('gemini_tier'));
        $this->assertSame('unsplash-demo-key', Setting::get('unsplash_access_key'));
        $this->assertSame(['https://example.com/rss.xml', 'https://tech.example.org/feed'], Setting::get('ai_rss_feeds'));
        $this->assertTrue((bool) filter_var(Setting::get('blog_auto_enabled'), FILTER_VALIDATE_BOOLEAN));
        $this->assertSame('09:30', Setting::get('blog_auto_time'));
        $this->assertSame('long', Setting::get('blog_auto_length'));
        $this->assertSame('technical', Setting::get('blog_auto_tone'));
        $this->assertSame('Enterprise IT Teams', Setting::get('blog_auto_target_market'));
        $this->assertSame('Mombasa, Kenya', Setting::get('blog_auto_location'));
        $this->assertSame('expert', Setting::get('blog_auto_expertise'));
    }

    public function test_connection_detects_pro_or_free_tier_capabilities(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent*' => function ($request) {
                $body = $request->data();
                if (! empty($body['tools'])) {
                    return Http::response([
                        'error' => ['message' => 'Google Search grounding not enabled for free tier keys'],
                    ], 403);
                }

                return Http::response([
                    'candidates' => [['content' => ['parts' => [['text' => 'Connected']]]]],
                ], 200);
            },
        ]);

        $res = $this->actingAs($this->admin)->postJson(route('admin.settings.test-gemini'), [
            'api_key' => 'free-key',
            'model' => 'gemini-2.0-flash',
        ]);

        $res->assertOk()
            ->assertJson([
                'success' => true,
                'detected_tier' => 'free',
            ]);
    }

    public function test_free_tier_product_batch_uses_item_descriptions_and_stock_lookup_never_imagen(): void
    {
        Setting::set('gemini_tier', 'free');
        Storage::fake('public');

        $imagenCalled = false;
        $groundingCalled = false;

        Http::fake(function ($request) use (&$imagenCalled, &$groundingCalled) {
            $url = $request->url();

            if (str_contains($url, ':predict')) {
                $imagenCalled = true;
                return Http::response(['error' => 'Imagen forbidden on free tier'], 500);
            }

            if (str_contains($url, 'generativelanguage.googleapis.com') && str_contains($url, ':generateContent')) {
                $data = $request->data();
                if (! empty($data['tools'])) {
                    $groundingCalled = true;
                }

                return Http::response([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'products' => [[
                                        'name' => 'Lenovo ThinkPad T14 Gen 2',
                                        'category_id' => $this->category->id,
                                        'category_name' => 'Laptops',
                                        'price' => 48000,
                                        'status' => 'Ex-UK',
                                        'description' => '<p>Reliable ThinkPad business ultrabook.</p>',
                                        'specifications' => ['Processor' => 'Core i5 11th Gen', 'RAM' => '16GB'],
                                        'image_index' => 0,
                                        'image_search_query' => 'Lenovo ThinkPad silver black laptop',
                                    ]],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200);
            }

            if (str_contains($url, 'commons.wikimedia.org/w/api.php')) {
                return Http::response([
                    'query' => [
                        'pages' => [
                            123 => [
                                'pageid' => 123,
                                'title' => 'File:ThinkPad_T14.jpg',
                                'imageinfo' => [[
                                    'thumburl' => 'https://cdn.example.test/thinkpad-thumb.jpg',
                                    'url' => 'https://cdn.example.test/thinkpad-full.jpg',
                                    'mime' => 'image/jpeg',
                                    'user' => 'TechPhotographer',
                                ]],
                            ],
                        ],
                    ],
                ], 200);
            }

            if (str_contains($url, 'cdn.example.test/thinkpad-full.jpg')) {
                return Http::response($this->makeSampleJpegBytes(false), 200, ['Content-Type' => 'image/jpeg']);
            }

            return Http::response([], 404);
        });

        $file = UploadedFile::fake()->image('thinkpad.jpg', 400, 400);

        $res = $this->actingAs($this->admin)->postJson(route('admin.products.ai.generate-batch'), [
            'category_id' => $this->category->id,
            'images' => [$file],
            'items' => json_encode([[
                'image_index' => 0,
                'description' => 'Lenovo ThinkPad T14 Gen 2 Core i5 16GB RAM KES 48,000 Ex-UK',
                'image_action' => 'lookup',
            ]]),
        ]);

        $res->assertOk()->assertJson([
            'success' => true,
            'tier' => 'free',
        ]);

        $task = AiTask::find($res->json('task_id'));
        $job = new ProcessAiTaskJob($task->id);
        $job->handle(app(GeminiService::class));

        $task->refresh();
        $this->assertSame('completed', $task->status);
        $this->assertFalse($imagenCalled);
        $this->assertFalse($groundingCalled);

        $product = $task->result['products'][0] ?? null;
        $this->assertNotNull($product);
        $this->assertSame('Lenovo ThinkPad T14 Gen 2', $product['name']);
        $this->assertStringStartsWith('/images/products/ai/', $product['image']);

        $this->createdPublicFiles[] = public_path(ltrim($product['image'], '/'));
        if (File::exists(storage_path('app/temp/ai_uploads/' . $task->id))) {
            File::deleteDirectory(storage_path('app/temp/ai_uploads/' . $task->id));
        }
    }

    public function test_pro_tier_uses_search_grounding_and_imagen_generation(): void
    {
        Setting::set('gemini_tier', 'pro');

        $imagenCalled = false;
        $groundingCalled = false;

        Http::fake(function ($request) use (&$imagenCalled, &$groundingCalled) {
            $url = $request->url();

            if (str_contains($url, 'imagen-3.0-generate-002:predict')) {
                $imagenCalled = true;
                return Http::response([
                    'predictions' => [[
                        'bytesBase64Encoded' => base64_encode('pro-imagen-bytes'),
                    ]],
                ], 200);
            }

            if (str_contains($url, 'generativelanguage.googleapis.com') && str_contains($url, ':generateContent')) {
                $data = $request->data();
                if (! empty($data['tools'])) {
                    $groundingCalled = true;
                    return Http::response([
                        'candidates' => [[
                            'content' => ['parts' => [['text' => 'Verified Intel Xeon Silver 4210 specs and DDR4 ECC details.']]],
                        ]],
                    ], 200);
                }

                return Http::response([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'products' => [[
                                        'name' => 'HPE ProLiant DL380 Gen10',
                                        'category_id' => $this->category->id,
                                        'category_name' => 'Servers',
                                        'price' => 340000,
                                        'status' => 'Certified Refurbished',
                                        'description' => '<p>2U Rackmount Server with Dual Xeon Silver.</p>',
                                        'specifications' => ['Processor' => '2x Intel Xeon Silver 4210'],
                                        'image_index' => null,
                                        'image_search_query' => 'HPE ProLiant DL380 rack server',
                                    ]],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200);
            }

            return Http::response([], 404);
        });

        $task = AiTask::create([
            'user_id' => $this->admin->id,
            'type' => 'create_products',
            'status' => 'pending',
            'progress' => 0,
            'payload' => [
                'tier' => 'pro',
                'prompt' => 'HPE ProLiant DL380 Gen10 KES 340000',
                'category_id' => $this->category->id,
                'images' => [],
                'item_configs' => [[
                    'image_index' => null,
                    'description' => 'HPE ProLiant DL380 Gen10 2U rack server dual Xeon Silver 4210 KES 340000',
                    'image_action' => 'ai_generate',
                ]],
            ],
        ]);

        $job = new ProcessAiTaskJob($task->id);
        $job->handle(app(GeminiService::class));

        $task->refresh();
        $this->assertSame('completed', $task->status);
        $this->assertTrue($groundingCalled);
        $this->assertTrue($imagenCalled);

        $imageUrl = $task->result['products'][0]['image'] ?? '';
        $this->assertStringStartsWith('/images/products/ai/ai_', $imageUrl);
        $this->createdPublicFiles[] = public_path(ltrim($imageUrl, '/'));
    }

    public function test_blog_ai_generation_respects_editorial_parameters_and_rss_feeds(): void
    {
        Setting::set('gemini_tier', 'free');
        Setting::set('ai_rss_feeds', ['https://feeds.example.test/tech.xml'], 'json');

        $rssXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<rss version="2.0">
<channel>
  <title>Enterprise Tech Feed</title>
  <item>
    <title>New Wi-Fi 7 Access Points Transform Kenyan Hybrid Offices</title>
    <link>https://feeds.example.test/wifi-7-kenya</link>
    <description>Multi-gigabit wireless infrastructure reduces bottlenecks across Nairobi campuses.</description>
    <pubDate>Mon, 21 Dec 2026 07:00:00 +0000</pubDate>
  </item>
</channel>
</rss>
XML;

        Http::fake([
            'feeds.example.test/tech.xml' => Http::response($rssXml, 200, ['Content-Type' => 'application/xml']),
            'generativelanguage.googleapis.com/v1beta/models/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'title' => 'How Wi-Fi 7 Upgrades Future-Proof Nairobi SME Offices',
                                'slug' => 'how-wifi-7-upgrades-future-proof-nairobi-sme-offices',
                                'excerpt' => 'Discover why Kenyan SMEs are upgrading office networks to Wi-Fi 7 in 2026.',
                                'content' => '<h2>Introduction</h2><p>High-density offices in Nairobi rely on reliable wireless throughput.</p>',
                                'image_query' => 'modern office network server room',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        // Fetch RSS headlines
        $rssRes = $this->actingAs($this->admin)->getJson(route('admin.blog-posts.rss-feeds'));
        $rssRes->assertOk();
        $this->assertCount(1, $rssRes->json('items'));

        // Generate article with full editorial controls
        $genRes = $this->actingAs($this->admin)->postJson(route('admin.blog-posts.generate'), [
            'topic' => 'Wi-Fi 7 in Nairobi',
            'notes' => 'Highlight dual-band resilience.',
            'length' => 'short',
            'tone' => 'buyers_guide',
            'target_market' => 'SMEs & Startups',
            'location' => 'Nairobi, Kenya',
            'expertise' => 'intermediate',
            'rss_item' => $rssRes->json('items.0'),
            'include_image' => false,
        ]);

        $genRes->assertOk()
            ->assertJson([
                'success' => true,
                'title' => 'How Wi-Fi 7 Upgrades Future-Proof Nairobi SME Offices',
                'tier' => 'free',
                'source_url' => 'https://feeds.example.test/wifi-7-kenya',
            ]);

        // Invalid expertise validation fails
        $badRes = $this->actingAs($this->admin)->postJson(route('admin.blog-posts.generate'), [
            'expertise' => 'guru_invalid',
        ]);
        $badRes->assertStatus(422);
    }

    public function test_daily_blog_command_respects_enabled_flag_deduplicates_rss_and_runs_idempotently(): void
    {
        Storage::fake('public');
        Setting::set('gemini_tier', 'free');
        Setting::set('ai_rss_feeds', ['https://feeds.example.test/daily.xml'], 'json');
        Setting::set('blog_auto_enabled', '0', 'boolean');
        Setting::set('blog_auto_publish', '1', 'boolean');
        Setting::set('blog_auto_category_id', $this->blogCategory->id);

        // Should skip gracefully when disabled
        $this->artisan('blog:generate-daily')
            ->expectsOutputToContain('disabled')
            ->assertExitCode(0);
        $this->assertSame(0, BlogPost::count());

        Setting::set('blog_auto_enabled', '1', 'boolean');

        // Create an existing post whose source_url uses the first feed item
        BlogPost::create([
            'blog_category_id' => $this->blogCategory->id,
            'title' => 'Already Covered Story',
            'slug' => 'already-covered-story',
            'excerpt' => 'Summary',
            'content' => '<p>Covered</p>',
            'source_url' => 'https://feeds.example.test/item-1',
            'ai_generated' => true,
        ]);

        $rssXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<rss version="2.0">
<channel>
  <title>Tech Wire</title>
  <item>
    <title>Old Item Already Published</title>
    <link>https://feeds.example.test/item-1</link>
    <description>First item should be skipped because source_url already exists.</description>
  </item>
  <item>
    <title>Fresh Server Virtualization Trends in East Africa</title>
    <link>https://feeds.example.test/item-2</link>
    <description>Fresh virtualization efficiencies cut data center power costs.</description>
  </item>
</channel>
</rss>
XML;

        Http::fake([
            'feeds.example.test/daily.xml' => Http::response($rssXml, 200, ['Content-Type' => 'application/xml']),
            'generativelanguage.googleapis.com/v1beta/models/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'title' => 'Cutting Data Center Power Costs with Modern ProLiant Servers',
                                'slug' => 'cutting-data-center-power-costs-proliant',
                                'excerpt' => 'Virtualization and dense rack servers lower TCO in Nairobi.',
                                'content' => '<h2>Overview</h2><p>East African enterprises benefit from high-efficiency rack servers.</p>',
                                'image_query' => 'enterprise server rack data center',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
            'commons.wikimedia.org/w/api.php*' => Http::response([
                'query' => [
                    'pages' => [
                        55 => [
                            'pageid' => 55,
                            'title' => 'File:Server_rack.jpg',
                            'imageinfo' => [[
                                'thumburl' => 'https://cdn.example.test/server.jpg',
                                'url' => 'https://cdn.example.test/server.jpg',
                                'mime' => 'image/jpeg',
                                'user' => 'InfraCam',
                            ]],
                        ],
                    ],
                ],
            ], 200),
            'cdn.example.test/server.jpg' => Http::response($this->makeSampleJpegBytes(false), 200, ['Content-Type' => 'image/jpeg']),
        ]);

        // Run automated daily blog generation
        $this->artisan('blog:generate-daily')
            ->assertExitCode(0);

        $this->assertSame(2, BlogPost::count());
        $newPost = BlogPost::where('slug', 'cutting-data-center-power-costs-proliant')->first();
        $this->assertNotNull($newPost);
        $this->assertTrue((bool) $newPost->ai_generated);
        $this->assertTrue((bool) $newPost->is_published);
        $this->assertSame('https://feeds.example.test/item-2', $newPost->source_url);
        $this->assertStringStartsWith('/storage/blog/', (string) $newPost->featured_image);

        // Second run same day without --force should skip cleanly (idempotency)
        $this->artisan('blog:generate-daily')
            ->expectsOutputToContain('already generated today')
            ->assertExitCode(0);
        $this->assertSame(2, BlogPost::count());
    }

    public function test_calendar_observance_service_detects_kenya_global_and_special_days(): void
    {
        $calendar = app(\App\Services\CalendarObservanceService::class);

        // Dec 12 -> Jamhuri Day (Kenya)
        $jamhuri = $calendar->forDate(\Carbon\Carbon::createFromDate(2026, 12, 12, 'Africa/Nairobi'));
        $this->assertSame('Jamhuri Day', $jamhuri['today'][0]['name'] ?? null);

        // Dec 22 -> Christmas Eve (2d) + Christmas Day (3d) in upcoming window
        $dec22 = $calendar->forDate(\Carbon\Carbon::createFromDate(2026, 12, 22, 'Africa/Nairobi'));
        $upcomingNames = array_column($dec22['upcoming'], 'name');
        $this->assertContains('Christmas Eve', $upcomingNames);
        $this->assertContains('Christmas Day', $upcomingNames);

        // Feb 14 -> Valentine's Day; Mar 8 -> Women's Day; Nov 19 -> Men's Day
        $this->assertSame("Valentine's Day", $calendar->forDate(\Carbon\Carbon::createFromDate(2026, 2, 14, 'Africa/Nairobi'))['today'][0]['name'] ?? null);
        $this->assertSame("International Women's Day", $calendar->forDate(\Carbon\Carbon::createFromDate(2026, 3, 8, 'Africa/Nairobi'))['today'][0]['name'] ?? null);
        $this->assertSame("International Men's Day", $calendar->forDate(\Carbon\Carbon::createFromDate(2026, 11, 19, 'Africa/Nairobi'))['today'][0]['name'] ?? null);

        // 2026 Mother's Day (2nd Sunday of May -> May 10) & Black Friday (Nov 27)
        $this->assertSame("Mother's Day", $calendar->forDate(\Carbon\Carbon::createFromDate(2026, 5, 10, 'Africa/Nairobi'))['today'][0]['name'] ?? null);
        $this->assertSame('Black Friday', $calendar->forDate(\Carbon\Carbon::createFromDate(2026, 11, 27, 'Africa/Nairobi'))['today'][0]['name'] ?? null);
    }

    public function test_gemini_blog_prompt_incorporates_holiday_and_special_day_context(): void
    {
        $capturedSystem = '';
        $capturedUser = '';

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/*' => function ($request) use (&$capturedSystem, &$capturedUser) {
                $body = $request->data();
                $capturedSystem = $body['system_instruction']['parts'][0]['text'] ?? '';
                $capturedUser = $body['contents'][0]['parts'][0]['text'] ?? '';

                return Http::response([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'title' => 'Black Friday Hardware Buyer Guide for Kenyan SMEs',
                                    'slug' => 'black-friday-hardware-buyer-guide-kenya',
                                    'excerpt' => 'Smart Black Friday laptop & server buying tips in Nairobi.',
                                    'content' => '<h2>Smart Black Friday Deals</h2><p>Compare specs carefully.</p>',
                                    'image_query' => 'black friday laptop deals office',
                                ]),
                            ]],
                        ],
                    ]],
                ], 200);
            },
        ]);

        $result = app(GeminiService::class)->generateStructuredBlogPost([
            'topic' => 'Buying Business Laptops on Black Friday',
            'date' => \Carbon\Carbon::createFromDate(2026, 11, 27, 'Africa/Nairobi'),
        ]);

        $this->assertStringContainsString('Black Friday', $capturedSystem);
        $this->assertStringContainsString('Black Friday', $capturedUser);
        $this->assertSame('Black Friday', $result['observances'][0]['name'] ?? null);
    }

    public function test_hitl_blog_draft_countdown_auto_publishes_unless_stopped(): void
    {
        \Illuminate\Support\Facades\Event::fake([
            \App\Events\BlogDraftReadyForReview::class,
            \App\Events\BlogPostAutoPublished::class,
        ]);

        Storage::fake('public');
        Setting::set('gemini_tier', 'free');
        Setting::set('blog_auto_enabled', '1', 'boolean');
        Setting::set('blog_auto_publish', '0', 'boolean'); // Save to drafts + start HITL countdown
        Setting::set('blog_auto_hitl_minutes', '60');
        Setting::set('blog_auto_category_id', $this->blogCategory->id);
        Setting::set('ai_rss_feeds', [], 'json');

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'title' => 'HITL Timed Editorial Draft',
                                'slug' => 'hitl-timed-editorial-draft',
                                'excerpt' => 'Short summary.',
                                'content' => '<h2>Ready</h2><p>Wait 60 minutes.</p>',
                                'image_query' => 'laptop desk',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
            'commons.wikimedia.org/w/api.php*' => Http::response(['query' => ['pages' => []]], 200),
        ]);

        $this->artisan('blog:generate-daily --force')->assertExitCode(0);

        $post = BlogPost::where('slug', 'hitl-timed-editorial-draft')->firstOrFail();
        $this->assertFalse((bool) $post->is_published);
        $this->assertFalse((bool) $post->auto_publish_cancelled);
        $this->assertNotNull($post->auto_publish_at);
        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\BlogDraftReadyForReview::class);

        // API Dashboard exposes pending countdown alert
        $token = $this->admin->createToken('mobile-test')->plainTextToken;
        $dash = $this->withToken($token)->getJson('/api/v1/dashboard');
        $dash->assertOk();
        $this->assertSame($post->id, $dash->json('pending_blog_drafts.0.id'));

        // Stop countdown from mobile API -> stays draft forever
        $this->withToken($token)
            ->postJson("/api/v1/blog-posts/{$post->id}/cancel-countdown")
            ->assertOk();

        $post->refresh();
        $this->assertTrue((bool) $post->auto_publish_cancelled);
        $this->assertNull($post->auto_publish_at);

        // Simulate a second uncancelled due post -> blog:publish-pending publishes it
        $duePost = BlogPost::create([
            'blog_category_id' => $this->blogCategory->id,
            'title' => 'Due Countdown Article',
            'slug' => 'due-countdown-article',
            'excerpt' => 'Summary',
            'content' => '<p>Auto-publish now.</p>',
            'is_published' => false,
            'auto_publish_at' => now()->subMinute(),
            'auto_publish_cancelled' => false,
            'ai_generated' => true,
        ]);

        $this->artisan('blog:publish-pending')->assertExitCode(0);

        $post->refresh();
        $duePost->refresh();
        $this->assertFalse((bool) $post->is_published);
        $this->assertTrue((bool) $duePost->is_published);
        $this->assertNull($duePost->auto_publish_at);
        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\BlogPostAutoPublished::class);
    }

    public function test_free_image_service_broadens_specific_queries_on_unsplash(): void
    {
        Setting::set('unsplash_access_key', 'demo-unsplash-key');

        Http::fake(function ($request) {
            if (str_contains($request->url(), 'api.unsplash.com/search/photos')) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $qs);
                if (($qs['query'] ?? '') === 'modern smart office') {
                    return Http::response([
                        'results' => [[
                            'id' => 'u123',
                            'urls' => ['small' => 'https://img.example/s.jpg', 'regular' => 'https://img.example/r.jpg'],
                            'alt_description' => 'Smart office',
                            'user' => ['name' => 'Test Author'],
                        ]],
                    ], 200);
                }
                return Http::response(['results' => []], 200);
            }

            return Http::response([], 404);
        });

        $results = app(\App\Services\FreeImageService::class)->search('modern smart office automation tech nairobi desk', 3);
        $this->assertCount(1, $results);
        $this->assertSame('unsplash', $results[0]['source']);
    }

    public function test_free_image_service_rejects_blank_or_invalid_images_and_retries_next_candidate(): void
    {
        Storage::fake('public');
        Setting::set('unsplash_access_key', 'demo-unsplash-key');

        $blankJpeg = $this->makeSampleJpegBytes(true);
        $validJpeg = $this->makeSampleJpegBytes(false);

        Http::fake([
            'api.unsplash.com/search/photos*' => Http::response([
                'results' => [
                    [
                        'id' => 'blank1',
                        'urls' => ['small' => 'https://cdn.example.test/blank.jpg', 'regular' => 'https://cdn.example.test/blank.jpg'],
                        'alt_description' => 'Blank white square',
                        'user' => ['name' => 'Bot'],
                    ],
                    [
                        'id' => 'tiny1',
                        'urls' => ['small' => 'https://cdn.example.test/tiny.jpg', 'regular' => 'https://cdn.example.test/tiny.jpg'],
                        'alt_description' => 'Broken html',
                        'user' => ['name' => 'Bot'],
                    ],
                    [
                        'id' => 'good1',
                        'urls' => ['small' => 'https://cdn.example.test/good.jpg', 'regular' => 'https://cdn.example.test/good.jpg'],
                        'alt_description' => 'Real hardware photo',
                        'user' => ['name' => 'Real Photographer'],
                    ],
                ],
            ], 200),
            'cdn.example.test/blank.jpg' => Http::response($blankJpeg, 200, ['Content-Type' => 'image/jpeg']),
            'cdn.example.test/tiny.jpg' => Http::response('<html>Not an image</html>', 200, ['Content-Type' => 'text/html']),
            'cdn.example.test/good.jpg' => Http::response($validJpeg, 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $savedPath = app(\App\Services\FreeImageService::class)->searchAndSaveBlogImage('smart tech', 'valid-blog-test');
        $this->assertNotNull($savedPath);
        $this->assertStringStartsWith('/storage/blog/valid-blog-test_', $savedPath);

        $relPath = substr($savedPath, strlen('/storage/'));
        Storage::disk('public')->assertExists($relPath);
        $this->assertSame($validJpeg, Storage::disk('public')->get($relPath));
    }

    public function test_admin_can_regenerate_blog_content_and_refetch_image(): void
    {
        Storage::fake('public');
        Setting::set('gemini_tier', 'free');
        Setting::set('unsplash_access_key', 'demo-unsplash-key');

        $post = BlogPost::create([
            'blog_category_id' => $this->blogCategory->id,
            'title' => 'Original Draft Title',
            'slug' => 'original-draft-title',
            'excerpt' => 'Original excerpt.',
            'content' => '<p>Old body.</p>',
            'featured_image' => '/storage/blog/old.jpg',
            'is_published' => false,
            'ai_generated' => true,
        ]);

        $freshJpeg = $this->makeSampleJpegBytes(false);

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'title' => 'Regenerated Smarter Tech Guide',
                                'slug' => 'regenerated-smarter-tech-guide',
                                'excerpt' => 'Refreshed summary for Kenyan SMEs.',
                                'content' => '<h2>Better Structure</h2><p>Crisp new guidance.</p>',
                                'image_query' => 'enterprise laptop office',
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
            'api.unsplash.com/search/photos*' => Http::response([
                'results' => [[
                    'id' => 'new1',
                    'urls' => ['small' => 'https://cdn.example.test/fresh.jpg', 'regular' => 'https://cdn.example.test/fresh.jpg'],
                    'alt_description' => 'Fresh office',
                    'user' => ['name' => 'Unsplash Pro'],
                ]],
            ], 200),
            'cdn.example.test/fresh.jpg' => Http::response($freshJpeg, 200, ['Content-Type' => 'image/jpeg']),
        ]);

        $regenRes = $this->actingAs($this->admin)->postJson(route('admin.blog-posts.regenerate-content', $post->id), [
            'guidance' => 'Make it punchier for Nairobi SMEs',
        ]);
        $regenRes->assertOk()->assertJson([
            'success' => true,
            'post' => [
                'title' => 'Regenerated Smarter Tech Guide',
            ],
        ]);

        $refetchRes = $this->actingAs($this->admin)->postJson(route('admin.blog-posts.refetch-image', $post->id), [
            'query' => 'enterprise laptop',
        ]);
        $refetchRes->assertOk()->assertJson(['success' => true]);

        $post->refresh();
        $this->assertStringContainsString('<h2>Better Structure</h2>', $post->content);
        $this->assertNotSame('/storage/blog/old.jpg', $post->featured_image);
        $this->assertStringStartsWith('/storage/blog/', (string) $post->featured_image);
    }

    public function test_regenerate_handles_thinking_parts_and_overloaded_503_fallback(): void
    {
        $cat = BlogCategory::create(['name' => 'Infrastructure', 'slug' => 'infrastructure']);
        $post = BlogPost::create([
            'blog_category_id' => $cat->id,
            'title' => 'Enterprise Infrastructure in Kenya',
            'slug' => 'enterprise-infra-kenya',
            'excerpt' => 'Original excerpt.',
            'content' => '<p>Old copy.</p>',
            'is_published' => true,
            'published_at' => now(),
        ]);

        Http::fake(function ($request) {
            $url = $request->url();
            // Simulate primary model overloaded (503) and legacy fallback 404, while 3.5-flash-lite returns a thought part + JSON part
            if (str_contains($url, 'gemini-2.0-flash:generateContent')) {
                return Http::response([
                    'error' => ['code' => 503, 'message' => 'This model is currently experiencing high demand.'],
                ], 503);
            }

            if (str_contains($url, 'gemini-1.5-flash:generateContent')) {
                return Http::response(['error' => ['code' => 404, 'message' => 'Not found']], 404);
            }

            return Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [
                            ['thought' => true, 'text' => 'Planning structured JSON output...'],
                            ['text' => "```json\n" . json_encode([
                                'title' => 'Resilient Kenyan Infrastructure',
                                'slug' => 'resilient-kenyan-infrastructure',
                                'excerpt' => 'Practical resilience strategies.',
                                'content' => '<h2>Power & Network Redundancy</h2><p>Updated resilient body.</p>',
                                'image_query' => 'nairobi server room',
                            ]) . "\n```"],
                        ],
                    ],
                ]],
            ], 200);
        });

        $res = $this->actingAs($this->admin)->postJson(route('admin.blog-posts.regenerate-content', $post->id));
        $res->assertOk()->assertJsonPath('post.title', 'Resilient Kenyan Infrastructure');
        $this->assertStringContainsString('<h2>Power & Network Redundancy</h2>', $post->fresh()->content);
    }

    public function test_regenerate_surfaces_specific_gemini_failure_reason_when_all_models_fail(): void
    {
        $cat = BlogCategory::create(['name' => 'Infrastructure', 'slug' => 'infrastructure']);
        $post = BlogPost::create([
            'blog_category_id' => $cat->id,
            'title' => 'Enterprise Infrastructure in Kenya',
            'slug' => 'enterprise-infra-kenya-fail',
            'excerpt' => 'Original excerpt.',
            'content' => '<p>Old copy.</p>',
            'is_published' => true,
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => [
                    'code' => 429,
                    'message' => 'Resource has been exhausted (e.g. check quota).',
                ],
            ], 429),
        ]);

        $res = $this->actingAs($this->admin)->postJson(route('admin.blog-posts.regenerate-content', $post->id));
        $res->assertStatus(422);
        $this->assertStringContainsString('HTTP 429', (string) $res->json('message'));
    }

    public function test_regenerate_recovers_from_dropped_json_key_quote(): void
    {
        $cat = BlogCategory::create(['name' => 'Infrastructure', 'slug' => 'infrastructure']);
        $post = BlogPost::create([
            'blog_category_id' => $cat->id,
            'title' => 'The Future of Enterprise Infrastructure in Kenya',
            'slug' => 'enterprise-infra-kenya-json-repair',
            'excerpt' => 'Original excerpt.',
            'content' => '<p>Old copy.</p>',
            'is_published' => true,
        ]);

        // Exact malformed key pattern observed in live Gemini response: `"image_query: "`
        $malformedPayload = "{\n"
            . '  "title": "Scaling Kenyan Infrastructure for 2027",' . "\n"
            . '  "slug": "scaling-kenyan-infrastructure-2027",' . "\n"
            . '  "excerpt": "Practical infrastructure resilience for SMEs.",' . "\n"
            . '  "content": "<h2>Resilient Networking</h2><p>Fiber and LTE failover keep Nairobi teams online.</p>",' . "\n"
            . '  "image_query: "modern enterprise data center servers Nairobi"' . "\n"
            . '}';

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => $malformedPayload]],
                    ],
                ]],
            ], 200),
        ]);

        $res = $this->actingAs($this->admin)->postJson(route('admin.blog-posts.regenerate-content', $post->id));
        $res->assertOk()->assertJsonPath('post.title', 'Scaling Kenyan Infrastructure for 2027');
        $this->assertStringContainsString('<h2>Resilient Networking</h2>', $post->fresh()->content);
    }

    public function test_unsplash_search_requests_landscape_orientation_and_settings_survive_cache_failure(): void
    {
        Setting::set('unsplash_access_key', 'demo-unsplash-key');

        $capturedOrientation = null;
        Http::fake([
            'api.unsplash.com/search/photos*' => function ($request) use (&$capturedOrientation) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $capturedOrientation = $query['orientation'] ?? null;

                return Http::response([
                    'results' => [[
                        'id' => 'land1',
                        'urls' => ['small' => 'https://cdn.example.test/land.jpg', 'regular' => 'https://cdn.example.test/land.jpg'],
                        'alt_description' => 'Wide office desk',
                        'user' => ['name' => 'Unsplash'],
                    ]],
                ], 200);
            },
        ]);

        $results = app(\App\Services\FreeImageService::class)->search('nairobi workspace');
        $this->assertCount(1, $results);
        $this->assertSame('landscape', $capturedOrientation);

        // Simulate cache backend failure when reading settings (matches cron permission error scenario)
        \Illuminate\Support\Facades\Cache::shouldReceive('remember')
            ->once()
            ->andThrow(new \RuntimeException('Failed to open stream: Permission denied'));

        $this->assertSame('demo-unsplash-key', Setting::get('unsplash_access_key'));
    }
}
