<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\ImageWatermarkService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SiteHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_pages_hide_admin_ziggy_routes_and_reverb_meta(): void
    {
        $guestRes = $this->get('/');
        $guestRes->assertOk();
        $guestRes->assertDontSee('<meta name="reverb-enabled" content="1">', false);
        $guestRes->assertDontSee('admin.settings.index', false);

        $guestRes->assertInertia(function ($page) {
            $routes = $page->toArray()['props']['ziggy']['routes'] ?? [];
            $adminKeys = array_filter(array_keys($routes), fn ($k) => str_starts_with($k, 'admin.'));
            $this->assertEmpty($adminKeys, 'Guest HTML payload must not expose admin.* routes.');
        });
    }

    public function test_admin_pages_include_admin_ziggy_routes_and_reverb_meta(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $admin->assignRole('admin');

        $adminRes = $this->actingAs($admin)->get(route('admin.settings.index'));
        $adminRes->assertOk();
        $adminRes->assertSee('<meta name="reverb-enabled" content="1">', false);

        $adminRes->assertInertia(function ($page) {
            $routes = $page->toArray()['props']['ziggy']['routes'] ?? [];
            $this->assertArrayHasKey('admin.products.index', $routes);
        });
    }

    public function test_cors_config_restricts_external_origins(): void
    {
        $allowed = config('cors.allowed_origins', []);
        $this->assertContains('https://laptech.co.ke', $allowed);
        $this->assertNotContains('*', $allowed);
    }

    public function test_image_watermark_service_respects_setting_and_stamps_when_enabled(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD extension not loaded');
        }

        $tmpDir = storage_path('app/temp/watermark_test');
        File::ensureDirectoryExists($tmpDir);
        $imgPath = $tmpDir . '/sample.png';

        $im = imagecreatetruecolor(400, 300);
        $white = imagecolorallocate($im, 245, 245, 245);
        imagefilledrectangle($im, 0, 0, 399, 299, $white);
        imagepng($im, $imgPath);
        imagedestroy($im);

        $originalHash = md5_file($imgPath);
        $service = app(ImageWatermarkService::class);

        Setting::set('watermark_enabled', '0', 'boolean');
        $this->assertFalse($service->applyToFile($imgPath));
        $this->assertSame($originalHash, md5_file($imgPath));

        Setting::set('watermark_enabled', '1', 'boolean');
        $this->assertTrue($service->applyToFile($imgPath));
        $this->assertNotSame($originalHash, md5_file($imgPath));

        File::deleteDirectory($tmpDir);
    }
}
