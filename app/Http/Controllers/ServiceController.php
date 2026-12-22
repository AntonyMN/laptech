<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\SeoBuilder;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ServiceController extends Controller
{
    public function index(Request $request)
    {
        $query = Service::query()->with('category');

        if ($request->search) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('category')) {
            $categoryParam = $request->string('category')->toString();
            if (is_numeric($categoryParam)) {
                $query->where('service_category_id', (int) $categoryParam);
            } else {
                $query->whereHas('category', fn ($q) => $q->where('slug', $categoryParam));
            }
        }

        $seo = SeoBuilder::forServices($request);

        return Inertia::render('Services/Index', [
            'services' => $query->orderBy('service_category_id')->orderBy('id')->get(),
            'categories' => ServiceCategory::all(),
            'filters' => $request->only(['search', 'category']),
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function show($slug)
    {
        $service = Service::where('slug', $slug)->firstOrFail();
        $seo = SeoBuilder::forService($service);

        return Inertia::render('Services/Show', [
            'service' => $service,
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }
}
