<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Support\SeoBuilder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        // Redirect bare ?category=<id> URLs (with no other active facets) to clean category slug URLs
        if (
            $request->filled('category')
            && !$request->filled('search')
            && !$request->filled('status')
            && !$request->filled('min_price')
            && !$request->filled('max_price')
            && (!$request->filled('sort') || $request->input('sort') === 'latest')
        ) {
            $cat = Category::find($request->input('category'));
            if ($cat) {
                $query = $request->filled('page') ? ['page' => $request->input('page')] : [];
                return redirect()->route('products.category', array_merge(['slug' => $cat->slug], $query), 301);
            }
        }

        $activeCategory = $request->filled('category') ? Category::find($request->input('category')) : null;

        return $this->renderCatalog($request, $activeCategory);
    }

    public function category(string $slug, Request $request)
    {
        $activeCategory = Category::where('slug', $slug)->firstOrFail();

        return $this->renderCatalog($request, $activeCategory);
    }

    protected function renderCatalog(Request $request, ?Category $activeCategory = null)
    {
        $query = Product::query()->with('category')->storefront();

        if ($request->search) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        if ($activeCategory) {
            $query->where('category_id', $activeCategory->id);
        } elseif ($request->category) {
            $query->where('category_id', $request->category);
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->min_price) {
            $query->where('price', '>=', $request->min_price);
        }

        if ($request->max_price) {
            $query->where('price', '<=', $request->max_price);
        }

        match ($request->input('sort')) {
            'price_asc' => $query->orderBy('price', 'asc'),
            'price_desc' => $query->orderBy('price', 'desc'),
            'name_asc' => $query->orderBy('name', 'asc'),
            'name_desc' => $query->orderBy('name', 'desc'),
            default => $query->latest(),
        };

        $filters = $request->only(['search', 'category', 'status', 'min_price', 'max_price', 'sort']);
        if ($activeCategory) {
            $filters['category'] = $activeCategory->id;
        }

        $seo = SeoBuilder::forProducts($activeCategory, $request);

        return Inertia::render('Products/Index', [
            'products' => $query->paginate(12)->withQueryString(),
            'categories' => Category::has('activeProducts')->get(),
            'activeCategory' => $activeCategory,
            'filters' => $filters,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function show($slug)
    {
        $product = Product::where('slug', $slug)->storefront()->with('category')->firstOrFail();
        $seo = SeoBuilder::forProduct($product);

        return Inertia::render('Products/Show', [
            'product' => $product,
            'relatedProducts' => Product::where('category_id', $product->category_id)
                ->where('id', '!=', $product->id)
                ->storefront()
                ->latest()
                ->limit(4)
                ->get(),
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }
}
