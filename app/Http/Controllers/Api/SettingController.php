<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\GeminiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class SettingController extends Controller
{
    /**
     * Get system information, version, and platform configuration.
     */
    public function index(Request $request): JsonResponse
    {
        $dbConnected = true;
        try {
            DB::connection()->getPdo();
        } catch (\Exception $e) {
            $dbConnected = false;
        }

        return response()->json([
            'app_name' => config('app.name', 'Laptech Systems'),
            'app_env' => config('app.env', 'production'),
            'version' => '1.0.0',
            'api_version' => 'v1',
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'database_connected' => $dbConnected,
            'server_time' => now()->toIso8601String(),
            'server_timezone' => config('app.timezone', 'UTC'),
        ]);
    }

    /**
     * Get Gemini AI settings and model options.
     */
    public function getGeminiSettings(Request $request, GeminiService $gemini): JsonResponse
    {
        $models = $gemini->fetchAvailableModels(false);
        $apiKey = Setting::get('gemini_api_key', config('services.gemini.api_key', ''));

        return response()->json([
            'gemini_api_key' => $apiKey ? (substr($apiKey, 0, 4) . '••••' . substr($apiKey, -4)) : '',
            'has_api_key' => !empty($apiKey),
            'gemini_tier' => Setting::get('gemini_tier', 'free'),
            'gemini_content_model' => Setting::get('gemini_model', config('services.gemini.content_model', 'gemini-2.0-flash')),
            'gemini_fallback_model' => Setting::get('gemini_fallback_model', config('services.gemini.fallback_model', 'gemini-1.5-flash')),
            'gemini_image_model' => Setting::get('gemini_image_model', config('services.gemini.image_model', 'imagen-3.0-generate-002')),
            'content_models' => $models['content'] ?? [],
            'image_models' => $models['image'] ?? [],
        ]);
    }

    /**
     * Update Gemini AI settings.
     */
    public function updateGeminiSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'gemini_api_key' => 'nullable|string',
            'gemini_tier' => 'nullable|string|in:free,pro',
            'gemini_content_model' => 'nullable|string|max:100',
            'gemini_fallback_model' => 'nullable|string|max:100',
            'gemini_image_model' => 'nullable|string|max:100',
        ]);

        if (array_key_exists('gemini_api_key', $validated)) {
            // Only update if not the masked placeholder
            if (! str_contains($validated['gemini_api_key'] ?? '', '••••')) {
                Setting::set('gemini_api_key', $validated['gemini_api_key'] ?? '');
            }
        }

        if (isset($validated['gemini_tier'])) {
            Setting::set('gemini_tier', $validated['gemini_tier']);
        }

        if (isset($validated['gemini_content_model'])) {
            Setting::set('gemini_model', $validated['gemini_content_model']);
        }

        if (isset($validated['gemini_fallback_model'])) {
            Setting::set('gemini_fallback_model', $validated['gemini_fallback_model']);
        }

        if (isset($validated['gemini_image_model'])) {
            Setting::set('gemini_image_model', $validated['gemini_image_model']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Gemini AI settings saved successfully.',
        ]);
    }

    /**
     * Refresh live Gemini models list from Google.
     */
    public function refreshGeminiModels(GeminiService $gemini): JsonResponse
    {
        $models = $gemini->fetchAvailableModels(true);

        return response()->json([
            'success' => true,
            'content_models' => $models['content'] ?? [],
            'image_models' => $models['image'] ?? [],
            'message' => 'Available Gemini models refreshed successfully from Google API.',
        ]);
    }

    /**
     * Test live Gemini connection.
     */
    public function testGemini(GeminiService $gemini): JsonResponse
    {
        $result = $gemini->testConnection();

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Clear application cache.
     */
    public function clearCache(Request $request): JsonResponse
    {
        Artisan::call('cache:clear');
        Artisan::call('config:clear');

        return response()->json([
            'message' => 'System cache cleared successfully.',
        ]);
    }
}
