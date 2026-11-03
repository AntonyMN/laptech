<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GeminiService
{
    protected ?string $apiKey;
    protected string $model;
    protected string $fallbackModel;
    protected string $imageModel;

    public function __construct()
    {
        $this->apiKey = Setting::get('gemini_api_key') ?: config('services.gemini.key');
        $this->model = Setting::get('gemini_model') ?: 'gemini-2.0-flash';
        $this->fallbackModel = Setting::get('gemini_fallback_model') ?: 'gemini-1.5-flash';
        $this->imageModel = Setting::get('gemini_image_model') ?: 'imagen-3.0-generate-002';
    }

    public function getApiKey(): ?string
    {
        return $this->apiKey;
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
                ['id' => 'imagen-3.0-generate-002', 'name' => 'Imagen 3 (Dedicated Image Gen)', 'description' => 'Highest quality photorealistic hardware and studio renders', 'is_recommended' => true],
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

                if (in_array('generateContent', $methods)) {
                    $contentModels[] = [
                        'id' => $name,
                        'name' => $displayName,
                        'description' => Str::limit($description, 100),
                        'is_recommended' => str_contains($name, '2.0-flash') || str_contains($name, '1.5-flash'),
                    ];
                }

                if (str_contains($name, 'imagen') || in_array('generateImages', $methods) || in_array('predict', $methods)) {
                    $imageModels[] = [
                        'id' => $name,
                        'name' => $displayName,
                        'description' => Str::limit($description, 100),
                        'is_recommended' => str_contains($name, 'imagen-3'),
                    ];
                }
            }

            // Always ensure fallback defaults exist if API returns empty lists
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
     * Helper to call Gemini with automatic fallback on rate limit (429) or error.
     */
    protected function callWithFallback(array $payload, bool $jsonMode = false): ?array
    {
        if (empty($this->apiKey)) {
            Log::warning('Gemini API key is not configured.');
            return null;
        }

        if ($jsonMode) {
            $payload['generationConfig'] = array_merge($payload['generationConfig'] ?? [], [
                'response_mime_type' => 'application/json',
            ]);
        }

        $modelsToTry = array_unique([$this->model, $this->fallbackModel, 'gemini-1.5-flash']);

        foreach ($modelsToTry as $targetModel) {
            try {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$targetModel}:generateContent?key={$this->apiKey}";
                $response = Http::timeout(45)->post($url, $payload);

                if ($response->successful()) {
                    return $response->json();
                }

                Log::warning("Gemini model [{$targetModel}] failed with code {$response->status()}: " . $response->body());

                // If not rate-limited or transient, continue to next fallback
            } catch (\Throwable $e) {
                Log::warning("Exception calling Gemini model [{$targetModel}]: " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Test the Gemini API key and model connection.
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
                            ['text' => 'Respond with the single word: OK']
                        ]
                    ]
                ]
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $reply = trim($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
                return [
                    'success' => true,
                    'message' => "Connection successful! Model '{$targetModel}' responded: \"{$reply}\"",
                    'reply' => $reply,
                ];
            }

            $errorData = $response->json();
            $errorMessage = $errorData['error']['message'] ?? $response->body();

            return [
                'success' => false,
                'message' => "Gemini API rejected request: {$errorMessage}",
            ];

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => "Connection error: {$e->getMessage()}",
            ];
        }
    }

    /**
     * Generate structured product candidates from user notes + uploaded images.
     */
    public function generateProductsFromPromptAndImages(string $prompt, array $images, array $categoryList): array
    {
        $categoryJson = json_encode($categoryList);

        $systemInstruction = "You are an expert enterprise hardware and computer inventory cataloguer for Laptech Systems in Kenya.
Analyze the user's input notes (and any attached images) to identify all distinct products to create.
The available catalog categories are: {$categoryJson}.
Assign each product to the most relevant existing category_id from that list.

Prices should be integers in Kenyan Shillings (KES).
Condition status must be one of: 'Brand new', 'Ex-UK', 'Certified Refurbished'.
Provide clean HTML description in <p> and <ul> tags.
Provide a key-value dictionary of technical specifications (e.g. Processor, RAM, Storage, Display, Graphics, Ports, OS, Condition).
If images were uploaded, associate each product with the matching image_index (0, 1, etc.).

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
      \"specifications\": { \"Processor\": \"...\", \"RAM\": \"...\", \"Storage\": \"...\" },
      \"image_index\": integer or null
    }
  ]
}";

        $parts = [];
        $parts[] = ['text' => "Product details & notes:\n" . ($prompt ?: 'Identify product specifications from the attached images.')];

        // Attach image parts
        foreach ($images as $idx => $img) {
            $path = is_array($img) ? ($img['path'] ?? '') : $img;
            if ($path && File::exists($path)) {
                $mime = mime_content_type($path) ?: 'image/jpeg';
                $base64 = base64_encode(File::get($path));
                $parts[] = [
                    'inline_data' => [
                        'mime_type' => $mime,
                        'data' => $base64,
                    ]
                ];
            }
        }

        $payload = [
            'system_instruction' => [
                'parts' => [
                    ['text' => $systemInstruction]
                ]
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ]
            ]
        ];

        $response = $this->callWithFallback($payload, true);

        if (! $response) {
            return [];
        }

        $text = $response['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
        $decoded = json_decode($text, true);

        return $decoded['products'] ?? [];
    }

    /**
     * Generate or enhance a product image on a clean studio background.
     */
    public function generateOrEnhanceProductImage(string $productName, ?string $sourceImagePath = null, ?string $customPrompt = null): ?string
    {
        $dir = public_path('images/products/ai');
        if (! File::exists($dir)) {
            File::makeDirectory($dir, 0755, true, true);
        }

        $filename = 'ai_' . Str::slug($productName) . '_' . Str::random(6) . '.jpg';
        $destinationPath = $dir . '/' . $filename;
        $publicUrl = '/images/products/ai/' . $filename;

        // If source image exists, try Imagen or studio enhancement prompt
        if ($sourceImagePath && File::exists($sourceImagePath)) {
            // Copy source image as safe baseline
            File::copy($sourceImagePath, $destinationPath);

            // Attempt to call Imagen / multimodal image enhancement if configured
            try {
                if ($this->apiKey) {
                    $prompt = $customPrompt ?: "Professional studio product photography of {$productName}. Clean crisp white studio background, subtle ground reflection, sharp focus, 8k resolution, commercial catalog look.";

                    // Call Imagen predict endpoint if using an imagen model
                    if (str_contains($this->imageModel, 'imagen')) {
                        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->imageModel}:predict?key={$this->apiKey}";
                        $resp = Http::timeout(25)->post($url, [
                            'instances' => [
                                ['prompt' => $prompt]
                            ],
                            'parameters' => [
                                'sampleCount' => 1,
                                'aspectRatio' => '1:1',
                                'outputOptions' => ['mimeType' => 'image/jpeg']
                            ]
                        ]);

                        if ($resp->successful()) {
                            $bytesBase64 = $resp->json('predictions.0.bytesBase64Encoded');
                            if ($bytesBase64) {
                                File::put($destinationPath, base64_decode($bytesBase64));
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Image AI enhancement failed, retained original: ' . $e->getMessage());
            }

            return $publicUrl;
        }

        // When no source image is provided, generate a fresh studio render
        try {
            if ($this->apiKey && str_contains($this->imageModel, 'imagen')) {
                $prompt = "Commercial product photograph of {$productName} on an isolated clean white studio background, realistic lighting, high detail.";
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->imageModel}:predict?key={$this->apiKey}";
                $resp = Http::timeout(25)->post($url, [
                    'instances' => [
                        ['prompt' => $prompt]
                    ],
                    'parameters' => [
                        'sampleCount' => 1,
                        'aspectRatio' => '1:1',
                        'outputOptions' => ['mimeType' => 'image/jpeg']
                    ]
                ]);

                if ($resp->successful()) {
                    $bytesBase64 = $resp->json('predictions.0.bytesBase64Encoded');
                    if ($bytesBase64) {
                        File::put($destinationPath, base64_decode($bytesBase64));
                        return $publicUrl;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Image generation failed: ' . $e->getMessage());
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
                        ['text' => "Apply these instructions to the products: {$instructions}"]
                    ]
                ]
            ],
            'system_instruction' => [
                'parts' => [
                    ['text' => $systemInstruction]
                ]
            ]
        ];

        $response = $this->callWithFallback($payload, true);

        if (! $response) {
            return [];
        }

        $text = $response['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
        $decoded = json_decode($text, true);

        return $decoded['items'] ?? [];
    }

    /**
     * Regenerate content (description and specifications) for a single product.
     */
    public function regenerateProductContent(Product|array $product, ?string $userGuidance = null): array
    {
        $name = is_array($product) ? ($product['name'] ?? 'Hardware Unit') : $product->name;
        $status = is_array($product) ? ($product['status'] ?? 'Brand new') : $product->status;
        $existingSpecs = is_array($product) ? ($product['specifications'] ?? []) : ($product->specifications ?? []);
        $existingDesc = is_array($product) ? ($product['description'] ?? '') : ($product->description ?? '');
        $specsJson = json_encode($existingSpecs);

        $systemInstruction = "You are a senior copywriter for enterprise IT hardware at Laptech.
Regenerate a compelling, accurate, SEO-friendly HTML description and clean specifications list for:
Product Name: {$name}
Condition: {$status}
Current Specifications: {$specsJson}
Additional Guidance: " . ($userGuidance ?: 'Improve clarity, highlight enterprise durability, performance, and warranty.');

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => "Regenerate description and specifications for {$name}."]
                    ]
                ]
            ],
            'system_instruction' => [
                'parts' => [
                    ['text' => $systemInstruction . "\n\nReturn JSON: { \"description\": \"<p>...</p>\", \"specifications\": { \"Key\": \"Value\" } }"]
                ]
            ]
        ];

        $response = $this->callWithFallback($payload, true);

        if (! $response) {
            return [
                'description' => $existingDesc,
                'specifications' => $existingSpecs,
            ];
        }

        $text = $response['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
        $decoded = json_decode($text, true);

        return [
            'description' => $decoded['description'] ?? $existingDesc,
            'specifications' => $decoded['specifications'] ?? $existingSpecs,
        ];
    }

    /**
     * Preserved blog post generator method.
     */
    public function generateBlogPost(string $topic): ?string
    {
        if (empty($this->apiKey)) {
            Log::warning('Gemini API key is not configured.');
            return null;
        }

        try {
            $prompt = "Write a professional, SEO-optimized technical blog post about: {$topic}. 
                       Format the output in HTML using only <h1>, <h2>, <p>, and <ul> tags. 
                       Do not include <html> or <body> tags. 
                       Focus on high-performance enterprise infrastructure and technical excellence.";

            $response = $this->callWithFallback([
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt]
                        ]
                    ]
                ]
            ]);

            return $response['candidates'][0]['content']['parts'][0]['text'] ?? null;

        } catch (\Throwable $e) {
            Log::error('Gemini Service Exception in generateBlogPost: ' . $e->getMessage());
            return null;
        }
    }
}
