<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GeminiService
{
    protected ?string $apiKey;
    protected string $tier;
    protected string $model;
    protected string $fallbackModel;
    protected string $imageModel;
    protected ?string $lastError = null;
    protected FreeImageService $freeImages;
    protected RssFeedService $rssFeeds;
    protected CalendarObservanceService $calendar;

    public function __construct(
        ?FreeImageService $freeImages = null,
        ?RssFeedService $rssFeeds = null,
        ?CalendarObservanceService $calendar = null,
    ) {
        $this->apiKey = Setting::get('gemini_api_key') ?: config('services.gemini.key');
        $tierSetting = strtolower((string) Setting::get('gemini_tier', 'free'));
        $this->tier = $tierSetting === 'pro' ? 'pro' : 'free';
        $this->model = Setting::get('gemini_model') ?: 'gemini-2.0-flash';
        $this->fallbackModel = Setting::get('gemini_fallback_model') ?: 'gemini-1.5-flash';
        $this->imageModel = Setting::get('gemini_image_model') ?: 'imagen-3.0-generate-002';
        $this->freeImages = $freeImages ?? app(FreeImageService::class);
        $this->rssFeeds = $rssFeeds ?? app(RssFeedService::class);
        $this->calendar = $calendar ?? app(CalendarObservanceService::class);
    }

    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    public function getTier(): string
    {
        return $this->tier;
    }

    public function isProTier(): bool
    {
        return $this->tier === 'pro';
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getFallbackModel(): string
    {
        return $this->fallbackModel;
    }

    public function getImageModel(): string
    {
        return $this->imageModel;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Default curated models with descriptions and recommendations.
     */
    public function getDefaultModels(): array
    {
        return [
            'content_models' => [
                ['id' => 'gemini-2.0-flash', 'name' => 'Gemini 2.0 Flash', 'description' => 'Fastest multimodal generation with lowest latency (Recommended)', 'is_recommended' => true],
                ['id' => 'gemini-1.5-flash', 'name' => 'Gemini 1.5 Flash', 'description' => 'Fast, lightweight and highly cost-efficient', 'is_recommended' => false],
                ['id' => 'gemini-1.5-pro', 'name' => 'Gemini 1.5 Pro', 'description' => 'Complex reasoning, rich specs extraction and long context', 'is_recommended' => false],
                ['id' => 'gemini-2.5-flash', 'name' => 'Gemini 2.5 Flash', 'description' => 'Latest experimental generation preview', 'is_recommended' => false],
            ],
            'image_models' => [
                ['id' => 'imagen-3.0-generate-002', 'name' => 'Imagen 3 (Dedicated Image Gen)', 'description' => 'Highest quality photorealistic hardware and studio renders (Pro Tier)', 'is_recommended' => true],
                ['id' => 'gemini-2.0-flash', 'name' => 'Gemini 2.0 Flash (Multimodal Enhancement)', 'description' => 'Multimodal vision and clean studio product enhancements', 'is_recommended' => false],
            ],
        ];
    }

    /**
     * Query Google Gemini API to fetch all live models available for the key.
     */
    public function fetchAvailableModels(?string $apiKey = null): array
    {
        $key = $apiKey ?: $this->apiKey;
        $defaults = $this->getDefaultModels();

        if (empty($key)) {
            return $defaults;
        }

        try {
            $response = Http::timeout(10)->get("https://generativelanguage.googleapis.com/v1beta/models?key={$key}");

            if (! $response->successful()) {
                Log::warning('Failed to fetch Gemini models: ' . $response->body());
                return $defaults;
            }

            $data = $response->json();
            $rawModels = $data['models'] ?? [];

            $contentModels = [];
            $imageModels = [];

            foreach ($rawModels as $m) {
                $name = str_replace('models/', '', $m['name'] ?? '');
                $displayName = $m['displayName'] ?? $name;
                $description = $m['description'] ?? '';
                $methods = $m['supportedGenerationMethods'] ?? [];

                if (in_array('generateContent', $methods, true)) {
                    $contentModels[] = [
                        'id' => $name,
                        'name' => $displayName,
                        'description' => Str::limit($description, 100),
                        'is_recommended' => str_contains($name, '2.0-flash') || str_contains($name, '1.5-flash'),
                    ];
                }

                if (str_contains($name, 'imagen') || in_array('generateImages', $methods, true) || in_array('predict', $methods, true)) {
                    $imageModels[] = [
                        'id' => $name,
                        'name' => $displayName,
                        'description' => Str::limit($description, 100),
                        'is_recommended' => str_contains($name, 'imagen-3'),
                    ];
                }
            }

            if (empty($contentModels)) {
                $contentModels = $defaults['content_models'];
            }
            if (empty($imageModels)) {
                $imageModels = $defaults['image_models'];
            }

            return [
                'content_models' => $contentModels,
                'image_models' => $imageModels,
            ];
        } catch (\Throwable $e) {
            Log::error('Exception fetching Gemini models: ' . $e->getMessage());
            return $defaults;
        }
    }

    /**
     * Call Gemini with automatic fallback on rate limit (429), overload (503), or timeout.
     */
    protected function callWithFallback(array $payload, bool $jsonMode = false): ?array
    {
        $this->lastError = null;

        if (empty($this->apiKey)) {
            $this->lastError = 'Gemini API key is not configured.';
            Log::warning($this->lastError);
            return null;
        }

        if ($jsonMode) {
            $payload['generationConfig'] = array_merge($payload['generationConfig'] ?? [], [
                'response_mime_type' => 'application/json',
            ]);
        }

        // Preserve user-configured primary and fallback first, then fast verified fallbacks.
        $modelsToTry = array_values(array_unique(array_filter([
            $this->model,
            $this->fallbackModel,
            'gemini-3.5-flash-lite',
            'gemini-3.1-flash-lite-preview',
            'gemini-3.6-flash',
            'gemini-4-helium',
        ])));

        $errors = [];

        foreach ($modelsToTry as $index => $targetModel) {
            try {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$targetModel}:generateContent?key={$this->apiKey}";
                $response = Http::timeout(20)->post($url, $payload);

                // If a model rejects responseSchema (400), retry once without schema constraint.
                if ($response->status() === 400 && ! empty($payload['generationConfig']['responseSchema'])) {
                    $retryPayload = $payload;
                    unset($retryPayload['generationConfig']['responseSchema']);
                    $response = Http::timeout(20)->post($url, $retryPayload);
                }

                if ($response->successful()) {
                    $json = $response->json();
                    if (is_array($json) && ! empty($json['candidates'][0]['content']['parts'])) {
                        return $json;
                    }
                    $finishReason = $json['candidates'][0]['finishReason'] ?? ($json['promptFeedback']['blockReason'] ?? 'empty');
                    $errors[] = "{$targetModel}: empty response ({$finishReason})";
                    continue;
                }

                $status = $response->status();
                $apiMsg = $response->json('error.message') ?? Str::limit($response->body(), 140);
                $errors[] = "{$targetModel} (HTTP {$status}): {$apiMsg}";
                Log::warning("Gemini model [{$targetModel}] failed with code {$status}: " . $response->body());

                // Brief jittered pause before fallback on transient overload/rate-limit
                if (in_array($status, [429, 503, 504], true) && $index < count($modelsToTry) - 1) {
                    usleep(350000);
                }
            } catch (\Throwable $e) {
                $errors[] = "{$targetModel}: " . Str::limit($e->getMessage(), 120);
                Log::warning("Exception calling Gemini model [{$targetModel}]: " . $e->getMessage());
            }
        }

        $this->lastError = ! empty($errors) ? $errors[0] : 'No Gemini models responded.';
        Log::error('All Gemini fallback models failed: ' . implode(' | ', $errors));

        return null;
    }

    /**
     * Extract text output from Gemini response parts, skipping internal thinking parts when present.
     */
    protected function extractCandidateText(array $response): string
    {
        $parts = $response['candidates'][0]['content']['parts'] ?? [];
        if (! is_array($parts) || empty($parts)) {
            return '';
        }

        $nonThought = [];
        $allText = [];

        foreach ($parts as $part) {
            if (! is_array($part) || ! isset($part['text'])) {
                continue;
            }
            $piece = (string) $part['text'];
            $allText[] = $piece;
            if (empty($part['thought'])) {
                $nonThought[] = $piece;
            }
        }

        $selected = ! empty($nonThought) ? implode("\n", $nonThought) : implode("\n", $allText);
        return trim($selected);
    }

    /**
     * Pro-Tier live Google Search Grounding helper. Returns grounded research notes when available.
     */
    public function researchWithSearchGrounding(string $query): ?string
    {
        if (! $this->isProTier() || empty($this->apiKey) || trim($query) === '') {
            return null;
        }

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $query],
                    ],
                ],
            ],
            'tools' => [
                ['google_search' => new \stdClass()],
            ],
        ];

        $modelsToTry = array_values(array_unique([$this->model, $this->fallbackModel, 'gemini-2.0-flash']));

        foreach ($modelsToTry as $targetModel) {
            try {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$targetModel}:generateContent?key={$this->apiKey}";
                $response = Http::timeout(45)->post($url, $payload);

                if ($response->successful()) {
                    $json = $response->json();
                    $text = is_array($json) ? $this->extractCandidateText($json) : '';
                    if ($text !== '') {
                        return $text;
                    }
                } else {
                    Log::warning("Search grounding failed on [{$targetModel}] ({$response->status()}): " . $response->body());
                }
            } catch (\Throwable $e) {
                Log::warning("Exception in search grounding [{$targetModel}]: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Test the Gemini API key, model connection, and probe Pro capabilities (Grounding/Imagen).
     */
    public function testConnection(?string $apiKey = null, ?string $model = null): array
    {
        $key = $apiKey ?: $this->apiKey;
        $targetModel = $model ?: $this->model;

        if (empty($key)) {
            return [
                'success' => false,
                'message' => 'API Key is missing. Please enter a valid Gemini API key.',
            ];
        }

        try {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$targetModel}:generateContent?key={$key}";

            $response = Http::timeout(15)->post($url, [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => 'Respond with the single word: OK'],
                        ],
                    ],
                ],
            ]);

            if (! $response->successful()) {
                $errorData = $response->json();
                $errorMessage = $errorData['error']['message'] ?? $response->body();

                return [
                    'success' => false,
                    'message' => "Gemini API rejected request: {$errorMessage}",
                ];
            }

            $reply = trim($response->json('candidates.0.content.parts.0.text', ''));

            // Lightweight Pro capability check (Google Search grounding support)
            $proCapable = false;
            try {
                $probe = Http::timeout(12)->post($url, [
                    'contents' => [['parts' => [['text' => 'Ping']]]],
                    'tools' => [['google_search' => new \stdClass()]],
                ]);
                $proCapable = $probe->successful();
            } catch (\Throwable $e) {
                $proCapable = false;
            }

            $detectedTier = $proCapable ? 'pro' : 'free';
            $tierLabel = $proCapable
                ? 'Pro-capable (Search Grounding supported)'
                : 'Free-tier profile (RSS + Unsplash stock mode recommended)';

            return [
                'success' => true,
                'message' => "Connection successful! Model '{$targetModel}' responded: \"{$reply}\". Detected capability: {$tierLabel}.",
                'reply' => $reply,
                'detected_tier' => $detectedTier,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => "Connection error: {$e->getMessage()}",
            ];
        }
    }

    /**
     * Generate structured product candidates from user notes, per-item descriptions, and uploaded images.
     */
    public function generateProductsFromPromptAndImages(
        string $prompt,
        array $images,
        array $categoryList,
        array $itemConfigs = []
    ): array {
        $categoryJson = json_encode($categoryList);

        $itemLines = [];
        foreach ($itemConfigs as $idx => $cfg) {
            $desc = trim((string) ($cfg['description'] ?? ''));
            $action = $cfg['image_action'] ?? 'keep';
            $imgIdx = $cfg['image_index'] ?? null;
            $catId = $cfg['category_id'] ?? null;
            $itemLines[] = sprintf(
                'Item #%d (image_index: %s, preferred_category_id: %s, image_action: %s): %s',
                $idx + 1,
                $imgIdx !== null ? (string) $imgIdx : 'none',
                $catId ? (string) $catId : 'auto',
                $action,
                $desc !== '' ? $desc : 'Infer product details from the attached image.'
            );
        }

        $combinedNotes = ! empty($itemLines)
            ? implode("\n", $itemLines) . ($prompt ? "\nAdditional batch notes: {$prompt}" : '')
            : ($prompt ?: 'Identify product specifications from the attached images.');

        // Pro Tier: run live Google Search grounding to enrich real hardware specifications
        $groundedNotes = null;
        if ($this->isProTier() && mb_strlen(trim($combinedNotes)) >= 6) {
            $groundedNotes = $this->researchWithSearchGrounding(
                "Look up verified technical specifications, typical Kenya market specs, and product details for the following IT hardware items:\n{$combinedNotes}"
            );
        }

        $systemInstruction = "You are an expert enterprise hardware and computer inventory cataloguer for Laptech Solutions in Nairobi, Kenya.
Analyze the user's product descriptions (and any attached images) to generate structured catalog entries for each distinct product.
The available catalog categories are: {$categoryJson}.
Assign each product to its preferred_category_id if specified, otherwise the most relevant existing category_id from that list.

Rules:
- Prices should be valid integers in Kenyan Shillings (KES). If unknown, estimate conservatively based on Kenya market tier.
- Condition status must be one of: 'Brand new', 'Ex-UK', 'Certified Refurbished'.
- Provide clean HTML description in <p> and <ul> tags.
- Provide a clean key-value dictionary of technical specifications (e.g. Processor, RAM, Storage, Display, Graphics, Brand, Condition).
- Associate each product with its matching image_index (0, 1, etc.) or null if none.
- Also provide a concise 'image_search_query' (3-6 descriptive words, e.g. 'Dell Latitude 7420 silver laptop') for stock lookup if needed.

Return a JSON object strictly matching this schema:
{
  \"products\": [
    {
      \"name\": \"string\",
      \"category_id\": integer,
      \"category_name\": \"string\",
      \"price\": integer,
      \"status\": \"Brand new\" | \"Ex-UK\" | \"Certified Refurbished\",
      \"description\": \"<p>HTML description...</p>\",
      \"specifications\": { \"Brand\": \"...\", \"Processor\": \"...\" },
      \"image_index\": integer or null,
      \"image_search_query\": \"string\"
    }
  ]
}";

        $userText = "Product descriptions:\n{$combinedNotes}";
        if ($groundedNotes) {
            $userText .= "\n\nLive Search Grounded Reference Data:\n{$groundedNotes}";
        }

        $parts = [['text' => $userText]];

        foreach ($images as $img) {
            $path = is_array($img) ? ($img['path'] ?? '') : $img;
            if ($path && File::exists($path)) {
                $mime = mime_content_type($path) ?: 'image/jpeg';
                $parts[] = [
                    'inline_data' => [
                        'mime_type' => $mime,
                        'data' => base64_encode(File::get($path)),
                    ],
                ];
            }
        }

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ],
            ],
        ];

        $response = $this->callWithFallback($payload, true);
        if (! $response) {
            return [];
        }

        $text = $this->extractCandidateText($response);
        $decoded = $this->decodeJson($text ?: '{}');

        return $decoded['products'] ?? [];
    }

    /**
     * Resolve product image honoring Free Tier (Unsplash/user upload only) vs Pro Tier (AI Imagen/Gemini generation).
     */
    public function generateOrEnhanceProductImage(
        string $productName,
        ?string $sourceImagePath = null,
        ?string $customPrompt = null,
        string $action = 'auto'
    ): ?string {
        $dir = public_path('images/products/ai');
        if (! File::exists($dir)) {
            File::makeDirectory($dir, 0755, true, true);
        }

        $filename = 'ai_' . Str::slug($productName) . '_' . Str::random(6) . '.jpg';
        $destinationPath = $dir . '/' . $filename;
        $publicUrl = '/images/products/ai/' . $filename;

        // Keep original uploaded image untouched
        if ($action === 'keep' && $sourceImagePath && File::exists($sourceImagePath)) {
            File::copy($sourceImagePath, $destinationPath);
            return $publicUrl;
        }

        // Free Tier OR explicit stock lookup -> never call AI image generation; search Unsplash / free stock
        if (! $this->isProTier() || $action === 'lookup') {
            $query = $customPrompt ?: $productName;
            $stockPath = $this->freeImages->searchAndSaveProductImage($query, $productName);
            if ($stockPath) {
                return $stockPath;
            }

            if ($sourceImagePath && File::exists($sourceImagePath)) {
                File::copy($sourceImagePath, $destinationPath);
                return $publicUrl;
            }

            return null;
        }

        // Pro Tier: AI Image Generation / Studio Enhancement
        $prompt = $customPrompt ?: "Professional commercial studio product photograph of {$productName} on a crisp white background, realistic lighting, subtle ground reflection, sharp focus.";

        $generatedBytes = $this->callProImageGeneration($prompt, '1:1');
        if ($generatedBytes) {
            File::put($destinationPath, $generatedBytes);
            app(ImageWatermarkService::class)->applyToFile($destinationPath);
            return $publicUrl;
        }

        // Safe fallback if Pro image API call fails or is throttled
        if ($sourceImagePath && File::exists($sourceImagePath)) {
            File::copy($sourceImagePath, $destinationPath);
            return $publicUrl;
        }

        return $this->freeImages->searchAndSaveProductImage($productName, $productName);
    }

    /**
     * Resolve featured image for a blog post honoring Free Tier (Unsplash) vs Pro Tier (AI Imagen).
     */
    public function resolveBlogFeaturedImage(string $title, ?string $imageQuery = null, string $mode = 'auto', bool $refetch = false): ?string
    {
        $query = $imageQuery ?: $title;

        if (! $this->isProTier() || $mode === 'lookup' || $mode === 'unsplash') {
            return $this->freeImages->searchAndSaveBlogImage($query, $title, $refetch);
        }

        $variation = $refetch ? ' Fresh editorial angle, distinct framing and ambient lighting.' : '';
        $prompt = "Modern high-resolution editorial header photograph representing: {$query}. Sleek enterprise technology, crisp lighting, magazine quality, no overlaid text or watermarks.{$variation}";
        $bytes = $this->callProImageGeneration($prompt, '16:9');

        if ($bytes) {
            $path = 'blog/ai_' . Str::slug(Str::limit($title, 45, '')) . '_' . Str::random(6) . '.jpg';
            Storage::disk('public')->put($path, $bytes);
            app(ImageWatermarkService::class)->applyToPublicDiskPath($path);
            return '/storage/' . $path;
        }

        return $this->freeImages->searchAndSaveBlogImage($query, $title, $refetch);
    }

    /**
     * Invoke Google Imagen or Gemini Image Generation endpoint (Pro Tier only).
     */
    protected function callProImageGeneration(string $prompt, string $aspectRatio = '1:1'): ?string
    {
        if (empty($this->apiKey)) {
            return null;
        }

        try {
            if (str_contains($this->imageModel, 'imagen')) {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->imageModel}:predict?key={$this->apiKey}";
                $resp = Http::timeout(30)->post($url, [
                    'instances' => [['prompt' => $prompt]],
                    'parameters' => [
                        'sampleCount' => 1,
                        'aspectRatio' => $aspectRatio,
                        'outputOptions' => ['mimeType' => 'image/jpeg'],
                    ],
                ]);

                if ($resp->successful()) {
                    $b64 = $resp->json('predictions.0.bytesBase64Encoded');
                    if ($b64) {
                        return base64_decode($b64);
                    }
                } else {
                    Log::warning("Imagen predict failed ({$resp->status()}): " . $resp->body());
                }
            } else {
                // Gemini native image generation models (e.g. gemini-2.0-flash-exp-image-generation)
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->imageModel}:generateContent?key={$this->apiKey}";
                $resp = Http::timeout(30)->post($url, [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'responseModalities' => ['IMAGE', 'TEXT'],
                    ],
                ]);

                if ($resp->successful()) {
                    foreach ($resp->json('candidates.0.content.parts', []) as $part) {
                        $b64 = $part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null;
                        if ($b64) {
                            return base64_decode($b64);
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Pro image generation exception: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Process bulk editing instructions on a list of products.
     */
    public function processBulkEdit(array $productsData, string $instructions): array
    {
        $productsJson = json_encode($productsData);

        $systemInstruction = "You are a bulk catalog editor for an enterprise IT e-commerce system.
Apply the user's instructions to the provided list of products.
Instructions: {$instructions}

Products to modify:
{$productsJson}

Rules:
- Only modify fields targeted by the instructions (e.g. price, description, status, specifications, is_featured).
- Keep all other fields unchanged.
- For prices, return valid numeric integers in KES.
- For descriptions, preserve or enhance clean HTML structure.

Return a JSON array of diffs strictly in this schema:
{
  \"items\": [
    {
      \"id\": integer,
      \"name\": \"string\",
      \"changes\": {
        \"field_name\": {
          \"old\": mixed,
          \"new\": mixed
        }
      },
      \"summary\": \"One sentence description of changes made\"
    }
  ]
}";

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => "Apply these instructions to the products: {$instructions}"],
                    ],
                ],
            ],
            'system_instruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
        ];

        $response = $this->callWithFallback($payload, true);
        if (! $response) {
            return [];
        }

        $text = $this->extractCandidateText($response);
        $decoded = $this->decodeJson($text ?: '{}');

        return $decoded['items'] ?? [];
    }

    /**
     * Regenerate content (description and specifications) for a single product.
     * Pro Tier enriches specifications using Google Search Grounding.
     */
    public function regenerateProductContent(Product|array $product, ?string $userGuidance = null): array
    {
        $name = is_array($product) ? ($product['name'] ?? 'Hardware Unit') : $product->name;
        $status = is_array($product) ? ($product['status'] ?? 'Brand new') : $product->status;
        $existingSpecs = is_array($product) ? ($product['specifications'] ?? []) : ($product->specifications ?? []);
        $existingDesc = is_array($product) ? ($product['description'] ?? '') : ($product->description ?? '');
        $specsJson = json_encode($existingSpecs);

        $groundedNotes = null;
        if ($this->isProTier()) {
            $groundedNotes = $this->researchWithSearchGrounding(
                "Verify key official technical specifications and standout selling features for: {$name}" . ($userGuidance ? " ({$userGuidance})" : '')
            );
        }

        $systemInstruction = "You are a senior copywriter for enterprise IT hardware at Laptech Solutions in Nairobi, Kenya.
Regenerate a compelling, accurate, SEO-friendly HTML description and clean specifications list for:
Product Name: {$name}
Condition: {$status}
Current Specifications: {$specsJson}
Additional Guidance: " . ($userGuidance ?: 'Improve clarity, highlight durability, performance, and warranty.');

        $userPrompt = "Regenerate description and specifications for {$name}.";
        if ($groundedNotes) {
            $userPrompt .= "\n\nVerified Search Grounded Specs:\n{$groundedNotes}";
        }

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $userPrompt]],
                ],
            ],
            'system_instruction' => [
                'parts' => [
                    ['text' => $systemInstruction . "\n\nReturn JSON: { \"description\": \"<p>...</p>\", \"specifications\": { \"Key\": \"Value\" } }"],
                ],
            ],
        ];

        $response = $this->callWithFallback($payload, true);
        if (! $response) {
            return [
                'description' => $existingDesc,
                'specifications' => $existingSpecs,
            ];
        }

        $text = $this->extractCandidateText($response);
        $decoded = $this->decodeJson($text ?: '{}');

        return [
            'description' => $decoded['description'] ?? $existingDesc,
            'specifications' => $decoded['specifications'] ?? $existingSpecs,
        ];
    }

    /**
     * Structured blog post generator supporting Free Tier (RSS feeds) and Pro Tier (Google Search Grounding),
     * length, tone, target market, location, and expertise controls.
     */
    public function generateStructuredBlogPost(array $options): array
    {
        if (empty($this->apiKey)) {
            Log::warning('Gemini API key is not configured.');
            return [];
        }

        $topic = trim((string) ($options['topic'] ?? ''));
        $notes = trim((string) ($options['notes'] ?? ''));
        $length = $options['length'] ?? 'medium';
        $tone = $options['tone'] ?? 'professional';
        $targetMarket = $options['target_market'] ?? 'SMEs & Startups';
        $location = $options['location'] ?? 'Nairobi, Kenya';
        $expertise = $options['expertise'] ?? 'intermediate';
        $rssItem = $options['rss_item'] ?? null;
        $existingTitles = $options['existing_titles'] ?? [];
        $availableCategories = is_array($options['categories'] ?? null) ? $options['categories'] : [];

        $wordTarget = match ($length) {
            'short' => '450 to 650 words',
            'long' => '1500 to 2100 words',
            default => '900 to 1200 words',
        };

        $toneDescription = match ($tone) {
            'conversational' => 'Friendly, clear, approachable, and engaging',
            'technical' => 'Deeply technical, precise, engineering-focused',
            'buyers_guide' => 'Practical buyer-guide oriented with pros, comparisons, and recommendations',
            'editorial' => 'Analytical tech journalism & industry commentary',
            default => 'Authoritative, trustworthy, and business-professional',
        };

        $expertiseGuide = match ($expertise) {
            'beginner' => 'Avoid dense jargon; explain technical concepts simply for everyday buyers.',
            'expert' => 'Write for senior IT managers, architects, and procurement leads using precise specifications.',
            default => 'Balanced clarity for tech-savvy professionals and business owners.',
        };

        // Grounding stage: Pro -> Google Search Grounding; Free -> RSS feeds
        $contextBlock = '';
        $sourceUrl = $rssItem['link'] ?? null;

        if ($this->isProTier()) {
            $searchQuery = $topic !== ''
                ? "Latest industry news, trends, practical insights, and market context in {$location} for target audience ({$targetMarket}) about: {$topic}"
                : "Trending enterprise IT, laptops, servers, or audio hardware news relevant to {$targetMarket} in {$location} right now.";
            $grounded = $this->researchWithSearchGrounding($searchQuery);
            if ($grounded) {
                $contextBlock = "Live Google Search Grounded Insights:\n{$grounded}";
            }
        } else {
            if (! $rssItem && ($topic === '' || ! empty($options['use_rss']))) {
                $feeds = $this->rssFeeds->fetchLatestItems(null, 5, true);
                if (! empty($feeds)) {
                    $rssItem = $feeds[0];
                    $sourceUrl = $rssItem['link'] ?? null;
                }
            }
            if ($rssItem) {
                $contextBlock = "Recent Industry RSS News Context:\nTitle: {$rssItem['title']}\nSource: {$rssItem['source']}\nSummary: {$rssItem['summary']}";
                if ($topic === '') {
                    $topic = $rssItem['title'];
                }
            }
        }

        if ($topic === '') {
            $topic = 'Choosing Reliable Enterprise Hardware and Smart Audio Solutions for Growing Teams';
        }

        $avoidText = ! empty($existingTitles)
            ? 'Avoid repeating these existing article titles: ' . implode(' | ', array_slice($existingTitles, 0, 15))
            : '';

        $categoryHint = '';
        if (! empty($availableCategories)) {
            $pairs = collect($availableCategories)
                ->map(fn ($name, $slug) => "{$slug} ({$name})")
                ->implode(', ');
            $categoryHint = "\n- 'category_slug' MUST be one of these existing blog category slugs matching the article's core topic: {$pairs}.";
        }

        $calendarContext = $this->calendar->forDate($options['date'] ?? null, 3);
        $calendarPrompt = $calendarContext['prompt_context'];

        $systemInstruction = "You are the Lead Technology Editor for Laptech Solutions (https://laptech.co.ke), based in {$location}.
Write an original, SEO-optimized article ready to publish in a rich WYSIWYG editor.

Audience & Style Requirements:
- Target Market: {$targetMarket}
- Location Context: {$location} (naturally localize examples, power/network realities, delivery, or business context where helpful)
- Reader Expertise Level: {$expertise} ({$expertiseGuide})
- Tone: {$toneDescription}
- Target Word Count: {$wordTarget}
{$avoidText}

Date, Kenya & Global Observance Context:
{$calendarPrompt}

Formatting Rules:
- Return strict JSON with keys: title, slug, excerpt, content, image_query, category_slug.
- 'content' MUST be clean semantic HTML using only <h2>, <h3>, <p>, <ul>, <li>, <strong>, and <blockquote> (NO <html>, <head>, <body>, or <h1> tags, since the page template already renders <h1> from title).
- 'excerpt' should be a punchy 1-2 sentence summary under 160 characters.
- 'image_query' should be 3-6 visual English keywords suitable for finding or generating a crisp landscape header photo (e.g. 'modern enterprise data center server room').{$categoryHint}";

        $userParts = [];
        $userParts[] = "Topic / Angle: {$topic}";
        if ($notes !== '') {
            $userParts[] = "Editor Notes / Key Points:\n{$notes}";
        }
        $userParts[] = "Calendar Awareness:\n{$calendarPrompt}";
        if ($contextBlock !== '') {
            $userParts[] = $contextBlock;
        }

        $payload = [
            'system_instruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => implode("\n\n", $userParts)]],
                ],
            ],
            'generationConfig' => [
                'responseSchema' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'title' => ['type' => 'STRING'],
                        'slug' => ['type' => 'STRING'],
                        'excerpt' => ['type' => 'STRING'],
                        'content' => ['type' => 'STRING'],
                        'image_query' => ['type' => 'STRING'],
                        'category_slug' => ['type' => 'STRING'],
                    ],
                    'required' => ['title', 'slug', 'excerpt', 'content', 'image_query'],
                ],
            ],
        ];

        $response = $this->callWithFallback($payload, true);
        if (! $response) {
            return [];
        }

        $text = $this->extractCandidateText($response);
        $decoded = $this->decodeJson($text ?: '{}');

        // If the primary model still returned malformed JSON despite schema mode, try the fallback model once without schema lock.
        if (empty($decoded['content']) && ! empty($this->fallbackModel) && $this->fallbackModel !== $this->model) {
            $retryPayload = $payload;
            unset($retryPayload['generationConfig']['responseSchema']);
            $savedPrimary = $this->model;
            $this->model = $this->fallbackModel;
            $retryResp = $this->callWithFallback($retryPayload, true);
            $this->model = $savedPrimary;

            if ($retryResp) {
                $retryText = $this->extractCandidateText($retryResp);
                $retryDecoded = $this->decodeJson($retryText ?: '{}');
                if (! empty($retryDecoded['content'])) {
                    $decoded = $retryDecoded;
                    $text = $retryText;
                }
            }
        }

        if (empty($decoded['content'])) {
            $this->lastError = 'Gemini returned an incomplete or non-JSON article payload.';
            Log::error('Gemini blog generation returned empty/invalid JSON.', [
                'snippet' => Str::limit($text, 400),
            ]);
            return [];
        }

        $finalTitle = trim((string) ($decoded['title'] ?? $topic));
        $finalSlug = Str::slug($decoded['slug'] ?? $finalTitle) ?: Str::slug($topic . '-' . Str::random(4));

        return [
            'title' => $finalTitle,
            'slug' => $finalSlug,
            'excerpt' => Str::limit(trim(strip_tags((string) ($decoded['excerpt'] ?? ''))), 160, ''),
            'content' => (string) $decoded['content'],
            'image_query' => trim((string) ($decoded['image_query'] ?? $finalTitle)),
            'category_slug' => Str::slug((string) ($decoded['category_slug'] ?? '')),
            'source_url' => $sourceUrl,
            'tier' => $this->tier,
            'calendar_date' => $calendarContext['date'],
            'observances' => array_merge($calendarContext['today'], $calendarContext['upcoming']),
        ];
    }

    /**
     * Backward-compatible blog post content generator.
     */
    public function generateBlogPost(string $topic, array $options = []): ?string
    {
        $result = $this->generateStructuredBlogPost(array_merge($options, ['topic' => $topic]));
        return $result['content'] ?? null;
    }

    /**
     * Safely decode JSON responses (stripping markdown fences if returned).
     */
    protected function decodeJson(string $raw): array
    {
        $clean = trim($raw);
        if (str_starts_with($clean, '```')) {
            $clean = preg_replace('/^```(?:json)?\s*|\s*```$/s', '', $clean) ?? $clean;
            $clean = trim($clean);
        }

        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', $clean) ?? $clean;

        $decoded = json_decode($clean, true, 512, JSON_INVALID_UTF8_IGNORE);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Extract outermost JSON object in case leading/trailing prose surrounded it
        $start = strpos($clean, '{');
        $end = strrpos($clean, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $slice = substr($clean, $start, $end - $start + 1);
            $decoded = json_decode($slice, true, 512, JSON_INVALID_UTF8_IGNORE);
            if (is_array($decoded)) {
                return $decoded;
            }

            // Repair dropped closing quote on JSON keys (e.g. "image_query: "...)
            $repaired = preg_replace(
                '/([\{\,]\s*"(?:title|slug|excerpt|content|image_query|description|specifications|products|items))\s*:/',
                '$1":',
                $slice
            ) ?? $slice;
            $decoded = json_decode($repaired, true, 512, JSON_INVALID_UTF8_IGNORE);
            if (is_array($decoded)) {
                return $decoded;
            }

            // Last-resort structured field recovery for malformed HTML quotes inside article JSON
            if (preg_match('/"content"\s*:\s*"(.*?)"\s*(?:,\s*"?image_query"?\s*:|\})/s', $slice, $contentMatch)) {
                $recovered = [
                    'content' => stripcslashes($contentMatch[1]),
                ];
                foreach (['title', 'slug', 'excerpt', 'image_query'] as $key) {
                    if (preg_match('/"' . $key . '"?\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $slice, $m)) {
                        $recovered[$key] = stripcslashes($m[1]);
                    }
                }
                if (trim($recovered['content']) !== '') {
                    return $recovered;
                }
            }
        }

        return [];
    }
}
