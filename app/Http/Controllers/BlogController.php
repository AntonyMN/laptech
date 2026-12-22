<?php

namespace App\Http\Controllers;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Support\SeoBuilder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BlogController extends Controller
{
    public function index(Request $request)
    {
        $query = BlogPost::with('category')
            ->where('is_published', true)
            ->orderByRaw('COALESCE(published_at, created_at) DESC');

        if ($request->filled('category')) {
            $categorySlug = $request->string('category')->toString();
            $query->whereHas('category', function ($q) use ($categorySlug) {
                $q->where('slug', $categorySlug);
            });
        }

        if ($request->filled('search')) {
            $term = trim($request->string('search')->toString());
            if ($term !== '') {
                $query->where(function ($q) use ($term) {
                    $q->where('title', 'like', "%{$term}%")
                        ->orWhere('excerpt', 'like', "%{$term}%")
                        ->orWhere('content', 'like', "%{$term}%");
                });
            }
        }

        $archiveParam = trim($request->string('archive')->toString());
        if (preg_match('/^(\d{4})-(\d{2})$/', $archiveParam, $matches)) {
            $start = Carbon::create((int) $matches[1], (int) $matches[2], 1)->startOfMonth();
            $end = $start->copy()->endOfMonth();

            $query->where(function ($q) use ($start, $end) {
                $q->whereBetween('published_at', [$start, $end])
                    ->orWhere(function ($q2) use ($start, $end) {
                        $q2->whereNull('published_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            });
        } else {
            $archiveParam = '';
        }

        $seo = SeoBuilder::forBlog($request);

        return Inertia::render('Blog/Index', [
            'posts' => $query->paginate(9)->withQueryString(),
            'categories' => $this->getCategoriesWithCount(),
            'archives' => $this->getArchives(),
            'totalPublishedCount' => BlogPost::where('is_published', true)->count(),
            'currentCategory' => $request->filled('category') ? $request->string('category')->toString() : '',
            'filters' => [
                'search' => $request->filled('search') ? trim($request->string('search')->toString()) : '',
                'category' => $request->filled('category') ? $request->string('category')->toString() : '',
                'archive' => $archiveParam,
            ],
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    public function show($slug)
    {
        $post = BlogPost::with('category')
            ->where('slug', $slug)
            ->where('is_published', true)
            ->firstOrFail();

        $relatedPosts = BlogPost::with('category')
            ->where('blog_category_id', $post->blog_category_id)
            ->where('id', '!=', $post->id)
            ->where('is_published', true)
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->limit(3)
            ->get();

        $recentPosts = BlogPost::with('category')
            ->where('id', '!=', $post->id)
            ->where('is_published', true)
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->limit(4)
            ->get(['id', 'blog_category_id', 'title', 'slug', 'featured_image', 'published_at', 'created_at']);

        $seo = SeoBuilder::forBlogPost($post);

        return Inertia::render('Blog/Show', [
            'post' => $post,
            'relatedPosts' => $relatedPosts,
            'recentPosts' => $recentPosts,
            'categories' => $this->getCategoriesWithCount(),
            'archives' => $this->getArchives(),
            'seo' => $seo,
        ])->withViewData(['seo' => $seo]);
    }

    protected function getCategoriesWithCount()
    {
        return BlogCategory::withCount([
            'posts' => fn ($q) => $q->where('is_published', true),
        ])->get();
    }

    protected function getArchives(): array
    {
        return BlogPost::where('is_published', true)
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->get(['published_at', 'created_at'])
            ->map(fn (BlogPost $post) => $post->published_at ?? $post->created_at)
            ->filter()
            ->groupBy(fn (Carbon $date) => $date->format('Y-m'))
            ->map(function ($dates, string $key) {
                /** @var Carbon $first */
                $first = $dates->first();

                return [
                    'key' => $key,
                    'year' => (int) $first->format('Y'),
                    'month' => (int) $first->format('m'),
                    'label' => $first->format('F Y'),
                    'count' => $dates->count(),
                ];
            })
            ->values()
            ->all();
    }
}
