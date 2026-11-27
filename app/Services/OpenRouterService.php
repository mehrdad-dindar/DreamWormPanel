<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

class OpenRouterService
{
    public function extractJson(string $systemPrompt, string $userMessage, int $maxTokens = 600): ?array
    {
        $raw = $this->chatCompletion($systemPrompt, $userMessage, 0.1, $maxTokens, true);

        if ($raw === null) {
            return null;
        }

        return $this->parseSanitizedJson($raw);
    }

    public function generateText(string $systemPrompt, string $userPrompt, int $maxTokens = 500): ?string
    {
        return $this->chatCompletion($systemPrompt, $userPrompt, 0.4, $maxTokens, false);
    }

    private function chatCompletion(
        string $systemPrompt,
        string $userMessage,
        float $temperature,
        int $maxTokens,
        bool $jsonMode
    ): ?string {
        $apiKey = (string) config('services.openrouter.api_key');
        $baseUrl = rtrim((string) config('services.openrouter.base_url'), '/');
        $model = (string) config('services.openrouter.model');
        $timeout = (int) config('services.openrouter.timeout', 25);

        if ($apiKey === '') {
            Log::error('OpenRouter API key is not configured.');

            return null;
        }

        $payload = [
            'model' => $model,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userMessage],
            ],
        ];
        Log::info('OpenRouter payload: ' . json_encode($payload));

        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        try {
            $response = Http::withToken($apiKey)
                ->withHeaders([
                    'HTTP-Referer' => (string) config('services.openrouter.site_url'),
                    'X-Title' => (string) config('services.openrouter.app_name'),
                ])
                ->timeout($timeout)
                ->retry(1, 500)
                ->post("{$baseUrl}/chat/completions", $payload);

            // Fallback if selected model rejects response_format=json_object
            if ($jsonMode && $response->status() === 400) {
                unset($payload['response_format']);
                $response = Http::withToken($apiKey)
                    ->withHeaders([
                        'HTTP-Referer' => (string) config('services.openrouter.site_url'),
                        'X-Title' => (string) config('services.openrouter.app_name'),
                    ])
                    ->timeout($timeout)
                    ->post("{$baseUrl}/chat/completions", $payload);
            }

            if (! $response->successful()) {
                Log::error('OpenRouter request failed', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return null;
            }

            $content = data_get($response->json(), 'choices.0.message.content');

            return is_string($content) ? trim($content) : null;
        } catch (Throwable $e) {
            Log::error('OpenRouter exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function parseSanitizedJson(string $raw): ?array
    {
        $cleaned = trim($raw);
        $cleaned = preg_replace('/^```(?:json)?\s*/iu', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s*```$/u', '', $cleaned) ?? $cleaned;
        $cleaned = trim($cleaned);

        try {
            $decoded = json_decode($cleaned, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : null;
        } catch (JsonException) {
            if (preg_match('/\{.*\}/s', $cleaned, $matches) === 1) {
                try {
                    $decoded = json_decode($matches[0], true, 512, JSON_THROW_ON_ERROR);

                    return is_array($decoded) ? $decoded : null;
                } catch (JsonException $e) {
                    Log::warning('OpenRouter JSON decode failed after regex fallback', [
                        'raw' => $raw,
                        'error' => $e->getMessage(),
                    ]);
                }
            } else {
                Log::warning('OpenRouter response did not contain valid JSON', ['raw' => $raw]);
            }
        }

        return null;
    }
}
