<?php

namespace Tests\Feature\Admin;

use App\Jobs\ProcessAiTaskJob;
use App\Models\AiTask;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AiProductAutomationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'is_admin' => true,
        ]);
        $this->admin->assignRole('admin');

        $this->category = Category::create([
            'name' => 'Laptops',
            'slug' => 'laptops',
        ]);
    }

    public function test_admin_can_access_settings_with_gemini_models(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.settings.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Settings/Index')
            ->has('gemini_content_models')
            ->has('gemini_image_models')
            ->has('settings.gemini_model')
            ->has('settings.gemini_fallback_model')
            ->has('settings.gemini_image_model')
        );
    }

    public function test_admin_can_refresh_gemini_models_from_google(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models*' => Http::response([
                'models' => [
                    ['name' => 'models/gemini-2.0-flash', 'supportedGenerationMethods' => ['generateContent']],
                    ['name' => 'models/gemini-1.5-pro', 'supportedGenerationMethods' => ['generateContent']],
                    ['name' => 'models/imagen-3.0-generate-002', 'supportedGenerationMethods' => ['predict']],
                ],
            ], 200),
        ]);

        Setting::set('gemini_api_key', 'fake-test-key-12345');

        $response = $this->actingAs($this->admin)->post(route('admin.settings.refresh-gemini-models'));

        $response->assertOk();
        $response->assertJson([
            'success' => true,
        ]);
        $contentIds = collect($response->json('content_models'))->pluck('id')->toArray();
        $imageIds = collect($response->json('image_models'))->pluck('id')->toArray();

        $this->assertContains('gemini-2.0-flash', $contentIds);
        $this->assertContains('imagen-3.0-generate-002', $imageIds);
    }

    public function test_admin_can_update_gemini_settings(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'gemini_api_key' => 'new-secret-gemini-key',
            'gemini_model' => 'gemini-2.0-flash',
            'gemini_fallback_model' => 'gemini-1.5-flash',
            'gemini_image_model' => 'imagen-3.0-generate-002',
        ]);

        $response->assertRedirect();
        $this->assertEquals('new-secret-gemini-key', Setting::get('gemini_api_key'));
        $this->assertEquals('gemini-2.0-flash', Setting::get('gemini_model'));
        $this->assertEquals('gemini-1.5-flash', Setting::get('gemini_fallback_model'));
        $this->assertEquals('imagen-3.0-generate-002', Setting::get('gemini_image_model'));
    }

    public function test_admin_can_toggle_product_market_status(): void
    {
        $product = Product::create([
            'name' => 'Lenovo ThinkPad X1',
            'slug' => 'lenovo-thinkpad-x1',
            'category_id' => $this->category->id,
            'price' => 75000,
            'status' => 'Ex-UK',
            'description' => 'Business Ultrabook',
            'is_out_of_market' => false,
        ]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.products.toggle-market', $product));

        $response->assertOk();
        $response->assertJson(['success' => true, 'is_out_of_market' => true]);

        $product->refresh();
        $this->assertTrue($product->is_out_of_market);
        $this->assertNotNull($product->out_of_market_at);

        // Toggle back
        $response = $this->actingAs($this->admin)->postJson(route('admin.products.toggle-market', $product));
        $response->assertOk();
        $response->assertJson(['success' => true, 'is_out_of_market' => false]);

        $product->refresh();
        $this->assertFalse($product->is_out_of_market);
        $this->assertNull($product->out_of_market_at);
    }

    public function test_out_of_market_products_are_completely_hidden_from_storefront(): void
    {
        $inMarket = Product::create([
            'name' => 'Active MacBook Pro',
            'slug' => 'active-macbook-pro',
            'category_id' => $this->category->id,
            'price' => 120000,
            'status' => 'Brand new',
            'description' => 'M3 Max Powerhouse',
            'is_archived' => false,
            'is_out_of_market' => false,
        ]);

        $outOfMarket = Product::create([
            'name' => 'Discontinued ThinkPad T430',
            'slug' => 'discontinued-thinkpad-t430',
            'category_id' => $this->category->id,
            'price' => 25000,
            'status' => 'Ex-UK',
            'description' => 'Legacy ThinkPad unit',
            'is_archived' => false,
            'is_out_of_market' => true,
            'out_of_market_at' => now(),
        ]);

        // Verify storefront query scope
        $storefrontProducts = Product::storefront()->get();
        $this->assertTrue($storefrontProducts->contains($inMarket));
        $this->assertFalse($storefrontProducts->contains($outOfMarket));

        // Verify public HTTP endpoint hides it
        $response = $this->get(route('products.index'));
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Products/Index')
            ->where('products.data', function ($items) use ($outOfMarket, $inMarket) {
                $ids = collect($items)->pluck('id')->toArray();
                return in_array($inMarket->id, $ids) && ! in_array($outOfMarket->id, $ids);
            })
        );
    }

    public function test_product_creation_with_optional_stock(): void
    {
        // Stock omitted / null
        $response = $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'name' => 'Dell OptiPlex Micro',
            'slug' => 'dell-optiplex-micro',
            'category_id' => $this->category->id,
            'price' => 38000,
            'status' => 'Brand new',
            'description' => '<p>Ultra-compact enterprise desktop.</p>',
            'is_featured' => false,
        ]);

        $response->assertRedirect();
        $product = Product::where('slug', 'dell-optiplex-micro')->first();
        $this->assertNotNull($product);
        $this->assertNull($product->stock);
        $this->assertFalse($product->is_out_of_market);
    }

    public function test_ai_generate_batch_endpoint_dispatches_background_task(): void
    {
        Queue::fake();

        $response = $this->actingAs($this->admin)->post(route('admin.products.ai.generate-batch'), [
            'prompt' => 'Dell Latitude 7420 i7 16GB 512GB SSD Grade A Ex-UK KES 55,000',
            'fallback_category_id' => $this->category->id,
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['success', 'task_id']);

        $taskId = $response->json('task_id');
        $this->assertDatabaseHas('ai_tasks', [
            'id' => $taskId,
            'type' => 'create_products',
            'status' => 'pending',
        ]);

        Queue::assertPushed(ProcessAiTaskJob::class, function ($job) use ($taskId) {
            return $job->taskId === $taskId;
        });
    }

    public function test_ai_commit_batch_creates_products_in_database(): void
    {
        $productsToCommit = [
            [
                'name' => 'HP ZBook Studio G8',
                'category_id' => $this->category->id,
                'price' => 95000,
                'status' => 'Certified Refurbished',
                'description' => '<p>High-end mobile workstation for CAD and 3D rendering.</p>',
                'specifications' => [
                    'CPU' => 'Intel Core i9-11900H',
                    'RAM' => '32GB DDR4',
                    'Storage' => '1TB NVMe SSD',
                ],
                'image' => '/images/products/ai/zbook.jpg',
                'approved' => true,
            ],
            [
                'name' => 'Rejected Sample Laptop',
                'category_id' => $this->category->id,
                'price' => 10000,
                'status' => 'Ex-UK',
                'approved' => false, // should not be imported
            ],
        ];

        $response = $this->actingAs($this->admin)->post(route('admin.products.ai.commit-batch'), [
            'products' => $productsToCommit,
        ]);

        $response->assertOk();
        $response->assertJson(['success' => true, 'created_count' => 1]);

        $this->assertDatabaseHas('products', [
            'name' => 'HP ZBook Studio G8',
            'price' => 95000,
            'status' => 'Certified Refurbished',
            'is_out_of_market' => false,
        ]);

        $this->assertDatabaseMissing('products', [
            'name' => 'Rejected Sample Laptop',
        ]);
    }

    public function test_ai_bulk_edit_and_commit(): void
    {
        Queue::fake();

        $p1 = Product::create([
            'name' => 'Product 1',
            'slug' => 'product-1',
            'category_id' => $this->category->id,
            'price' => 50000,
            'status' => 'Brand new',
            'description' => 'Hardware unit description',
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.products.ai.bulk-edit'), [
            'product_ids' => [$p1->id],
            'instructions' => 'Increase price by 10% and flag as Ex-UK',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['success', 'task_id']);

        // Now test committing bulk edits
        $commitResponse = $this->actingAs($this->admin)->post(route('admin.products.ai.commit-bulk-edit'), [
            'items' => [
                [
                    'id' => $p1->id,
                    'approved' => true,
                    'changes' => [
                        'price' => ['old' => 50000, 'new' => 55000],
                        'status' => ['old' => 'Brand new', 'new' => 'Ex-UK'],
                        'is_out_of_market' => ['old' => false, 'new' => true],
                    ],
                ],
            ],
        ]);

        $commitResponse->assertOk();
        $commitResponse->assertJson(['success' => true, 'updated_count' => 1]);

        $p1->refresh();
        $this->assertEquals(55000, $p1->price);
        $this->assertEquals('Ex-UK', $p1->status);
        $this->assertTrue($p1->is_out_of_market);
    }

    public function test_ai_regenerate_image_and_content_endpoints(): void
    {
        Queue::fake();

        $product = Product::create([
            'name' => 'Lenovo Legion 5 Pro',
            'slug' => 'lenovo-legion-5-pro',
            'category_id' => $this->category->id,
            'price' => 115000,
            'status' => 'Brand new',
            'description' => 'High-performance gaming & workstation notebook',
        ]);

        // Regenerate Image
        $imgResponse = $this->actingAs($this->admin)->post(route('admin.products.ai.regenerate-image'), [
            'product_id' => $product->id,
            'product_name' => $product->name,
            'prompt' => 'Studio render on pure white reflective surface',
        ]);
        $imgResponse->assertOk();
        $imgResponse->assertJsonStructure(['success', 'task_id']);

        // Regenerate Content
        $contentResponse = $this->actingAs($this->admin)->post(route('admin.products.ai.regenerate-content'), [
            'product_id' => $product->id,
            'guidance' => 'Focus on RTX 4070 performance and dual-fan cooling architecture',
        ]);
        $contentResponse->assertOk();
        $contentResponse->assertJsonStructure(['success', 'task_id']);
    }

    public function test_api_endpoints_for_mobile_admin(): void
    {
        $token = $this->admin->createToken('admin-mobile-token')->plainTextToken;

        // Test GET /api/v1/settings/gemini
        $settingsResponse = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
            'Accept' => 'application/json',
        ])->get('/api/v1/settings/gemini');

        $settingsResponse->assertOk();
        $settingsResponse->assertJsonStructure([
            'gemini_content_model',
            'gemini_fallback_model',
            'gemini_image_model',
            'content_models',
            'image_models',
        ]);

        // Test POST /api/v1/products/{id}/toggle-market
        $product = Product::create([
            'name' => 'Mobile Toggle Test Unit',
            'slug' => 'mobile-toggle-test-unit',
            'category_id' => $this->category->id,
            'price' => 60000,
            'status' => 'Brand new',
            'description' => 'Mobile Toggle Test Unit Description',
            'is_out_of_market' => false,
        ]);

        $toggleResponse = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
            'Accept' => 'application/json',
        ])->post("/api/v1/products/{$product->id}/toggle-market");

        $toggleResponse->assertOk();
        $toggleResponse->assertJson(['success' => true, 'is_out_of_market' => true]);

        $product->refresh();
        $this->assertTrue($product->is_out_of_market);
    }
}
