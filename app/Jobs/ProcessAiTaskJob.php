<?php

namespace App\Jobs;

use App\Models\AiTask;
use App\Models\Category;
use App\Models\Product;
use App\Services\GeminiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessAiTaskJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public function __construct(public string $taskId)
    {
    }

    public function handle(GeminiService $gemini): void
    {
        $task = AiTask::find($this->taskId);
        if (! $task) {
            Log::error("AiTask not found: {$this->taskId}");
            return;
        }

        try {
            $task->setProgress(10, 'Initializing background AI task...');

            match ($task->type) {
                'create_products' => $this->handleCreateProducts($task, $gemini),
                'bulk_edit' => $this->handleBulkEdit($task, $gemini),
                'regenerate_image' => $this->handleRegenerateImage($task, $gemini),
                'regenerate_content' => $this->handleRegenerateContent($task, $gemini),
                default => throw new \InvalidArgumentException("Unknown AI task type: {$task->type}"),
            };

        } catch (\Throwable $e) {
            Log::error("ProcessAiTaskJob failed for task {$task->id}: " . $e->getMessage(), [
                'exception' => $e,
            ]);
            $task->markFailed($e->getMessage());
        }
    }

    protected function handleCreateProducts(AiTask $task, GeminiService $gemini): void
    {
        $payload = $task->payload ?? [];
        $prompt = $payload['prompt'] ?? '';
        $rawImages = $payload['images'] ?? [];
        $itemConfigs = $payload['item_configs'] ?? [];
        $fallbackCategoryId = $payload['category_id'] ?? null;
        $isPro = $gemini->isProTier();

        $task->setProgress(25, 'Loading categories and preparing product slots...');

        $categories = Category::all(['id', 'name'])->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
        ])->toArray();

        $task->setProgress(
            50,
            $isPro
                ? 'Analyzing products with Gemini Pro & Google Search Grounding...'
                : 'Extracting structured product specs with Gemini (Free Tier)...'
        );

        $products = $gemini->generateProductsFromPromptAndImages($prompt, $rawImages, $categories, $itemConfigs);

        if (empty($products)) {
            if (! empty($itemConfigs)) {
                $products = collect($itemConfigs)->map(function ($cfg, $idx) use ($fallbackCategoryId, $categories) {
                    $desc = trim((string) ($cfg['description'] ?? ''));
                    $title = $desc !== ''
                        ? Str::title(Str::limit(strip_tags($desc), 55, ''))
                        : 'New IT Hardware Unit #' . ($idx + 1);

                    return [
                        'name' => $title,
                        'category_id' => $cfg['category_id'] ?? ($fallbackCategoryId ?: ($categories[0]['id'] ?? 1)),
                        'category_name' => $categories[0]['name'] ?? 'Laptops',
                        'price' => 0,
                        'status' => 'Ex-UK',
                        'description' => $desc !== '' ? "<p>{$desc}</p>" : '<p>High performance enterprise hardware.</p>',
                        'specifications' => ['Condition' => 'Ex-UK Grade A'],
                        'image_index' => $cfg['image_index'] ?? null,
                        'image_search_query' => $title,
                    ];
                })->toArray();
            } else {
                $firstImg = reset($rawImages) ?: null;
                $products = [
                    [
                        'name' => Str::title(Str::limit(strip_tags($prompt) ?: 'New IT Hardware Unit', 50, '')),
                        'category_id' => $fallbackCategoryId ?: ($categories[0]['id'] ?? 1),
                        'category_name' => $categories[0]['name'] ?? 'Laptops',
                        'price' => 0,
                        'status' => 'Ex-UK',
                        'description' => $prompt ? "<p>{$prompt}</p>" : '<p>High performance enterprise hardware.</p>',
                        'specifications' => [
                            'Condition' => 'Ex-UK Grade A',
                        ],
                        'image_index' => $firstImg ? 0 : null,
                        'image_search_query' => $prompt ?: 'enterprise laptop hardware',
                    ]
                ];
            }
        }

        $task->setProgress(
            75,
            $isPro
                ? 'Generating & enhancing product visuals (Pro Tier)...'
                : 'Optimizing uploads and looking up free stock imagery (Free Tier)...'
        );

        $destinationDir = public_path('images/products/ai');
        if (! File::exists($destinationDir)) {
            File::makeDirectory($destinationDir, 0755, true, true);
        }

        $processedProducts = [];
        foreach ($products as $i => $item) {
            $cfg = $itemConfigs[$i] ?? [];
            $imgIdx = $item['image_index'] ?? ($cfg['image_index'] ?? ($i < count($rawImages) ? $i : null));
            $uploadedImg = ($imgIdx !== null && isset($rawImages[$imgIdx])) ? $rawImages[$imgIdx] : null;

            $action = $cfg['image_action'] ?? ($uploadedImg['image_action'] ?? (!empty($uploadedImg['modify_image']) ? ($isPro ? 'ai_generate' : 'lookup') : 'keep'));
            if (! $isPro && $action === 'ai_generate') {
                $action = 'lookup';
            }

            $searchQuery = $item['image_search_query'] ?? $item['name'] ?? 'laptop hardware';
            $sourcePath = ($uploadedImg && !empty($uploadedImg['path']) && File::exists($uploadedImg['path']))
                ? $uploadedImg['path']
                : null;

            $imageUrl = null;
            if ($action === 'keep' && $sourcePath) {
                $ext = pathinfo($sourcePath, PATHINFO_EXTENSION) ?: 'jpg';
                $targetName = 'prod_' . Str::slug($item['name'] ?? 'product') . '_' . Str::random(6) . '.' . $ext;
                $targetPath = $destinationDir . '/' . $targetName;
                File::copy($sourcePath, $targetPath);
                $imageUrl = '/images/products/ai/' . $targetName;
            } elseif (in_array($action, ['lookup', 'ai_generate'], true) || $sourcePath) {
                $imageUrl = $gemini->generateOrEnhanceProductImage(
                    $item['name'] ?? 'Hardware Product',
                    $sourcePath,
                    $action === 'lookup' ? $searchQuery : null,
                    $action
                );
            }

            // Fallback default image if none uploaded and lookup returned empty
            if (! $imageUrl) {
                $imageUrl = '/images/cat_av.png';
            }

            $processedProducts[] = [
                'id' => (string) Str::uuid(),
                'name' => $item['name'] ?? 'Untitled Product',
                'slug' => Str::slug($item['name'] ?? 'untitled') . '-' . Str::random(4),
                'category_id' => $item['category_id'] ?? ($cfg['category_id'] ?? ($fallbackCategoryId ?: ($categories[0]['id'] ?? 1))),
                'price' => (int) ($item['price'] ?? 0),
                'status' => in_array($item['status'] ?? '', ['Brand new', 'Ex-UK', 'Certified Refurbished']) ? $item['status'] : 'Brand new',
                'description' => $item['description'] ?? '<p>High-performance hardware unit.</p>',
                'specifications' => $item['specifications'] ?? [],
                'image' => $imageUrl,
                'image_action' => $action,
                'image_search_query' => $searchQuery,
                'is_featured' => false,
                'approved' => true,
            ];
        }

        $task->markCompleted([
            'products' => $processedProducts,
            'count' => count($processedProducts),
            'tier' => $isPro ? 'pro' : 'free',
        ], 'All products successfully generated! Ready for your review.');
    }

    protected function handleBulkEdit(AiTask $task, GeminiService $gemini): void
    {
        $payload = $task->payload ?? [];
        $productIds = $payload['product_ids'] ?? [];
        $instructions = $payload['instructions'] ?? '';

        $task->setProgress(25, 'Loading selected products for bulk modification...');

        $products = Product::whereIn('id', $productIds)->get()->map(function ($p) {
            return [
                'id' => $p->id,
                'name' => $p->name,
                'price' => $p->price,
                'status' => $p->status,
                'description' => $p->description,
                'specifications' => $p->specifications,
                'is_featured' => $p->is_featured,
            ];
        })->toArray();

        $task->setProgress(60, 'Applying intelligent transformations with Gemini...');

        $diffs = $gemini->processBulkEdit($products, $instructions);

        $task->markCompleted([
            'items' => $diffs,
            'total' => count($diffs),
        ], 'Bulk transformations prepared. Review and approve updates.');
    }

    protected function handleRegenerateImage(AiTask $task, GeminiService $gemini): void
    {
        $payload = $task->payload ?? [];
        $productId = $payload['product_id'] ?? null;
        $customPrompt = $payload['prompt'] ?? null;
        $action = $payload['action'] ?? 'auto';

        $product = Product::find($productId);
        $productName = $product ? $product->name : ($payload['product_name'] ?? 'Hardware Unit');
        $sourceImagePath = $payload['source_image_path'] ?? null;
        if (! $sourceImagePath && $product && $product->image && ! str_starts_with($product->image, 'http')) {
            $candidate = public_path(ltrim($product->image, '/'));
            if (File::exists($candidate)) {
                $sourceImagePath = $candidate;
            }
        }

        $useLookup = ! $gemini->isProTier() || $action === 'lookup';
        $task->setProgress(
            50,
            $useLookup
                ? 'Sourcing royalty-free product image from Unsplash / Wikimedia...'
                : 'Generating high-resolution studio image render (Pro Tier)...'
        );

        $imageUrl = $gemini->generateOrEnhanceProductImage($productName, $sourceImagePath, $customPrompt, $action);

        $task->markCompleted([
            'image' => $imageUrl,
            'product_id' => $productId,
            'tier' => $gemini->getTier(),
        ], $useLookup ? 'Stock product image applied.' : 'Product studio image generated.');
    }

    protected function handleRegenerateContent(AiTask $task, GeminiService $gemini): void
    {
        $payload = $task->payload ?? [];
        $productId = $payload['product_id'] ?? null;
        $guidance = $payload['guidance'] ?? null;

        $product = $productId ? Product::find($productId) : null;
        $productData = $product ?: [
            'name' => $payload['product_name'] ?? 'Hardware Unit',
            'status' => $payload['status'] ?? 'Brand new',
            'specifications' => $payload['specifications'] ?? [],
            'description' => $payload['description'] ?? '',
        ];

        $task->setProgress(50, 'Regenerating description and specifications...');

        $content = $gemini->regenerateProductContent($productData, $guidance);

        $task->markCompleted([
            'product_id' => $productId,
            'description' => $content['description'] ?? ($product ? $product->description : ''),
            'specifications' => $content['specifications'] ?? ($product ? $product->specifications : []),
        ], 'Product content regenerated.');
    }
}
