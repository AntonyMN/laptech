<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Admin\AiProductController;





Route::get('/', function () {
    $seo = \App\Support\SeoBuilder::forHome(request());

    $diversifyProducts = function ($collection, int $limit, bool $distinctBrand = true) {
        $picked = collect();
        $usedImages = [];
        $usedBrands = [];

        foreach ($collection as $item) {
            if ($picked->count() >= $limit) {
                break;
            }
            $brand = strtoupper(strtok(trim((string) $item->name), ' '));
            $img = (string) ($item->image ?? '');
            if ($img && isset($usedImages[$img])) {
                continue;
            }
            if ($distinctBrand && $brand && isset($usedBrands[$brand])) {
                continue;
            }
            $picked->push($item);
            if ($img) {
                $usedImages[$img] = true;
            }
            if ($brand) {
                $usedBrands[$brand] = true;
            }
        }

        if ($picked->count() < $limit) {
            foreach ($collection as $item) {
                if ($picked->count() >= $limit) {
                    break;
                }
                if ($picked->contains('id', $item->id)) {
                    continue;
                }
                $img = (string) ($item->image ?? '');
                if ($img && isset($usedImages[$img])) {
                    continue;
                }
                $picked->push($item);
                if ($img) {
                    $usedImages[$img] = true;
                }
            }
        }

        return $picked->values();
    };

    $featuredCategories = \App\Models\Category::whereHas('products', function ($q) {
        $q->storefront()->where('is_featured', true);
    })
    ->get()
    ->map(function ($category) use ($diversifyProducts) {
        $candidates = $category->products()
            ->with('category')
            ->storefront()
            ->where('is_featured', true)
            ->latest()
            ->limit(80)
            ->get();

        $category->setRelation('products', $diversifyProducts($candidates, 4, true));
        return $category;
    });

    // Build a balanced, round-robin, image-diverse Top Featured Products grid across categories
    $featuredPool = collect();
    $maxPerCat = $featuredCategories->max(fn ($c) => $c->products->count()) ?? 0;
    for ($i = 0; $i < $maxPerCat; $i++) {
        foreach ($featuredCategories as $cat) {
            if (isset($cat->products[$i])) {
                $featuredPool->push($cat->products[$i]);
            }
        }
    }
    $extraFeatured = \App\Models\Product::with('category')
        ->storefront()
        ->where('is_featured', true)
        ->latest()
        ->limit(30)
        ->get();
    $featuredProducts = $diversifyProducts($featuredPool->concat($extraFeatured)->unique('id'), 8, false);

    $preferredServerSlugs = [
        'dell-poweredge-r760-rack-server',
        'hpe-proliant-dl380-gen11-server',
        'cisco-ucs-c240-m5-server',
        'cisco-server-ucs-c240-m5',
        'dell-poweredge-t160-tower-server',
        'hpe-proliant-ml110-gen-10',
    ];
    $preferredServers = \App\Models\Product::with('category')
        ->storefront()
        ->whereHas('category', fn ($q) => $q->where('name', 'Servers'))
        ->whereIn('slug', $preferredServerSlugs)
        ->get();
    $fallbackServers = \App\Models\Product::with('category')
        ->storefront()
        ->whereHas('category', fn ($q) => $q->where('name', 'Servers'))
        ->latest()
        ->limit(15)
        ->get();
    $serverProducts = $diversifyProducts($preferredServers->concat($fallbackServers)->unique('id'), 4, false);

    return Inertia::render('Welcome', [
        'seo' => $seo,
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'categories' => \App\Models\Category::has('activeProducts')->get(),
        'serverProducts' => $serverProducts,
        'featuredProducts' => $featuredProducts,
        'featuredCategories' => $featuredCategories,
        'hotDeals' => \App\Models\Product::with('category')
            ->storefront()
            ->latest()
            ->limit(10)
            ->get(),
        'featuredServices' => \App\Models\Service::where('is_featured', true)
            ->orderBy('service_category_id')
            ->orderBy('id')
            ->get(),
    ])->withViewData(['seo' => $seo]);
})->name('welcome');

Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index'])->name('sitemap');
Route::get('/sitemap', fn () => redirect()->route('sitemap', [], 301));

Route::middleware('throttle:120,1')->group(function () {
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/products/category/{slug}', [ProductController::class, 'category'])->name('products.category');
    Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');

    Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('/services/{slug}', [ServiceController::class, 'show'])->name('services.show');

    Route::get('/blog', [\App\Http\Controllers\BlogController::class, 'index'])->name('blog.index');
    Route::get('/blog/{slug}', [\App\Http\Controllers\BlogController::class, 'show'])->name('blog.show');

    Route::get('/compare', [\App\Http\Controllers\CompareController::class, 'index'])->name('compare.index');
    Route::post('/compare/{product}', [\App\Http\Controllers\CompareController::class, 'add'])->name('compare.add');
    Route::delete('/compare/{product}', [\App\Http\Controllers\CompareController::class, 'remove'])->name('compare.remove');
    Route::delete('/compare', [\App\Http\Controllers\CompareController::class, 'clear'])->name('compare.clear');
});

