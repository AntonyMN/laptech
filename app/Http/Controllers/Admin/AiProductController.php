<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessAiTaskJob;
use App\Models\AiTask;
use App\Models\Product;
use App\Services\FreeImageService;
use App\Services\GeminiService;
use App\Services\HtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class AiProductController extends Controller
{
    /**
     * Start an AI batch product generation task.
     */
    public function generateBatch(Request $request, GeminiService $gemini): JsonResponse
    {
        $request->validate([
            'prompt' => 'nullable|string',
            'category_id' => 'nullable|exists:categories,id',
            'images.*' => 'nullable|image|max:10240',
            'image_flags' => 'nullable', // Legacy JSON string or array of bools
            'items' => 'nullable', // JSON array: [{ image_index, description, image_action, category_id }]
        ]);

        $tier = $gemini->getTier();

        $task = AiTask::create([
            'user_id' => $request->user()?->id,
            'type' => 'create_products',
            'status' => 'pending',
            'progress' => 0,
            'status_message' => $tier === 'pro'
                ? 'Queued for Gemini Pro analysis & studio imagery...'
                : 'Queued for Gemini Free Tier extraction...',
        ]);

        // Parse image flags (whether to modify each uploaded image)
        $flags = $request->input('image_flags');
        if (is_string($flags)) {
            $flags = json_decode($flags, true) ?: [];
        } elseif (! is_array($flags)) {
            $flags = [];
        }

        // Parse per-product item configurations from Step 1 & Step 2
        $itemConfigs = $request->input('items');
        if (is_string($itemConfigs)) {
            $itemConfigs = json_decode($itemConfigs, true) ?: [];
        } elseif (! is_array($itemConfigs)) {
            $itemConfigs = [];
        }

        $savedImages = [];
        if ($request->hasFile('images')) {
            $tempDir = storage_path('app/temp/ai_uploads/' . $task->id);
            if (! File::exists($tempDir)) {
                File::makeDirectory($tempDir, 0755, true, true);
            }

            foreach ($request->file('images') as $idx => $file) {
                $ext = $file->getClientOriginalExtension() ?: 'jpg';
                $name = "img_{$idx}_{$task->id}.{$ext}";
                $file->move($tempDir, $name);
                $fullPath = $tempDir . '/' . $name;

                // Resolve matching config's image_action if present
                $matchedAction = null;
                foreach ($itemConfigs as $cfg) {
                    if (isset($cfg['image_index']) && (int) $cfg['image_index'] === (int) $idx) {
                        $matchedAction = $cfg['image_action'] ?? null;
                        break;
                    }
                }

                $savedImages[$idx] = [
                    'path' => $fullPath,
                    'modify_image' => !empty($flags[$idx]) || in_array($matchedAction, ['lookup', 'ai_generate'], true),
                    'image_action' => $matchedAction ?? (!empty($flags[$idx]) ? ($tier === 'pro' ? 'ai_generate' : 'lookup') : 'keep'),
                    'original_name' => $file->getClientOriginalName(),
                ];
            }
        }

        $task->update([
            'payload' => [
                'tier' => $tier,
                'prompt' => $request->input('prompt', ''),
                'category_id' => $request->input('category_id'),
                'images' => $savedImages,
                'item_configs' => $itemConfigs,
            ],
        ]);

        ProcessAiTaskJob::dispatch($task->id);

        return response()->json([
            'success' => true,
            'task_id' => $task->id,
            'tier' => $tier,
            'status' => 'pending',
        ]);
    }

    /**
     * Get the live status and result of an AI task.
     */
    public function getTaskStatus(AiTask $task): JsonResponse
    {
        return response()->json([
            'id' => $task->id,
            'type' => $task->type,
            'status' => $task->status,
            'progress' => $task->progress,
            'status_message' => $task->status_message,
            'result' => $task->result,
            'error' => $task->error,
        ]);
    }

    /**
     * Commit approved products from the AI generation review to the database.
     */
    public function commitBatch(Request $request, HtmlSanitizer $sanitizer): JsonResponse
    {
        $validated = $request->validate([
            'products' => 'required|array|min:1',
            'products.*.name' => 'required|string|max:255',
            'products.*.category_id' => 'required|exists:categories,id',
            'products.*.price' => 'required|numeric',
            'products.*.status' => 'required|string',
            'products.*.description' => 'nullable|string',
            'products.*.image' => 'nullable|string',
            'products.*.specifications' => 'nullable',
            'products.*.approved' => 'nullable|boolean',
        ]);

        $createdCount = 0;
        foreach ($validated['products'] as $item) {
            // Only create products that the admin explicitly approved
            if (isset($item['approved']) && ! $item['approved']) {
                continue;
            }

            $rawSlug = Str::slug($item['name']);
            $slug = $rawSlug;
            $counter = 1;
            while (Product::where('slug', $slug)->exists()) {
                $slug = "{$rawSlug}-{$counter}";
                $counter++;
            }

            // Normalize specifications
            $specs = [];
            if (!empty($item['specifications'])) {
                if (is_array($item['specifications'])) {
                    foreach ($item['specifications'] as $k => $v) {
                        if (is_array($v) && isset($v['key'])) {
                            $specs[$v['key']] = $v['value'] ?? '';
                        } elseif (is_string($k)) {
                            $specs[$k] = (string) $v;
                        }
                    }
                }
            }

            Product::create([
                'name' => $item['name'],
                'slug' => $slug,
                'category_id' => $item['category_id'],
                'price' => (float) $item['price'],
                'stock' => null, // Optional stock per client request
                'status' => $item['status'] ?? 'Brand new',
                'description' => $sanitizer->clean($item['description'] ?? ''),
                'specifications' => $specs,
                'image' => $item['image'] ?? '/images/cat_av.png',
                'is_featured' => false,
                'is_out_of_market' => false,
            ]);

            $createdCount++;
        }

        activity('products')
            ->causedBy($request->user())
            ->log("Created {$createdCount} products via AI Batch Generator");

        return response()->json([
            'success' => true,
            'created_count' => $createdCount,
            'message' => "Successfully created {$createdCount} product(s) in the catalog.",
        ]);
    }

    /**
     * Start an AI bulk edit task.
     */
    public function bulkEdit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_ids' => 'required|array|min:1',
            'product_ids.*' => 'exists:products,id',
            'instructions' => 'required|string',
        ]);

        $task = AiTask::create([
            'user_id' => $request->user()?->id,
            'type' => 'bulk_edit',
            'status' => 'pending',
            'progress' => 0,
            'status_message' => 'Preparing bulk edit...',
            'payload' => [
                'product_ids' => $validated['product_ids'],
                'instructions' => $validated['instructions'],
            ],
        ]);

        ProcessAiTaskJob::dispatch($task->id);

        return response()->json([
            'success' => true,
            'task_id' => $task->id,
        ]);
    }

    /**
     * Commit approved bulk modifications to the database.
     */
    public function commitBulkEdit(Request $request, HtmlSanitizer $sanitizer): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:products,id',
            'items.*.changes' => 'required|array',
            'items.*.approved' => 'nullable|boolean',
        ]);

        $updatedCount = 0;
        foreach ($validated['items'] as $item) {
            if (isset($item['approved']) && ! $item['approved']) {
                continue;
            }

            $product = Product::find($item['id']);
            if (! $product) continue;

            $changes = $item['changes'];
            $updates = [];

            if (isset($changes['price']['new'])) {
                $updates['price'] = (float) $changes['price']['new'];
            }
            if (isset($changes['status']['new'])) {
                $updates['status'] = $changes['status']['new'];
            }
            if (isset($changes['description']['new'])) {
                $updates['description'] = $sanitizer->clean($changes['description']['new']);
            }
            if (isset($changes['is_featured']['new'])) {
                $updates['is_featured'] = (bool) $changes['is_featured']['new'];
            }
            if (isset($changes['is_out_of_market']['new'])) {
                $updates['is_out_of_market'] = (bool) $changes['is_out_of_market']['new'];
                $updates['out_of_market_at'] = $updates['is_out_of_market'] ? now() : null;
            }
            if (isset($changes['specifications']['new']) && is_array($changes['specifications']['new'])) {
                $updates['specifications'] = $changes['specifications']['new'];
            }

            if (!empty($updates)) {
                $product->update($updates);
                $updatedCount++;
            }
        }

        activity('products')
            ->causedBy($request->user())
            ->log("Bulk updated {$updatedCount} products via AI Bulk Editor");

        return response()->json([
            'success' => true,
            'updated_count' => $updatedCount,
            'message' => "Successfully updated {$updatedCount} product(s).",
        ]);
    }

    /**
     * Start image regeneration or free stock replacement task for a product.
     */
    public function regenerateImage(Request $request, GeminiService $gemini): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => 'nullable|exists:products,id',
            'product_name' => 'nullable|string',
            'prompt' => 'nullable|string',
            'action' => 'nullable|string|in:keep,lookup,ai_generate,auto',
            'source_image_path' => 'nullable|string',
        ]);

        $tier = $gemini->getTier();
        $action = $validated['action'] ?? ($tier === 'pro' ? 'ai_generate' : 'lookup');
        $validated['action'] = $action;

        $task = AiTask::create([
            'user_id' => $request->user()?->id,
            'type' => 'regenerate_image',
            'status' => 'pending',
            'progress' => 0,
            'status_message' => ($tier !== 'pro' || $action === 'lookup')
                ? 'Searching free stock imagery (Unsplash / Wikimedia)...'
                : 'Preparing AI studio image generation...',
            'payload' => $validated,
        ]);

        ProcessAiTaskJob::dispatch($task->id);

        return response()->json([
            'success' => true,
            'task_id' => $task->id,
            'tier' => $tier,
        ]);
    }

    /**
     * Search royalty-free stock photos (Unsplash / Wikimedia) for product image selection.
     */
    public function searchStockImages(Request $request, FreeImageService $freeImages): JsonResponse
    {
        $validated = $request->validate([
            'query' => 'required|string|max:200',
            'limit' => 'nullable|integer|min:1|max:12',
        ]);

        $results = $freeImages->search($validated['query'], $validated['limit'] ?? 6);

        return response()->json([
            'success' => true,
            'query' => $validated['query'],
            'images' => $results,
        ]);
    }

    /**
     * Download a selected stock photo URL locally for a product so it survives preview/commit.
     */
    public function selectStockImage(Request $request, FreeImageService $freeImages): JsonResponse
    {
        $validated = $request->validate([
            'remote_url' => 'required|url|max:1000',
            'product_name' => 'nullable|string|max:200',
        ]);

        $localUrl = $freeImages->downloadToPublic(
            $validated['remote_url'],
            'images/products/ai',
            $validated['product_name'] ?? 'product'
        );

        if (! $localUrl) {
            return response()->json([
                'success' => false,
                'message' => 'Could not download selected stock image.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'image' => $localUrl,
        ]);
    }

    /**
     * Start content regeneration task for a product.
     */
    public function regenerateContent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => 'nullable|exists:products,id',
            'product_name' => 'nullable|string',
            'status' => 'nullable|string',
            'description' => 'nullable|string',
            'specifications' => 'nullable',
            'guidance' => 'nullable|string',
        ]);

        $task = AiTask::create([
            'user_id' => $request->user()?->id,
            'type' => 'regenerate_content',
            'status' => 'pending',
            'progress' => 0,
            'status_message' => 'Preparing content generation...',
            'payload' => $validated,
        ]);

        ProcessAiTaskJob::dispatch($task->id);

        return response()->json([
            'success' => true,
            'task_id' => $task->id,
        ]);
    }
}
