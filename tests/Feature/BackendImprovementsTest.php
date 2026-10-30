<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackendImprovementsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $customer;
    protected Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'is_admin' => true,
        ]);
        $this->admin->assignRole('admin');

        $this->customer = User::factory()->create([
            'is_admin' => false,
        ]);

        $category = ServiceCategory::create([
            'name' => 'Repairs',
            'slug' => 'repairs',
            'description' => 'Laptop repair services',
        ]);

        $this->service = Service::create([
            'service_category_id' => $category->id,
            'name' => 'Motherboard Diagnostics',
            'slug' => 'motherboard-diagnostics',
            'description' => 'Precision chip-level diagnostics and motherboard repair.',
            'features' => ['Component Testing', 'Short Circuit Detection', 'BGA Rework'],
            'icon' => 'fas fa-microchip',
            'is_featured' => true,
        ]);
    }

    public function test_admin_can_view_order_details(): void
    {
        $order = Order::create([
            'user_id' => $this->customer->id,
            'items' => [
                ['id' => 1, 'name' => 'Dell Latitude 7420', 'price' => 45000, 'quantity' => 1],
            ],
            'total' => 45000,
            'status' => 'pending',
            'shipping_address' => [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'phone' => '+254712345678',
                'city' => 'Nairobi',
                'address' => 'Kimathi Street',
            ],
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.orders.show', $order->id));

        $response->assertOk();
    }

    public function test_admin_can_record_and_delete_payment(): void
    {
        $order = Order::create([
            'user_id' => $this->customer->id,
            'items' => [
                ['id' => 1, 'name' => 'Dell Latitude 7420', 'price' => 45000, 'quantity' => 1],
            ],
            'total' => 45000,
            'status' => 'pending',
            'shipping_address' => [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'phone' => '+254712345678',
                'city' => 'Nairobi',
                'address' => 'Kimathi Street',
            ],
        ]);

        $this->assertEquals('unpaid', $order->payment_status);
        $this->assertEquals(45000, $order->balance_due);

        // Record a partial payment of 20,000
        $response = $this->actingAs($this->admin)->post(route('admin.orders.payments.store', $order->id), [
            'amount' => 20000,
            'payment_method' => 'mpesa',
            'reference' => 'QCK12345XYZ',
            'notes' => 'Received via Till 123456',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'amount' => 20000,
            'payment_method' => 'mpesa',
            'reference' => 'QCK12345XYZ',
        ]);

        $freshOrder = $order->fresh();
        $this->assertEquals(20000, $freshOrder->total_paid);
        $this->assertEquals(25000, $freshOrder->balance_due);
        $this->assertEquals('partially_paid', $freshOrder->payment_status);

        // Record remaining payment of 25,000
        $this->actingAs($this->admin)->post(route('admin.orders.payments.store', $order->id), [
            'amount' => 25000,
            'payment_method' => 'bank_transfer',
            'reference' => 'RTGS-987654',
        ]);

        $freshOrder = $order->fresh();
        $this->assertEquals(45000, $freshOrder->total_paid);
        $this->assertEquals(0, $freshOrder->balance_due);
        $this->assertEquals('paid', $freshOrder->payment_status);

        // Delete the first payment
        $firstPayment = $freshOrder->payments->firstWhere('amount', 20000);
        $deleteResponse = $this->actingAs($this->admin)->delete(route('admin.orders.payments.destroy', [$order->id, $firstPayment->id]));
        $deleteResponse->assertRedirect();

        $this->assertDatabaseMissing('payments', ['id' => $firstPayment->id]);
        $freshOrder = $order->fresh();
        $this->assertEquals(25000, $freshOrder->total_paid);
        $this->assertEquals('partially_paid', $freshOrder->payment_status);
    }

    public function test_admin_can_respond_to_quote(): void
    {
        $quote = Quote::create([
            'service_id' => $this->service->id,
            'user_id' => $this->customer->id,
            'name' => 'Alice Tech',
            'email' => 'alice@example.com',
            'phone' => '+254700000000',
            'details' => 'Need repair on HP Pavilion with screen backlight failure.',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.quotes.respond', $quote->id), [
            'response_notes' => 'We can replace the backlight inverter and panel. Parts in stock.',
            'estimated_amount' => 8500,
            'status' => 'responded',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('quotes', [
            'id' => $quote->id,
            'status' => 'responded',
            'estimated_amount' => 8500,
            'response_notes' => 'We can replace the backlight inverter and panel. Parts in stock.',
            'responded_by' => $this->admin->id,
        ]);

        $this->assertNotNull($quote->fresh()->responded_at);
    }

    public function test_quote_can_be_created_without_a_service(): void
    {
        $response = $this->actingAs($this->customer)->post(route('quotes.store'), [
            'service_id' => null,
            'name' => 'Bob Builder',
            'email' => 'bob@example.com',
            'phone' => '+254711223344',
            'details' => 'Looking for bulk quotation on 10 Lenovo ThinkPad T14 units with i7 and 32GB RAM.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('quotes', [
            'service_id' => null,
            'name' => 'Bob Builder',
            'email' => 'bob@example.com',
            'phone' => '+254711223344',
            'status' => 'pending',
        ]);
    }

    public function test_admin_can_mark_quote_as_contacted_offline(): void
    {
        $quote = Quote::create([
            'service_id' => null,
            'user_id' => $this->customer->id,
            'name' => 'Direct Caller',
            'email' => 'caller@example.com',
            'phone' => '+254799887766',
            'details' => 'Called requesting server rack accessories.',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.quotes.respond', $quote->id), [
            'status' => 'contacted',
            'response_notes' => 'Called client on phone. Sent catalog to WhatsApp.',
            'estimated_amount' => null,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('quotes', [
            'id' => $quote->id,
            'status' => 'contacted',
            'response_notes' => 'Called client on phone. Sent catalog to WhatsApp.',
        ]);
    }

    public function test_admin_can_view_and_update_settings(): void
    {
        Storage::fake('public');

        $viewResponse = $this->actingAs($this->admin)->get(route('admin.settings.index'));
        $viewResponse->assertOk();

        // Update currency, Gemini API key and model
        $updateResponse = $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'currency' => 'USD',
            'gemini_api_key' => 'AIzaSyTestKey12345',
            'gemini_model' => 'gemini-2.0-flash',
        ]);

        $updateResponse->assertRedirect();

        $this->assertEquals('USD', Setting::get('currency'));
        $this->assertEquals('AIzaSyTestKey12345', Setting::get('gemini_api_key'));
        $this->assertEquals('gemini-2.0-flash', Setting::get('gemini_model'));

        // Upload custom logo
        $file = UploadedFile::fake()->image('custom_logo.png', 400, 100);
        $logoResponse = $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'logo_file' => $file,
        ]);
        $logoResponse->assertRedirect();

        $savedLogoUrl = Setting::get('logo_url');
        $this->assertStringStartsWith('/storage/branding/', $savedLogoUrl);

        // Reset logo
        $resetResponse = $this->actingAs($this->admin)->post(route('admin.settings.update'), [
            'reset_logo' => true,
        ]);
        $resetResponse->assertRedirect();
        $this->assertEquals('/images/logo.png', Setting::get('logo_url'));
    }

    public function test_admin_can_test_gemini_connection_endpoint(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'OK'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.settings.test-gemini'), [
            'api_key' => 'fake-gemini-key',
            'model' => 'gemini-1.5-flash',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'reply' => 'OK',
            ]);
    }

    public function test_customer_can_view_order_with_payments(): void
    {
        $order = Order::create([
            'user_id' => $this->customer->id,
            'items' => [
                ['id' => 1, 'name' => 'Dell Latitude 7420', 'price' => 45000, 'quantity' => 1],
            ],
            'total' => 45000,
            'status' => 'pending',
            'shipping_address' => [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'phone' => '+254712345678',
                'city' => 'Nairobi',
                'address' => 'Kimathi Street',
            ],
        ]);

        $order->payments()->create([
            'amount' => 45000,
            'payment_method' => 'mpesa',
            'reference' => 'QCK99999XYZ',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($this->customer)->get(route('orders.show', $order->id));
        $response->assertOk();
    }
}
