<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\Order;
use App\Models\Quote;
use App\Models\User;
use Inertia\Inertia;
use App\Models\Category;
use App\Models\ServiceCategory;
use App\Models\Service;
use App\Services\CalendarObservanceService;
use App\Services\FreeImageService;
use App\Services\GeminiService;
use App\Services\HtmlSanitizer;
use App\Services\ImageWatermarkService;
use App\Services\ProductBulkService;
use App\Services\RssFeedService;
use Illuminate\Support\Facades\Artisan;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Spatie\Permission\Models\Role;
use Spatie\Activitylog\Models\Activity;
use App\Models\PageView;
use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class AdminController extends Controller
{
    public function dashboard()
    {
        $sevenDaysAgo = now()->subDays(7);
        $humanViews7d = PageView::where('created_at', '>=', $sevenDaysAgo)->where('device_type', '!=', 'bot');

        $topPages = (clone $humanViews7d)
            ->selectRaw('path, MAX(route_name) as route_name, COUNT(*) as views')
            ->groupBy('path')
            ->orderByDesc('views')
            ->limit(4)
            ->get();

        $topReferrers = (clone $humanViews7d)
            ->selectRaw('referrer_host, COUNT(*) as views')
            ->groupBy('referrer_host')
            ->orderByDesc('views')
            ->limit(4)
            ->get()
            ->map(fn ($row) => [
                'referrer_host' => $row->referrer_host ?: 'Direct / Bookmark',
                'views' => (int) $row->views,
            ]);

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'total_orders' => \App\Models\Order::count(),
                'total_quotes' => \App\Models\Quote::count(),
                'total_products' => \App\Models\Product::count(),
                'total_users' => User::count(),
                'total_blog_posts' => \App\Models\BlogPost::count(),
                'revenue' => \App\Models\Order::sum('total'),
            ],
            'recent_orders' => Order::latest()->limit(5)->get(),
            'analytics' => [
                'today_views' => PageView::where('created_at', '>=', now()->startOfDay())->where('device_type', '!=', 'bot')->count(),
                'views_7d' => (clone $humanViews7d)->count(),
                'unique_7d' => (clone $humanViews7d)->distinct('ip_address')->count('ip_address'),
                'top_pages' => $topPages,
                'top_referrers' => $topReferrers,
            ],
            'mobileApp' => $this->mobileAppMeta(),
        ]);
    }

    public function downloadMobileApp()
    {
        $path = public_path('downloads/laptech-admin.apk');
        if (! is_file($path)) {
            return back()->with('error', 'Android APK package is not available yet.');
        }

        return response()->download($path, 'laptech-admin.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }

    protected function mobileAppMeta(): array
    {
        $path = public_path('downloads/laptech-admin.apk');
        $exists = is_file($path);

        return [
            'available' => $exists,
            'filename' => 'laptech-admin.apk',
            'size_mb' => $exists ? round(filesize($path) / 1048576, 1) : null,
            'updated_at' => $exists ? Carbon::createFromTimestamp(filemtime($path))->toDateTimeString() : null,
        ];
    }

    // Analytics & Page Views
    public function analytics(Request $request)
    {
        $period = (string) $request->input('period', '7d');
        $search = trim((string) $request->input('search', ''));
        $device = (string) $request->input('device', 'all');
        $includeBots = filter_var($request->input('include_bots', false), FILTER_VALIDATE_BOOLEAN);

        $since = match ($period) {
            'today' => now()->startOfDay(),
            '30d' => now()->subDays(30),
            'all' => null,
            default => now()->subDays(7),
        };

        $baseQuery = PageView::query()
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->when(! $includeBots && $device !== 'bot', fn ($q) => $q->where('device_type', '!=', 'bot'))
            ->when($device !== 'all', fn ($q) => $q->where('device_type', $device))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('path', 'like', "%{$search}%")
                        ->orWhere('route_name', 'like', "%{$search}%")
                        ->orWhere('referrer_host', 'like', "%{$search}%")
                        ->orWhere('referrer', 'like', "%{$search}%")
                        ->orWhere('ip_address', 'like', "%{$search}%");
                });
            });

        $totalViews = (clone $baseQuery)->count();
        $uniqueVisitors = (clone $baseQuery)->distinct('ip_address')->count('ip_address');
        $todayViews = PageView::where('created_at', '>=', now()->startOfDay())
            ->when(! $includeBots, fn ($q) => $q->where('device_type', '!=', 'bot'))
            ->count();

        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $appHost = str_starts_with($appHost, 'www.') ? substr($appHost, 4) : $appHost;

        $externalReferrerViews = (clone $baseQuery)
            ->whereNotNull('referrer_host')
            ->where('referrer_host', '!=', 'Direct / Bookmark')
            ->when($appHost !== '', fn ($q) => $q->where('referrer_host', '!=', $appHost))
            ->count();

        $topPages = (clone $baseQuery)
            ->selectRaw('path, MAX(route_name) as route_name, COUNT(*) as views, COUNT(DISTINCT ip_address) as unique_visitors')
            ->groupBy('path')
            ->orderByDesc('views')
            ->limit(10)
            ->get();

        $topReferrers = (clone $baseQuery)
            ->selectRaw('referrer_host, COUNT(*) as views, COUNT(DISTINCT ip_address) as unique_visitors, MAX(referrer) as sample_referrer')
            ->groupBy('referrer_host')
            ->orderByDesc('views')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'referrer_host' => $row->referrer_host ?: 'Direct / Bookmark',
                'views' => (int) $row->views,
                'unique_visitors' => (int) $row->unique_visitors,
                'sample_referrer' => $row->sample_referrer,
                'is_external' => ! empty($row->referrer_host)
                    && $row->referrer_host !== 'Direct / Bookmark'
                    && $row->referrer_host !== $appHost,
            ]);

        $trendRaw = PageView::query()
            ->where('created_at', '>=', now()->subDays(13)->startOfDay())
            ->when(! $includeBots, fn ($q) => $q->where('device_type', '!=', 'bot'))
            ->selectRaw('DATE(created_at) as day, COUNT(*) as views')
            ->groupByRaw('DATE(created_at)')
            ->pluck('views', 'day');

        $dailyTrend = collect(range(13, 0))->map(function (int $daysAgo) use ($trendRaw) {
            $date = now()->subDays($daysAgo)->toDateString();
            return [
                'date' => $date,
                'label' => now()->subDays($daysAgo)->format('M j'),
                'views' => (int) ($trendRaw[$date] ?? 0),
            ];
        })->values();

        $deviceCounts = (clone $baseQuery)
            ->selectRaw('device_type, COUNT(*) as count')
            ->groupBy('device_type')
            ->pluck('count', 'device_type');

        $views = (clone $baseQuery)
            ->with('user:id,name')
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (PageView $v) => [
                'id' => $v->id,
                'path' => $v->path,
                'route_name' => $v->route_name,
                'referrer' => $v->referrer,
                'referrer_host' => $v->referrer_host ?: 'Direct / Bookmark',
                'ip_address' => $v->ip_address,
                'device_type' => $v->device_type,
                'user_name' => $v->user?->name,
                'created_at_human' => $v->created_at?->diffForHumans(),
                'created_at_full' => $v->created_at?->toDayDateTimeString(),
            ]);

        return Inertia::render('Admin/Analytics/Index', [
            'summary' => [
                'total_views' => $totalViews,
                'today_views' => $todayViews,
                'unique_visitors' => $uniqueVisitors,
                'external_referrer_views' => $externalReferrerViews,
            ],
            'topPages' => $topPages,
            'topReferrers' => $topReferrers,
            'dailyTrend' => $dailyTrend,
            'deviceBreakdown' => [
                'desktop' => (int) ($deviceCounts['desktop'] ?? 0),
                'mobile' => (int) ($deviceCounts['mobile'] ?? 0),
                'tablet' => (int) ($deviceCounts['tablet'] ?? 0),
                'bot' => (int) ($deviceCounts['bot'] ?? 0),
            ],
            'views' => $views,
            'filters' => [
                'period' => $period,
                'search' => $search,
                'device' => $device,
                'include_bots' => $includeBots,
            ],
        ]);
    }

    // Categories
    public function categories()
    {
        return Inertia::render('Admin/Categories/Index', [
            'categories' => Category::withCount('products')->get(),
        ]);
    }

    public function storeCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:categories',
            'description' => 'nullable|string',
        ]);

        Category::create($validated);
        return back()->with('success', 'Category created.');
    }

    public function updateCategory(Request $request, Category $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:categories,slug,' . $category->id,
            'description' => 'nullable|string',
        ]);

        $category->update($validated);
        return back()->with('success', 'Category updated.');
    }

    public function deleteCategory(Category $category)
    {
        if ($category->products()->count() > 0) {
            return back()->with('error', 'Cannot delete category with products.');
        }
        $category->delete();
        return back()->with('success', 'Category deleted.');
    }

    // Service Categories
    public function serviceCategories()
    {
        return Inertia::render('Admin/ServiceCategories/Index', [
            'categories' => ServiceCategory::withCount('services')->get(),
        ]);
    }

    public function storeServiceCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:service_categories',
        ]);

        ServiceCategory::create($validated);
        return back()->with('success', 'Service category created.');
    }

    public function updateServiceCategory(Request $request, ServiceCategory $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:service_categories,slug,' . $category->id,
        ]);

        $category->update($validated);
        return back()->with('success', 'Service category updated.');
    }

    public function deleteServiceCategory(ServiceCategory $category)
    {
        if ($category->services()->count() > 0) {
            return back()->with('error', 'Cannot delete category with services.');
        }
        $category->delete();
        return back()->with('success', 'Service category deleted.');
    }

    // Services
    public function services(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $categoryId = (string) $request->input('category', '');

        $services = Service::with('category')
            ->when($categoryId !== '' && is_numeric($categoryId), fn ($q) => $q->where('service_category_id', (int) $categoryId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Admin/Services/Index', [
            'services' => $services,
            'categories' => ServiceCategory::orderBy('name')->get(['id', 'name']),
            'filters' => ['search' => $search, 'category' => $categoryId],
        ]);
    }

    public function createService()
    {
        return Inertia::render('Admin/Services/Create', [
            'categories' => ServiceCategory::all(),
        ]);
    }

    public function storeService(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:services',
            'description' => 'required|string',
            'features' => 'required|array|min:3|max:3',
            'icon' => 'required|string',
            'is_featured' => 'boolean',
            'service_category_id' => 'required|exists:service_categories,id',
        ]);

        Service::create($validated);
        return redirect()->route('admin.services.index')->with('success', 'Service created.');
    }

    public function editService(Service $service)
    {
        return Inertia::render('Admin/Services/Edit', [
            'service' => $service,
            'categories' => ServiceCategory::all(),
        ]);
    }

    public function updateService(Request $request, Service $service)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:services,slug,' . $service->id,
            'description' => 'required|string',
            'features' => 'required|array|min:3|max:3',
            'icon' => 'required|string',
            'is_featured' => 'boolean',
            'service_category_id' => 'required|exists:service_categories,id',
        ]);

        $service->update($validated);
        return redirect()->route('admin.services.index')->with('success', 'Service updated.');
    }

    public function deleteService(Service $service)
    {
        $service->delete();
        return back()->with('success', 'Service deleted.');
    }

    // Products
    public function products(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $archiveFilter = $request->input('archived', 'active'); // 'active', 'archived', 'out_of_market', or 'all'

        $products = Product::with('category')
            ->when($archiveFilter === 'active', fn ($q) => $q->active()->inMarket())
            ->when($archiveFilter === 'archived', fn ($q) => $q->archived())
            ->when($archiveFilter === 'out_of_market', fn ($q) => $q->outOfMarket())
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Admin/Products/Index', [
            'products' => $products,
            'categories' => Category::orderBy('name')->get(),
            'filters' => ['search' => $search, 'archived' => $archiveFilter],
            'aiTier' => Setting::get('gemini_tier', 'free'),
        ]);
    }

    public function createProduct()
    {
        return Inertia::render('Admin/Products/Create', [
            'categories' => Category::all(),
        ]);
    }

    public function storeProduct(Request $request, HtmlSanitizer $sanitizer)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:products',
            'description' => 'required|string',
            'price' => 'required|numeric',
            'stock' => 'nullable|integer',
            'category_id' => 'required|exists:categories,id',
            'image_file' => 'nullable|image|max:2048',
            'image' => 'nullable|string',
            'specifications' => 'nullable|array',
            'is_featured' => 'boolean',
            'is_out_of_market' => 'boolean',
            'status' => 'required|string|in:Brand new,Ex-UK,Certified Refurbished',
        ]);

        $validated['description'] = $sanitizer->clean($validated['description']);

        if ($request->hasFile('image_file')) {
            $path = $request->file('image_file')->store('products', 'public');
            app(ImageWatermarkService::class)->applyToPublicDiskPath($path);
            $validated['image'] = '/storage/' . $path;
        }

        // Convert specifications array to associative array
        if ($request->has('specifications') && is_array($request->specifications)) {
            $specs = [];
            foreach ($request->specifications as $spec) {
                if (isset($spec['key']) && isset($spec['value']) && $spec['key'] !== '') {
                    $specs[$spec['key']] = $spec['value'];
                }
            }
            $validated['specifications'] = $specs;
        }

        if (!empty($validated['is_out_of_market'])) {
            $validated['out_of_market_at'] = now();
        }

        Product::create($validated);

        return redirect()->route('admin.products.index')->with('success', 'Product created successfully.');
    }

    public function editProduct(Product $product)
    {
        return Inertia::render('Admin/Products/Edit', [
            'product' => $product,
            'categories' => Category::all(),
            'aiTier' => Setting::get('gemini_tier', 'free'),
        ]);
    }

    public function updateProduct(Request $request, Product $product, HtmlSanitizer $sanitizer)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:products,slug,' . $product->id,
            'description' => 'required|string',
            'price' => 'required|numeric',
            'stock' => 'nullable|integer',
            'category_id' => 'required|exists:categories,id',
            'image_file' => 'nullable|image|max:2048',
            'image' => 'nullable|string',
            'specifications' => 'nullable|array',
            'is_featured' => 'boolean',
            'is_out_of_market' => 'boolean',
            'status' => 'required|string|in:Brand new,Ex-UK,Certified Refurbished',
        ]);

        $validated['description'] = $sanitizer->clean($validated['description']);

        if ($request->hasFile('image_file')) {
            $path = $request->file('image_file')->store('products', 'public');
            app(ImageWatermarkService::class)->applyToPublicDiskPath($path);
            $validated['image'] = '/storage/' . $path;
        }

        // Convert specifications array to associative array
        if ($request->has('specifications') && is_array($request->specifications)) {
            $specs = [];
            foreach ($request->specifications as $spec) {
                if (isset($spec['key']) && isset($spec['value']) && $spec['key'] !== '') {
                    $specs[$spec['key']] = $spec['value'];
                }
            }
            $validated['specifications'] = $specs;
        }

        if (isset($validated['is_out_of_market'])) {
            $validated['out_of_market_at'] = $validated['is_out_of_market'] ? ($product->out_of_market_at ?: now()) : null;
        }

        $product->update($validated);

        return redirect()->route('admin.products.index')->with('success', 'Product updated successfully.');
    }

    public function toggleMarketStatus(Request $request, Product $product)
    {
        $newStatus = ! $product->is_out_of_market;
        $product->update([
            'is_out_of_market' => $newStatus,
            'out_of_market_at' => $newStatus ? now() : null,
        ]);

        $state = $newStatus ? 'marked as out of market.' : 'returned to market.';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_out_of_market' => $newStatus,
                'message' => "'{$product->name}' {$state}",
            ]);
        }

        return back()->with('success', "'{$product->name}' {$state}");
    }

    public function deleteProduct(Product $product)
    {
        $product->delete();
        return back()->with('success', 'Product deleted successfully.');
    }

    public function archiveProduct(Product $product)
    {
        $product->update([
            'is_archived' => true,
            'archived_at' => now(),
        ]);
        return back()->with('success', "'{$product->name}' has been archived.");
    }

    public function restoreProduct(Product $product)
    {
        $product->update([
            'is_archived' => false,
            'archived_at' => null,
        ]);
        return back()->with('success', "'{$product->name}' has been restored.");
    }

    public function forceDeleteProduct(Product $product)
    {
        if (!$product->is_archived) {
            return back()->with('error', 'Only archived products can be permanently deleted. Archive it first.');
        }

        // Delete the product image from disk
        $imagePath = $product->image;
        if ($imagePath) {
            // Handle /storage/products/... paths (stored via Storage::disk('public'))
            if (str_starts_with($imagePath, '/storage/')) {
                $relativePath = str_replace('/storage/', '', $imagePath);
                \Illuminate\Support\Facades\Storage::disk('public')->delete($relativePath);
            }
            // Handle /images/... paths (static in public/images/)
            elseif (str_starts_with($imagePath, '/images/')) {
                $publicPath = public_path($imagePath);
                if (file_exists($publicPath)) {
                    @unlink($publicPath);
                }
            }
        }

        $name = $product->name;
        $product->delete();

        return back()->with('success', "'{$name}' has been permanently deleted.");
    }

    // Bulk product export / import

    public function exportProducts(ProductBulkService $service)
    {
        $spreadsheet = $service->buildExport();
        $writer = new XlsxWriter($spreadsheet);
        $filename = 'products-' . now()->format('Y-m-d') . '.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function previewProductImport(Request $request, ProductBulkService $service)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $rows = $service->rowsFromFile($request->file('file'));
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Could not read that file. Please upload the exported .xlsx spreadsheet.',
            ], 422);
        }

        return response()->json($service->analyze($rows));
    }

    public function importProducts(Request $request, ProductBulkService $service)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        try {
            $rows = $service->rowsFromFile($request->file('file'));
            $result = $service->commit($rows);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'The import could not be completed.',
            ], 422);
        }

        activity('bulk-import')
            ->causedBy($request->user())
            ->withProperties($result)
            ->log("Bulk product import — {$result['updated']} updated, {$result['created']} created, {$result['categoriesCreated']} new categories");

        return response()->json([
            'message' => "Import complete — {$result['updated']} updated, {$result['created']} created, {$result['categoriesCreated']} new categories.",
            'result' => $result,
        ]);
    }

    // Blog Categories
    public function blogCategories()
    {
        return Inertia::render('Admin/Blog/Categories/Index', [
            'categories' => \App\Models\BlogCategory::withCount('posts')->get(),
        ]);
    }

    public function storeBlogCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:blog_categories',
            'description' => 'nullable|string',
        ]);

        \App\Models\BlogCategory::create($validated);

        return redirect()->back()->with('success', 'Blog category created.');
    }

    public function updateBlogCategory(Request $request, \App\Models\BlogCategory $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:blog_categories,slug,' . $category->id,
            'description' => 'nullable|string',
        ]);

        $category->update($validated);

        return redirect()->back()->with('success', 'Blog category updated.');
    }

    public function deleteBlogCategory(\App\Models\BlogCategory $category)
    {
        $category->delete();
        return redirect()->back()->with('success', 'Blog category deleted.');
    }

    // Blog Posts
    public function blogPosts(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');

        $posts = \App\Models\BlogPost::with('category')
            ->when($status === 'published', fn ($q) => $q->where('is_published', true))
            ->when($status === 'draft', fn ($q) => $q->where('is_published', false))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('excerpt', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Admin/Blog/Posts/Index', [
            'posts' => $posts,
            'filters' => ['search' => $search, 'status' => $status],
            'aiTier' => Setting::get('gemini_tier', 'free'),
            'autoBlogStatus' => [
                'enabled' => filter_var(Setting::get('blog_auto_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'time' => Setting::get('blog_auto_time', '08:00'),
                'publish' => filter_var(Setting::get('blog_auto_publish', false), FILTER_VALIDATE_BOOLEAN),
                'last_run' => Setting::get('blog_auto_last_run'),
            ],
        ]);
    }

    public function createBlogPost(RssFeedService $rss, CalendarObservanceService $calendar)
    {
        return Inertia::render('Admin/Blog/Posts/Create', [
            'categories' => \App\Models\BlogCategory::all(),
            'aiTier' => Setting::get('gemini_tier', 'free'),
            'rssFeedsCount' => count($rss->getConfiguredFeeds()),
            'calendarContext' => $calendar->forDate(),
            'aiDefaults' => [
                'length' => Setting::get('blog_auto_length', 'medium'),
                'tone' => Setting::get('blog_auto_tone', 'professional'),
                'target_market' => Setting::get('blog_auto_target_market', 'SMEs & Startups'),
                'location' => Setting::get('blog_auto_location', 'Nairobi, Kenya'),
                'expertise' => Setting::get('blog_auto_expertise', 'intermediate'),
            ],
        ]);
    }

    public function storeBlogPost(Request $request)
    {
        $validated = $request->validate([
            'blog_category_id' => 'required|exists:blog_categories,id',
            'title' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:blog_posts',
            'excerpt' => 'nullable|string',
            'content' => 'required|string',
            'image_file' => 'nullable|image|max:4096',
            'featured_image' => 'nullable|string|max:500',
            'is_published' => 'boolean',
            'ai_generated' => 'boolean',
            'source_url' => 'nullable|string|max:1000',
            'generation_meta' => 'nullable|array',
        ]);

        if ($request->hasFile('image_file')) {
            $path = $request->file('image_file')->store('blog', 'public');
            app(ImageWatermarkService::class)->applyToPublicDiskPath($path);
            $validated['featured_image'] = '/storage/' . $path;
        }

        if ($validated['is_published'] ?? false) {
            $validated['published_at'] = now();
        }

        \App\Models\BlogPost::create($validated);

        return redirect()->route('admin.blog-posts.index')->with('success', 'Blog post created.');
    }

    public function editBlogPost(\App\Models\BlogPost $post, RssFeedService $rss, CalendarObservanceService $calendar)
    {
        return Inertia::render('Admin/Blog/Posts/Edit', [
            'post' => $post,
            'categories' => \App\Models\BlogCategory::all(),
            'aiTier' => Setting::get('gemini_tier', 'free'),
            'rssFeedsCount' => count($rss->getConfiguredFeeds()),
            'calendarContext' => $calendar->forDate(),
            'aiDefaults' => [
                'length' => Setting::get('blog_auto_length', 'medium'),
                'tone' => Setting::get('blog_auto_tone', 'professional'),
                'target_market' => Setting::get('blog_auto_target_market', 'SMEs & Startups'),
                'location' => Setting::get('blog_auto_location', 'Nairobi, Kenya'),
                'expertise' => Setting::get('blog_auto_expertise', 'intermediate'),
            ],
        ]);
    }

    public function updateBlogPost(Request $request, \App\Models\BlogPost $post)
    {
        $validated = $request->validate([
            'blog_category_id' => 'required|exists:blog_categories,id',
            'title' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:blog_posts,slug,' . $post->id,
            'excerpt' => 'nullable|string',
            'content' => 'required|string',
            'image_file' => 'nullable|image|max:4096',
            'featured_image' => 'nullable|string|max:500',
            'is_published' => 'boolean',
            'ai_generated' => 'boolean',
            'source_url' => 'nullable|string|max:1000',
            'generation_meta' => 'nullable|array',
        ]);

        if ($request->hasFile('image_file')) {
            $path = $request->file('image_file')->store('blog', 'public');
            app(ImageWatermarkService::class)->applyToPublicDiskPath($path);
            $validated['featured_image'] = '/storage/' . $path;
        }

        if (($validated['is_published'] ?? false) && !$post->is_published) {
            $validated['published_at'] = now();
        }

        $post->update($validated);

        return redirect()->route('admin.blog-posts.index')->with('success', 'Blog post updated.');
    }

    public function generateBlogPost(Request $request, GeminiService $gemini)
    {
        $validated = $request->validate([
            'topic' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:4000',
            'length' => 'nullable|string|in:short,medium,long',
            'tone' => 'nullable|string|in:professional,conversational,technical,buyers_guide,editorial',
            'target_market' => 'nullable|string|max:150',
            'location' => 'nullable|string|max:150',
            'expertise' => 'nullable|string|in:beginner,intermediate,expert',
            'rss_item' => 'nullable|array',
            'use_rss' => 'nullable|boolean',
            'include_image' => 'nullable|boolean',
            'image_mode' => 'nullable|string|in:auto,lookup,unsplash,ai',
            'image_query' => 'nullable|string|max:200',
        ]);

        if (empty($gemini->getApiKey())) {
            $message = 'Gemini API key is not configured. Configure it in Admin -> Settings.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $message], 422)
                : back()->with('error', $message);
        }

        $existingTitles = \App\Models\BlogPost::latest()->limit(15)->pluck('title')->toArray();

        $generated = $gemini->generateStructuredBlogPost([
            'topic' => $validated['topic'] ?? '',
            'notes' => $validated['notes'] ?? '',
            'length' => $validated['length'] ?? Setting::get('blog_auto_length', 'medium'),
            'tone' => $validated['tone'] ?? Setting::get('blog_auto_tone', 'professional'),
            'target_market' => $validated['target_market'] ?? Setting::get('blog_auto_target_market', 'SMEs & Startups'),
            'location' => $validated['location'] ?? Setting::get('blog_auto_location', 'Nairobi, Kenya'),
            'expertise' => $validated['expertise'] ?? Setting::get('blog_auto_expertise', 'intermediate'),
            'rss_item' => $validated['rss_item'] ?? null,
            'use_rss' => $validated['use_rss'] ?? false,
            'existing_titles' => $existingTitles,
        ]);

        if (empty($generated['content'])) {
            $detail = $gemini->getLastError();
            $message = $detail
                ? "Failed to generate content ({$detail}). Please check your Gemini settings or try again."
                : 'Failed to generate content. Please check your Gemini API key or model settings.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $message], 422)
                : back()->with('error', $message);
        }

        $featuredImage = null;
        if ($request->boolean('include_image')) {
            $featuredImage = $gemini->resolveBlogFeaturedImage(
                $generated['title'] ?: ($validated['topic'] ?? 'Technology Insight'),
                $validated['image_query'] ?? ($generated['image_query'] ?? null),
                $validated['image_mode'] ?? 'auto'
            );
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'title' => $generated['title'],
                'slug' => $generated['slug'],
                'excerpt' => $generated['excerpt'],
                'content' => $generated['content'],
                'image_query' => $generated['image_query'],
                'source_url' => $generated['source_url'],
                'tier' => $generated['tier'],
                'featured_image' => $featuredImage,
                'observances' => $generated['observances'] ?? [],
            ]);
        }

        return back()->with([
            'success' => 'Content generated successfully!',
            'generated_content' => $generated['content'],
        ]);
    }

    public function fetchBlogRssHeadlines(RssFeedService $rss)
    {
        return response()->json([
            'success' => true,
            'items' => $rss->fetchLatestItems(null, 15, true),
            'feeds' => $rss->getConfiguredFeeds(),
        ]);
    }

    public function searchBlogStockImages(Request $request, FreeImageService $freeImages)
    {
        $validated = $request->validate([
            'query' => 'required|string|max:200',
            'limit' => 'nullable|integer|min:1|max:12',
        ]);

        return response()->json([
            'success' => true,
            'images' => $freeImages->search($validated['query'], $validated['limit'] ?? 6),
        ]);
    }

    public function selectBlogStockImage(Request $request, FreeImageService $freeImages)
    {
        $validated = $request->validate([
            'remote_url' => 'required|url|max:1000',
            'title' => 'nullable|string|max:200',
        ]);

        $path = $freeImages->downloadToStorage(
            $validated['remote_url'],
            'blog',
            $validated['title'] ?? 'blog'
        );

        if (! $path) {
            return response()->json([
                'success' => false,
                'message' => 'Could not save stock image.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'featured_image' => $path,
        ]);
    }

    public function generateBlogImage(Request $request, GeminiService $gemini)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'query' => 'nullable|string|max:200',
            'mode' => 'nullable|string|in:auto,lookup,unsplash,ai',
            'refetch' => 'nullable|boolean',
        ]);

        $url = $gemini->resolveBlogFeaturedImage(
            $validated['title'],
            $validated['query'] ?? null,
            $validated['mode'] ?? 'auto',
            $request->boolean('refetch')
        );

        if (! $url) {
            return response()->json([
                'success' => false,
                'message' => 'Could not resolve a featured image. Try entering a simpler search term or uploading directly.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'featured_image' => $url,
            'tier' => $gemini->getTier(),
        ]);
    }

    public function regenerateBlogPostContent(Request $request, \App\Models\BlogPost $post, GeminiService $gemini)
    {
        $validated = $request->validate([
            'guidance' => 'nullable|string|max:2000',
            'length' => 'nullable|string|in:short,medium,long',
            'tone' => 'nullable|string|in:professional,conversational,technical,buyers_guide,editorial',
            'expertise' => 'nullable|string|in:beginner,intermediate,expert',
        ]);

        if (empty($gemini->getApiKey())) {
            return response()->json([
                'success' => false,
                'message' => 'Gemini API key is not configured.',
            ], 422);
        }

        $meta = is_array($post->generation_meta) ? $post->generation_meta : [];
        $existingTitles = \App\Models\BlogPost::where('id', '!=', $post->id)->latest()->limit(15)->pluck('title')->toArray();

        $notes = trim((string) ($validated['guidance'] ?? ''));
        if ($notes === '') {
            $notes = "Rewrite with a sharper narrative, clearer scannable subheadings (<h2>, <h3>), practical bullet takeaways (<ul><li>), and localized examples relevant to Kenya.";
        }

        $generated = $gemini->generateStructuredBlogPost([
            'topic' => $post->title,
            'notes' => $notes,
            'length' => $validated['length'] ?? ($meta['length'] ?? Setting::get('blog_auto_length', 'medium')),
            'tone' => $validated['tone'] ?? ($meta['tone'] ?? Setting::get('blog_auto_tone', 'professional')),
            'target_market' => $meta['target_market'] ?? Setting::get('blog_auto_target_market', 'SMEs & Startups'),
            'location' => $meta['location'] ?? Setting::get('blog_auto_location', 'Nairobi, Kenya'),
            'expertise' => $validated['expertise'] ?? ($meta['expertise'] ?? Setting::get('blog_auto_expertise', 'intermediate')),
            'existing_titles' => $existingTitles,
        ]);

        if (empty($generated['content'])) {
            $detail = $gemini->getLastError();
            return response()->json([
                'success' => false,
                'message' => $detail
                    ? "Gemini could not regenerate content right now: {$detail}"
                    : 'Gemini could not regenerate content right now. Please try again in a moment.',
            ], 422);
        }

        $post->update([
            'title' => \Illuminate\Support\Str::limit($generated['title'] ?: $post->title, 250, ''),
            'excerpt' => $generated['excerpt'] ?: $post->excerpt,
            'content' => $generated['content'],
            'ai_generated' => true,
            'generation_meta' => array_merge($meta, [
                'tier' => $generated['tier'] ?? $gemini->getTier(),
                'image_query' => $generated['image_query'] ?? ($meta['image_query'] ?? null),
                'observances' => $generated['observances'] ?? ($meta['observances'] ?? []),
                'regenerated_at' => now()->toIso8601String(),
            ]),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Article content regenerated.',
            'post' => $post->fresh('category'),
        ]);
    }

    public function refetchBlogPostImage(Request $request, \App\Models\BlogPost $post, GeminiService $gemini)
    {
        $validated = $request->validate([
            'query' => 'nullable|string|max:200',
        ]);

        $meta = is_array($post->generation_meta) ? $post->generation_meta : [];
        $query = trim((string) ($validated['query'] ?? '')) ?: ($meta['image_query'] ?? $post->title);

        $url = $gemini->resolveBlogFeaturedImage($post->title, $query, 'auto', true);

        if (! $url) {
            return response()->json([
                'success' => false,
                'message' => 'Could not fetch a valid replacement image. Try custom keywords or upload directly.',
            ], 422);
        }

        $post->update([
            'featured_image' => $url,
            'generation_meta' => array_merge($meta, [
                'image_query' => $query,
            ]),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'New verified featured image applied.',
            'featured_image' => $url,
            'post' => $post->fresh('category'),
        ]);
    }

    public function runDailyBlogNow(Request $request)
    {
        $exitCode = Artisan::call('blog:generate-daily', ['--force' => true]);
        $output = trim(Artisan::output());

        if ($exitCode !== 0) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $output ?: 'Daily blog generation failed.'], 422)
                : back()->with('error', $output ?: 'Daily blog generation failed.');
        }

        return $request->expectsJson()
            ? response()->json([
                'success' => true,
                'message' => $output ?: 'Daily AI blog post generated.',
                'last_run' => Setting::get('blog_auto_last_run'),
            ])
            : back()->with('success', $output ?: 'Daily AI blog post generated.');
    }

    public function cancelBlogAutoPublish(Request $request, \App\Models\BlogPost $post)
    {
        $post->update([
            'auto_publish_at' => null,
            'auto_publish_cancelled' => true,
        ]);

        return $request->expectsJson()
            ? response()->json(['success' => true, 'post' => $post->fresh('category')])
            : back()->with('success', 'Auto-publish countdown stopped. Article kept as draft.');
    }

    public function publishBlogPostNow(Request $request, \App\Models\BlogPost $post)
    {
        $post->update([
            'is_published' => true,
            'published_at' => $post->published_at ?: now(),
            'auto_publish_at' => null,
            'auto_publish_cancelled' => false,
        ]);

        return $request->expectsJson()
            ? response()->json(['success' => true, 'post' => $post->fresh('category')])
            : back()->with('success', 'Article published immediately.');
    }

    public function deleteBlogPost(\App\Models\BlogPost $post)
    {
        $post->delete();
        return redirect()->back()->with('success', 'Blog post deleted.');
    }

    // Orders & Payments
    public function orders(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');

        $orders = Order::with(['payments.recordedBy', 'user'])
            ->when($status !== 'all' && $status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    if (is_numeric($search)) {
                        $sub->where('id', (int) $search)->orWhere('shipping_address', 'like', "%{$search}%");
                    } else {
                        $sub->where('shipping_address', 'like', "%{$search}%");
                    }
                    $sub->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('Admin/Orders/Index', [
            'orders' => $orders,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function showOrder(Order $order)
    {
        $order->load(['payments.recordedBy', 'user']);

        return Inertia::render('Admin/Orders/Show', [
            'order' => $order,
        ]);
    }

    public function updateOrderStatus(Request $request, Order $order)
    {
        $request->validate(['status' => 'required|string']);
        $order->update(['status' => $request->status]);

        activity('orders')
            ->causedBy($request->user())
            ->performedOn($order)
            ->withProperties(['new_status' => $request->status])
            ->log("Updated order #{$order->id} status to {$request->status}");

        return back()->with('success', 'Order status updated.');
    }

    public function recordPayment(Request $request, Order $order)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|string|in:mpesa,cash,bank_transfer,card,other',
            'reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000',
            'paid_at' => 'nullable|date',
        ]);

        $payment = $order->payments()->create([
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'],
            'reference' => $validated['reference'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => 'completed',
            'recorded_by' => $request->user()->id,
            'paid_at' => !empty($validated['paid_at']) ? Carbon::parse($validated['paid_at']) : now(),
        ]);

        // Auto update order status if fully paid and currently pending
        if ($order->fresh()->payment_status === 'paid' && $order->status === 'pending') {
            $order->update(['status' => 'paid']);
        }

        activity('payments')
            ->causedBy($request->user())
            ->performedOn($order)
            ->withProperties([
                'payment_id' => $payment->id,
                'amount' => $payment->amount,
                'method' => $payment->payment_method,
                'reference' => $payment->reference,
            ])
            ->log("Recorded {$payment->payment_method} payment of {$payment->amount} for order #{$order->id}");

        return back()->with('success', 'Payment recorded successfully.');
    }

    public function deletePayment(Request $request, Order $order, Payment $payment)
    {
        if ($payment->order_id !== $order->id) {
            abort(404);
        }

        $amount = $payment->amount;
        $payment->delete();

        activity('payments')
            ->causedBy($request->user())
            ->performedOn($order)
            ->withProperties(['payment_id' => $payment->id, 'amount' => $amount])
            ->log("Deleted payment of {$amount} for order #{$order->id}");

        return back()->with('success', 'Payment deleted successfully.');
    }

    // Quotes
    public function quotes(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', 'all');

        $quotes = Quote::with(['service', 'respondedBy', 'user'])
            ->when($status !== 'all' && $status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('details', 'like', "%{$search}%")
                        ->orWhereHas('service', fn ($s) => $s->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('Admin/Quotes/Index', [
            'quotes' => $quotes,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function updateQuoteStatus(Request $request, Quote $quote)
    {
        $request->validate(['status' => 'required|string']);
        $quote->update(['status' => $request->status]);

        activity('quotes')
            ->causedBy($request->user())
            ->performedOn($quote)
            ->withProperties(['new_status' => $request->status])
            ->log("Updated quote #{$quote->id} status to {$request->status}");

        return back()->with('success', 'Quote status updated.');
    }

    public function respondToQuote(Request $request, Quote $quote)
    {
        $validated = $request->validate([
            'response_notes' => 'nullable|string|max:5000',
            'estimated_amount' => 'nullable|numeric|min:0',
            'status' => 'required|string|in:pending,contacted,responded,closed',
        ]);

        $quote->update([
            'response_notes' => $validated['response_notes'] ?? null,
            'estimated_amount' => $validated['estimated_amount'] ?? null,
            'status' => $validated['status'],
            'responded_at' => now(),
            'responded_by' => $request->user()->id,
        ]);

        activity('quotes')
            ->causedBy($request->user())
            ->performedOn($quote)
            ->withProperties([
                'status' => $validated['status'],
                'estimated_amount' => $validated['estimated_amount'] ?? null,
            ])
            ->log("Updated quote inquiry #{$quote->id} for {$quote->name} (status: {$validated['status']})");

        return back()->with('success', 'Quote inquiry updated successfully.');
    }

    // Users & Roles (RBAC)
    public function users(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $users = User::with('roles')
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'is_admin' => (bool) $u->is_admin,
                'role' => $u->roles->pluck('name')->first(),
                'created_at' => $u->created_at?->toDateString(),
            ]);

        $roleDefinitions = Role::with('permissions:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'permissions' => $r->permissions->pluck('name')->values(),
            ]);

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->pluck('name'),
            'roleDefinitions' => $roleDefinitions,
            'filters' => ['search' => $search],
        ]);
    }

    public function updateUser(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => 'nullable|string|in:admin,manager,staff',
        ]);

        // Prevent locking yourself out of the admin console.
        if ($user->id === $request->user()->id && ($data['role'] ?? null) !== 'admin') {
            return back()->with('error', 'You cannot change your own admin role.');
        }

        $oldRole = $user->roles->pluck('name')->first();
        $newRole = $data['role'] ?? null;

        $user->syncRoles(array_filter([$newRole]));
        $user->is_admin = $newRole === 'admin';
        $user->save();

        // Role changes live on a pivot, so log them explicitly for the audit trail.
        if ($oldRole !== $newRole) {
            activity('roles')
                ->causedBy($request->user())
                ->performedOn($user)
                ->withProperties(['old_role' => $oldRole ?: 'Customer', 'new_role' => $newRole ?: 'Customer'])
                ->log("Changed {$user->name}'s role to " . ($newRole ?: 'Customer'));
        }

        return back()->with('success', "Updated {$user->name}'s access.");
    }

    // Audit trail
    public function audit(Request $request)
    {
        $search = trim((string) $request->input('search', ''));

        $activities = Activity::with('causer')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('description', 'like', "%{$search}%")
                        ->orWhere('log_name', 'like', "%{$search}%")
                        ->orWhere('subject_type', 'like', "%{$search}%")
                        ->orWhereHas('causer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Activity $a) => [
                'id' => $a->id,
                'log_name' => $a->log_name,
                'description' => $a->description,
                'event' => $a->event,
                'subject_type' => $a->subject_type ? class_basename($a->subject_type) : null,
                'subject_id' => $a->subject_id,
                'causer' => $a->causer?->name ?? 'System',
                'changes' => $a->changes(),
                'created_at' => $a->created_at?->diffForHumans(),
                'created_at_full' => $a->created_at?->toDayDateTimeString(),
            ]);

        return Inertia::render('Admin/Audit/Index', [
            'activities' => $activities,
            'filters' => ['search' => $search],
        ]);
    }

    // Settings
    public function settings(GeminiService $gemini)
    {
        $currencies = [
            ['code' => 'KES', 'name' => 'Kenyan Shilling', 'symbol' => 'KSh', 'locale' => 'en-KE'],
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'locale' => 'en-US'],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'locale' => 'de-DE'],
            ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'locale' => 'en-GB'],
            ['code' => 'TZS', 'name' => 'Tanzanian Shilling', 'symbol' => 'TSh', 'locale' => 'sw-TZ'],
            ['code' => 'UGX', 'name' => 'Ugandan Shilling', 'symbol' => 'USh', 'locale' => 'en-UG'],
            ['code' => 'ZAR', 'name' => 'South African Rand', 'symbol' => 'R', 'locale' => 'en-ZA'],
            ['code' => 'CAD', 'name' => 'Canadian Dollar', 'symbol' => 'CA$', 'locale' => 'en-CA'],
            ['code' => 'AUD', 'name' => 'Australian Dollar', 'symbol' => 'AU$', 'locale' => 'en-AU'],
        ];

        $cachedModels = Setting::get('gemini_available_models');
        if (!is_array($cachedModels) || empty($cachedModels['content_models'])) {
            $cachedModels = $gemini->getDefaultModels();
        }

        return Inertia::render('Admin/Settings/Index', [
            'settings' => [
                'currency' => Setting::get('currency', 'KES'),
                'logo_url' => Setting::get('logo_url', '/images/logo.png'),
                'watermark_enabled' => filter_var(Setting::get('watermark_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'gemini_api_key' => Setting::get('gemini_api_key', config('services.gemini.key', '')),
                'gemini_tier' => Setting::get('gemini_tier', 'free'),
                'gemini_model' => Setting::get('gemini_model', 'gemini-2.0-flash'),
                'gemini_fallback_model' => Setting::get('gemini_fallback_model', 'gemini-1.5-flash'),
                'gemini_image_model' => Setting::get('gemini_image_model', 'imagen-3.0-generate-002'),
                'unsplash_access_key' => Setting::get('unsplash_access_key', ''),
                'ai_rss_feeds' => is_array(Setting::get('ai_rss_feeds'))
                    ? implode("\n", Setting::get('ai_rss_feeds'))
                    : (string) Setting::get('ai_rss_feeds', implode("\n", RssFeedService::getDefaultFeeds())),
                'blog_auto_enabled' => filter_var(Setting::get('blog_auto_enabled', false), FILTER_VALIDATE_BOOLEAN),
                'blog_auto_time' => Setting::get('blog_auto_time', '08:00'),
                'blog_auto_publish' => filter_var(Setting::get('blog_auto_publish', false), FILTER_VALIDATE_BOOLEAN),
                'blog_auto_hitl_minutes' => (int) Setting::get('blog_auto_hitl_minutes', 60),
                'blog_auto_category_id' => Setting::get('blog_auto_category_id', ''),
                'blog_auto_length' => Setting::get('blog_auto_length', 'medium'),
                'blog_auto_tone' => Setting::get('blog_auto_tone', 'professional'),
                'blog_auto_target_market' => Setting::get('blog_auto_target_market', 'SMEs & Startups'),
                'blog_auto_location' => Setting::get('blog_auto_location', 'Nairobi, Kenya'),
                'blog_auto_expertise' => Setting::get('blog_auto_expertise', 'intermediate'),
                'blog_auto_last_run' => Setting::get('blog_auto_last_run'),
            ],
            'currencies' => $currencies,
            'blogCategories' => \App\Models\BlogCategory::orderBy('name')->get(['id', 'name']),
            'defaultRssFeeds' => RssFeedService::getDefaultFeeds(),
            'gemini_content_models' => $cachedModels['content_models'] ?? [],
            'gemini_image_models' => $cachedModels['image_models'] ?? [],
            'mobileApp' => $this->mobileAppMeta(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'currency' => 'nullable|string|max:10',
            'logo_file' => 'nullable|image|max:4096',
            'reset_logo' => 'nullable|boolean',
            'watermark_enabled' => 'nullable|boolean',
            'gemini_api_key' => 'nullable|string|max:255',
            'gemini_tier' => 'nullable|string|in:free,pro',
            'gemini_model' => 'nullable|string|max:100',
            'gemini_fallback_model' => 'nullable|string|max:100',
            'gemini_image_model' => 'nullable|string|max:100',
            'unsplash_access_key' => 'nullable|string|max:255',
            'ai_rss_feeds' => 'nullable|string|max:4000',
            'blog_auto_enabled' => 'nullable|boolean',
            'blog_auto_time' => 'nullable|date_format:H:i',
            'blog_auto_publish' => 'nullable|boolean',
            'blog_auto_hitl_minutes' => 'nullable|integer|min:0|max:1440',
            'blog_auto_category_id' => 'nullable|integer|exists:blog_categories,id',
            'blog_auto_length' => 'nullable|string|in:short,medium,long',
            'blog_auto_tone' => 'nullable|string|in:professional,conversational,technical,buyers_guide,editorial',
            'blog_auto_target_market' => 'nullable|string|max:150',
            'blog_auto_location' => 'nullable|string|max:150',
            'blog_auto_expertise' => 'nullable|string|in:beginner,intermediate,expert',
        ]);

        if (!empty($validated['currency'])) {
            Setting::set('currency', strtoupper(trim($validated['currency'])));
        }

        if ($request->boolean('reset_logo')) {
            Setting::set('logo_url', '/images/logo.png');
        } elseif ($request->hasFile('logo_file')) {
            $path = $request->file('logo_file')->store('branding', 'public');
            Setting::set('logo_url', '/storage/' . $path);
        }

        if (array_key_exists('gemini_api_key', $validated)) {
            Setting::set('gemini_api_key', trim((string) $validated['gemini_api_key']));
        }

        if (!empty($validated['gemini_tier'])) {
            Setting::set('gemini_tier', $validated['gemini_tier']);
        }

        if (!empty($validated['gemini_model'])) {
            Setting::set('gemini_model', trim($validated['gemini_model']));
        }

        if (!empty($validated['gemini_fallback_model'])) {
            Setting::set('gemini_fallback_model', trim($validated['gemini_fallback_model']));
        }

        if (!empty($validated['gemini_image_model'])) {
            Setting::set('gemini_image_model', trim($validated['gemini_image_model']));
        }

        if (array_key_exists('unsplash_access_key', $validated)) {
            Setting::set('unsplash_access_key', trim((string) $validated['unsplash_access_key']));
        }

        if (array_key_exists('ai_rss_feeds', $validated)) {
            $lines = array_values(array_filter(array_map(
                fn ($line) => trim($line),
                preg_split('/\r\n|\r|\n/', (string) ($validated['ai_rss_feeds'] ?? ''))
            )));
            Setting::set('ai_rss_feeds', $lines, 'json');
        }

        if ($request->has('blog_auto_enabled')) {
            Setting::set('blog_auto_enabled', $request->boolean('blog_auto_enabled') ? '1' : '0', 'boolean');
        }

        if (!empty($validated['blog_auto_time'])) {
            Setting::set('blog_auto_time', $validated['blog_auto_time']);
        }

        if ($request->has('blog_auto_publish')) {
            Setting::set('blog_auto_publish', $request->boolean('blog_auto_publish') ? '1' : '0', 'boolean');
        }

        if (array_key_exists('blog_auto_hitl_minutes', $validated) && $validated['blog_auto_hitl_minutes'] !== null) {
            Setting::set('blog_auto_hitl_minutes', (string) ((int) $validated['blog_auto_hitl_minutes']));
        }

        if (array_key_exists('blog_auto_category_id', $validated)) {
            Setting::set('blog_auto_category_id', $validated['blog_auto_category_id'] ?: '');
        }

        if (!empty($validated['blog_auto_length'])) {
            Setting::set('blog_auto_length', $validated['blog_auto_length']);
        }

        if (!empty($validated['blog_auto_tone'])) {
            Setting::set('blog_auto_tone', $validated['blog_auto_tone']);
        }

        if (!empty($validated['blog_auto_target_market'])) {
            Setting::set('blog_auto_target_market', trim($validated['blog_auto_target_market']));
        }

        if (!empty($validated['blog_auto_location'])) {
            Setting::set('blog_auto_location', trim($validated['blog_auto_location']));
        }

        if (!empty($validated['blog_auto_expertise'])) {
            Setting::set('blog_auto_expertise', $validated['blog_auto_expertise']);
        }

        if ($request->has('watermark_enabled')) {
            Setting::set('watermark_enabled', $request->boolean('watermark_enabled') ? '1' : '0', 'boolean');
        }

        activity('settings')
            ->causedBy($request->user())
            ->log('Updated system settings');

        return back()->with('success', 'Settings updated successfully.');
    }

    public function refreshGeminiModels(Request $request, GeminiService $gemini)
    {
        $apiKey = $request->input('api_key') ?: Setting::get('gemini_api_key');
        $models = $gemini->fetchAvailableModels($apiKey);
        Setting::set('gemini_available_models', $models, 'json');

        return response()->json([
            'success' => true,
            'content_models' => $models['content_models'] ?? [],
            'image_models' => $models['image_models'] ?? [],
            'message' => 'Available models refreshed from Google.',
        ]);
    }

    public function testGemini(Request $request, GeminiService $gemini)
    {
        $request->validate([
            'api_key' => 'nullable|string',
            'model' => 'nullable|string',
        ]);

        $result = $gemini->testConnection($request->api_key, $request->model);

        return response()->json($result);
    }
}
