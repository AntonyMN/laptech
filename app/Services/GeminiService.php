<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiService
{
    protected ?string $apiKey;
    protected string $model;

    public function __construct()
    {
        $this->apiKey = Setting::get('gemini_api_key') ?: config('services.gemini.key');
        $this->model = Setting::get('gemini_model') ?: 'gemini-1.5-flash';
    }

    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    public function getModel(): string
    {
        return $this->model;
    }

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

            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent?key={$this->apiKey}";

            $response = Http::post($url, [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt]
                        ]
                    ]
                ]
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
            }

            Log::error('Gemini API Error: ' . $response->body());
            return null;

        } catch (\Exception $e) {
            Log::error('Gemini Service Exception: ' . $e->getMessage());
            return null;
        }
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
}
