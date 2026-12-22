<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BlogController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SettingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

$apiRoutes = function () {
    // Admin Login (No registration, only admin access)
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // Protected Admin Routes
    Route::middleware('auth:sanctum')->group(function () {
        // User & Profile
        Route::get('/user', [AuthController::class, 'user']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/logout', [AuthController::class, 'logout']);

        // Dashboard Analytics & Alerts
        Route::get('/dashboard', [DashboardController::class, 'index']);

        // Products CRUD & Archive
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{id}', [ProductController::class, 'show']);
        Route::post('/products', [ProductController::class, 'store']);
        Route::post('/products/{id}', [ProductController::class, 'update']); // Supports multipart image update
        Route::put('/products/{id}', [ProductController::class, 'update']);
        Route::delete('/products/{id}', [ProductController::class, 'destroy']);
        Route::post('/products/{id}/archive', [ProductController::class, 'archive']);
        Route::post('/products/{id}/restore', [ProductController::class, 'restore']);
        Route::post('/products/{id}/toggle-market', [ProductController::class, 'toggleMarketStatus']);

        // AI Products Automation (Mobile)
        Route::post('/products/ai/generate-batch', [\App\Http\Controllers\Api\AiProductController::class, 'generateBatch']);
        Route::get('/products/ai/tasks/{task}', [\App\Http\Controllers\Api\AiProductController::class, 'getTaskStatus']);
        Route::post('/products/ai/commit-batch', [\App\Http\Controllers\Api\AiProductController::class, 'commitBatch']);
        Route::post('/products/ai/bulk-edit', [\App\Http\Controllers\Api\AiProductController::class, 'bulkEdit']);
        Route::post('/products/ai/commit-bulk-edit', [\App\Http\Controllers\Api\AiProductController::class, 'commitBulkEdit']);
        Route::post('/products/ai/regenerate-image', [\App\Http\Controllers\Api\AiProductController::class, 'regenerateImage']);
        Route::post('/products/ai/regenerate-content', [\App\Http\Controllers\Api\AiProductController::class, 'regenerateContent']);
        Route::post('/products/ai/stock-images', [\App\Http\Controllers\Api\AiProductController::class, 'searchStockImages']);
        Route::post('/products/ai/select-stock-image', [\App\Http\Controllers\Api\AiProductController::class, 'selectStockImage']);

        // Product Categories
        Route::get('/categories', [ProductController::class, 'categories']);
        Route::post('/categories', [ProductController::class, 'storeCategory']);

        // Orders Management
        Route::get('/orders/stats', [OrderController::class, 'stats']);
        Route::get('/orders', [OrderController::class, 'index']);
        Route::get('/orders/{id}', [OrderController::class, 'show']);
        Route::patch('/orders/{id}/status', [OrderController::class, 'updateStatus']);

        // Services CRUD & Categories
        Route::get('/service-categories', [ServiceController::class, 'categories']);
        Route::post('/service-categories', [ServiceController::class, 'storeCategory']);
        Route::get('/services', [ServiceController::class, 'index']);
        Route::get('/services/{id}', [ServiceController::class, 'show']);
        Route::post('/services', [ServiceController::class, 'store']);
        Route::put('/services/{id}', [ServiceController::class, 'update']);
        Route::delete('/services/{id}', [ServiceController::class, 'destroy']);

        // Quotes Management
        Route::get('/quotes', [QuoteController::class, 'index']);
        Route::get('/quotes/{id}', [QuoteController::class, 'show']);
        Route::patch('/quotes/{id}/status', [QuoteController::class, 'updateStatus']);
        Route::delete('/quotes/{id}', [QuoteController::class, 'destroy']);

        // Blog Articles & Categories
        Route::get('/blog-categories', [BlogController::class, 'categories']);
        Route::get('/blog-posts', [BlogController::class, 'index']);
        Route::get('/blog-posts/{id}', [BlogController::class, 'show']);
        Route::post('/blog-posts', [BlogController::class, 'store']);
        Route::post('/blog-posts/{id}', [BlogController::class, 'update']);
        Route::put('/blog-posts/{id}', [BlogController::class, 'update']);
        Route::patch('/blog-posts/{id}/publish', [BlogController::class, 'togglePublish']);
        Route::post('/blog-posts/{id}/cancel-countdown', [BlogController::class, 'cancelAutoPublish']);
        Route::delete('/blog-posts/{id}', [BlogController::class, 'destroy']);

        // Executive Analytics & Reports
        Route::get('/reports/summary', [ReportController::class, 'summary']);

        // Settings & System
        Route::get('/settings', [SettingController::class, 'index']);
        Route::post('/cache/clear', [SettingController::class, 'clearCache']);
        Route::get('/settings/gemini', [SettingController::class, 'getGeminiSettings']);
        Route::post('/settings/gemini', [SettingController::class, 'updateGeminiSettings']);
        Route::post('/settings/gemini/refresh-models', [SettingController::class, 'refreshGeminiModels']);
        Route::post('/settings/gemini/test', [SettingController::class, 'testGemini']);
    });
};

Route::prefix('v1')->group($apiRoutes);
Route::group([], $apiRoutes);
