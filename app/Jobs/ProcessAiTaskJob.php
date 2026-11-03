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
        $fallbackCategoryId = $payload['category_id'] ?? null;

        $task->setProgress(25, 'Loading categories and preparing visual assets...');

        $categories = Category::all(['id', 'name'])->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
        ])->toArray();

        $task->setProgress(50, 'Analyzing product details and technical specifications with Gemini...');

        $products = $gemini->generateProductsFromPromptAndImages($prompt, $rawImages, $categories);

        if (empty($products)) {
            // If LLM returned empty, build at least one fallback item from prompt/images
            $firstImg = $rawImages[0] ?? null;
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
                ]
            ];
        }

        $task->setProgress(75, 'Processing and optimizing product imagery...');

        $destinationDir = public_path('images/products/ai');
        if (! File::exists($destinationDir)) {
            File::makeDirectory($destinationDir, 0755, true, true);
        }

        $processedProducts = [];
        foreach ($products as $i => $item) {
            $imgIdx = $item['image_index'] ?? $i;
            $uploadedImg = $rawImages[$imgIdx] ?? null;

            $imageUrl = null;
            if ($uploadedImg) {
                $sourcePath = $uploadedImg['path'] ?? null;
                $shouldModify = $uploadedImg['modify_image'] ?? false;

                if ($sourcePath && File::exists($sourcePath)) {
                    if ($shouldModify) {
                        $imageUrl = $gemini->generateOrEnhanceProductImage($item['name'], $sourcePath);
                    } else {
                        // Keep original uploaded image
                        $ext = pathinfo($sourcePath, PATHINFO_EXTENSION) ?: 'jpg';
                        $targetName = 'prod_' . Str::slug($item['name']) . '_' . Str::random(6) . '.' . $ext;
                        $targetPath = $destinationDir . '/' . $targetName;
                        File::copy($sourcePath, $targetPath);
                        $imageUrl = '/images/products/ai/' . $targetName;
                    }
                }
            }

            // Fallback default image if none uploaded
            if (! $imageUrl) {
                $imageUrl = '/images/cat_av.png';
            }

            $processedProducts[] = [
                'id' => (string) Str::uuid(),
                'name' => $item['name'] ?? 'Untitled Product',
                'slug' => Str::slug($item['name'] ?? 'untitled') . '-' . Str::random(4),
                'category_id' => $item['category_id'] ?? ($fallbackCategoryId ?: ($categories[0]['id'] ?? 1)),
                'price' => (int) ($item['price'] ?? 0),
                'status' => in_array($item['status'] ?? '', ['Brand new', 'Ex-UK', 'Certified Refurbished']) ? $item['status'] : 'Brand new',
                'description' => $item['description'] ?? '<p>High-performance hardware unit.</p>',
                'specifications' => $item['specifications'] ?? [],
                'image' => $imageUrl,
                'is_featured' => false,
                'approved' => true,
            ];
        }

        $task->markCompleted([
            'products' => $processedProducts,
            'count' => count($processedProducts),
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

        $product = Product::find($productId);
        $productName = $product ? $product->name : ($payload['product_name'] ?? 'Hardware Unit');
        $sourceImagePath = $payload['source_image_path'] ?? null;

        $task->setProgress(50, 'Generating high-resolution studio image render...');

        $imageUrl = $gemini->generateOrEnhanceProductImage($productName, $sourceImagePath, $customPrompt);

        $task->markCompleted([
            'image' => $imageUrl,
            'product_id' => $productId,
        ], 'Product image enhanced.');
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