Route::get('/quotes/create', [QuoteController::class, 'create'])->name('quotes.create');
Route::post('/quotes', [QuoteController::class, 'store'])->middleware('throttle:15,1')->name('quotes.store');

Route::get('/checkout', [OrderController::class, 'create'])->name('checkout');
Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:15,1')->name('orders.store');
Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');

Route::middleware(['auth'])->group(function () {
    // Other auth routes if any
});


Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/analytics', [AdminController::class, 'analytics'])->name('analytics.index');
    Route::get('/mobile-app/download', [AdminController::class, 'downloadMobileApp'])->name('mobile-app.download');

    // Products
    Route::middleware('can:manage products')->group(function () {
        Route::get('/products', [AdminController::class, 'products'])->name('products.index');
        Route::get('/products/export', [AdminController::class, 'exportProducts'])->name('products.export');
        Route::post('/products/import/preview', [AdminController::class, 'previewProductImport'])->name('products.import.preview');
        Route::post('/products/import', [AdminController::class, 'importProducts'])->name('products.import');
        Route::get('/products/create', [AdminController::class, 'createProduct'])->name('products.create');
        Route::post('/products', [AdminController::class, 'storeProduct'])->name('products.store');
        Route::get('/products/{product}/edit', [AdminController::class, 'editProduct'])->name('products.edit');
        Route::patch('/products/{product}', [AdminController::class, 'updateProduct'])->name('products.update');
        Route::delete('/products/{product}', [AdminController::class, 'deleteProduct'])->name('products.delete');
        Route::patch('/products/{product}/archive', [AdminController::class, 'archiveProduct'])->name('products.archive');
        Route::patch('/products/{product}/restore', [AdminController::class, 'restoreProduct'])->name('products.restore');
        Route::match(['post', 'patch'], '/products/{product}/toggle-market', [AdminController::class, 'toggleMarketStatus'])->name('products.toggle-market');
        Route::delete('/products/{product}/force-delete', [AdminController::class, 'forceDeleteProduct'])->name('products.force-delete');

        // AI Products Automation
        Route::post('/products/ai/generate-batch', [AiProductController::class, 'generateBatch'])->name('products.ai.generate-batch');
        Route::get('/products/ai/tasks/{task}', [AiProductController::class, 'getTaskStatus'])->name('products.ai.task-status');
        Route::post('/products/ai/commit-batch', [AiProductController::class, 'commitBatch'])->name('products.ai.commit-batch');
        Route::post('/products/ai/bulk-edit', [AiProductController::class, 'bulkEdit'])->name('products.ai.bulk-edit');
        Route::post('/products/ai/commit-bulk-edit', [AiProductController::class, 'commitBulkEdit'])->name('products.ai.commit-bulk-edit');
        Route::post('/products/ai/regenerate-image', [AiProductController::class, 'regenerateImage'])->name('products.ai.regenerate-image');
        Route::post('/products/ai/regenerate-content', [AiProductController::class, 'regenerateContent'])->name('products.ai.regenerate-content');
        Route::post('/products/ai/stock-images', [AiProductController::class, 'searchStockImages'])->name('products.ai.stock-images');
        Route::post('/products/ai/select-stock-image', [AiProductController::class, 'selectStockImage'])->name('products.ai.select-stock-image');
    });

    // Product Categories
    Route::middleware('can:manage categories')->group(function () {
        Route::get('/categories', [AdminController::class, 'categories'])->name('categories.index');
        Route::post('/categories', [AdminController::class, 'storeCategory'])->name('categories.store');
        Route::patch('/categories/{category}', [AdminController::class, 'updateCategory'])->name('categories.update');
        Route::delete('/categories/{category}', [AdminController::class, 'deleteCategory'])->name('categories.delete');
    });

    // Services + Service Categories
    Route::middleware('can:manage services')->group(function () {
        Route::get('/service-categories', [AdminController::class, 'serviceCategories'])->name('service-categories.index');
        Route::post('/service-categories', [AdminController::class, 'storeServiceCategory'])->name('service-categories.store');
        Route::patch('/service-categories/{category}', [AdminController::class, 'updateServiceCategory'])->name('service-categories.update');
        Route::delete('/service-categories/{category}', [AdminController::class, 'deleteServiceCategory'])->name('service-categories.delete');

        Route::get('/services', [AdminController::class, 'services'])->name('services.index');
        Route::get('/services/create', [AdminController::class, 'createService'])->name('services.create');
        Route::post('/services', [AdminController::class, 'storeService'])->name('services.store');
        Route::get('/services/{service}/edit', [AdminController::class, 'editService'])->name('services.edit');
        Route::patch('/services/{service}', [AdminController::class, 'updateService'])->name('services.update');
        Route::delete('/services/{service}', [AdminController::class, 'deleteService'])->name('services.delete');
    });

    // Orders
    Route::middleware('can:manage orders')->group(function () {
        Route::get('/orders', [AdminController::class, 'orders'])->name('orders.index');
        Route::get('/orders/{order}', [AdminController::class, 'showOrder'])->name('orders.show');
        Route::patch('/orders/{order}/status', [AdminController::class, 'updateOrderStatus'])->name('orders.update-status');
        Route::post('/orders/{order}/payments', [AdminController::class, 'recordPayment'])->name('orders.payments.store');
        Route::delete('/orders/{order}/payments/{payment}', [AdminController::class, 'deletePayment'])->name('orders.payments.destroy');
    });

    // Quotes
    Route::middleware('can:manage quotes')->group(function () {
        Route::get('/quotes', [AdminController::class, 'quotes'])->name('quotes.index');
        Route::patch('/quotes/{quote}/status', [AdminController::class, 'updateQuoteStatus'])->name('quotes.update-status');
        Route::post('/quotes/{quote}/respond', [AdminController::class, 'respondToQuote'])->name('quotes.respond');
    });

    // Blog
    Route::middleware('can:manage blog')->group(function () {
        Route::get('/blog-categories', [AdminController::class, 'blogCategories'])->name('blog-categories.index');
        Route::post('/blog-categories', [AdminController::class, 'storeBlogCategory'])->name('blog-categories.store');
        Route::patch('/blog-categories/{category}', [AdminController::class, 'updateBlogCategory'])->name('blog-categories.update');
        Route::delete('/blog-categories/{category}', [AdminController::class, 'deleteBlogCategory'])->name('blog-categories.delete');

        Route::get('/blog-posts', [AdminController::class, 'blogPosts'])->name('blog-posts.index');
        Route::get('/blog-posts/create', [AdminController::class, 'createBlogPost'])->name('blog-posts.create');
        Route::post('/blog-posts', [AdminController::class, 'storeBlogPost'])->name('blog-posts.store');
        Route::post('/blog-posts/generate', [AdminController::class, 'generateBlogPost'])->name('blog-posts.generate');
        Route::get('/blog-posts/rss-feeds', [AdminController::class, 'fetchBlogRssHeadlines'])->name('blog-posts.rss-feeds');
        Route::post('/blog-posts/stock-images', [AdminController::class, 'searchBlogStockImages'])->name('blog-posts.stock-images');
        Route::post('/blog-posts/select-stock-image', [AdminController::class, 'selectBlogStockImage'])->name('blog-posts.select-stock-image');
        Route::post('/blog-posts/generate-image', [AdminController::class, 'generateBlogImage'])->name('blog-posts.generate-image');
        Route::post('/blog-posts/run-daily', [AdminController::class, 'runDailyBlogNow'])->name('blog-posts.run-daily');
        Route::post('/blog-posts/{post}/cancel-countdown', [AdminController::class, 'cancelBlogAutoPublish'])->name('blog-posts.cancel-countdown');
        Route::post('/blog-posts/{post}/publish-now', [AdminController::class, 'publishBlogPostNow'])->name('blog-posts.publish-now');
        Route::post('/blog-posts/{post}/regenerate-content', [AdminController::class, 'regenerateBlogPostContent'])->name('blog-posts.regenerate-content');
        Route::post('/blog-posts/{post}/refetch-image', [AdminController::class, 'refetchBlogPostImage'])->name('blog-posts.refetch-image');
        Route::get('/blog-posts/{post}/edit', [AdminController::class, 'editBlogPost'])->name('blog-posts.edit');
        Route::match(['post', 'patch'], '/blog-posts/{post}', [AdminController::class, 'updateBlogPost'])->name('blog-posts.update'); // Supports both direct POST/PATCH and POST+_method=PATCH multipart uploads
        Route::delete('/blog-posts/{post}', [AdminController::class, 'deleteBlogPost'])->name('blog-posts.delete');
    });

    // Users & Roles
    Route::middleware('can:manage users')->group(function () {
        Route::get('/users', [AdminController::class, 'users'])->name('users.index');
        Route::patch('/users/{user}', [AdminController::class, 'updateUser'])->name('users.update');
    });

    // Audit trail
    Route::middleware('can:view audit')->group(function () {
        Route::get('/audit', [AdminController::class, 'audit'])->name('audit.index');
    });

    // Settings
    Route::middleware('can:manage settings')->group(function () {
        Route::get('/settings', [AdminController::class, 'settings'])->name('settings.index');
        Route::post('/settings', [AdminController::class, 'updateSettings'])->name('settings.update');
        Route::post('/settings/test-gemini', [AdminController::class, 'testGemini'])->name('settings.test-gemini');
        Route::post('/settings/refresh-gemini-models', [AdminController::class, 'refreshGeminiModels'])->name('settings.refresh-gemini-models');
    });
});





Route::get('/dashboard', function () {
    return Inertia::render('Dashboard', [
        'orders' => \App\Models\Order::with('payments')->where('user_id', auth()->id())->latest()->get(),
        'quotes' => \App\Models\Quote::with(['service', 'respondedBy'])->where('user_id', auth()->id())->latest()->get(),
    ]);
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    
    Route::get('/wishlist', [\App\Http\Controllers\WishlistController::class, 'index'])->name('wishlist.index');
    Route::post('/wishlist/{product}/toggle', [\App\Http\Controllers\WishlistController::class, 'toggle'])->name('wishlist.toggle');
});

require __DIR__.'/auth.php';
