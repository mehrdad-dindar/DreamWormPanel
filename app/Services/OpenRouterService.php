<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;
use Throwable;

class OpenRouterService
{
    public const ERR_CONFIG = 'config';
    public const ERR_RATE_LIMITED = 'rate_limited';
    public const ERR_NETWORK = 'network';
    public const ERR_PROVIDER = 'provider';
    public const ERR_INVALID_JSON = 'invalid_json';

    private ?array $lastError = null;

    public function getLastError(): ?array
    {
        return $this->lastError;
    }

    public function buildUserFriendlyErrorMessage(string $respectfulName, string $unclearTextHint): string
    {
        $code = $this->lastError['code'] ?? self::ERR_INVALID_JSON;

        return match ($code) {
            self::ERR_RATE_LIMITED => "⏳ {$respectfulName} عزیز، سرویس هوش مصنوعی در این لحظه با ترافیک بالا و محدودیت موقت (خطای ۴۲۹) روبه‌روست. متن پیام شما ایرادی ندارد؛ لطفاً ۱ دقیقه دیگر مجدداً ارسال بفرمایید 🙏",
            self::ERR_NETWORK => "🌐 {$respectfulName} عزیز، ارتباط با سرور پردازش هوشمند موقتاً برقرار نشد. لطفاً لحظاتی دیگر مجدداً ارسال بفرمایید 🙏",
            self::ERR_CONFIG => "⚙️ {$respectfulName} عزیز، تنظیمات کلید سرویس هوشمند در سرور ناقص است. لطفاً به مهرداد عزیز اطلاع دهید.",
            self::ERR_PROVIDER => "⚠️ {$respectfulName} عزیز، در حال حاضر سرویس‌دهنده هوش مصنوعی خطای موقت برگرداند. لطفاً کمی بعد مجدداً تلاش بفرمایید 🙏",
            default => $unclearTextHint,
        };
    }

    public function extractJson(string $systemPrompt, string $userMessage, int $maxTokens = 600): ?array
    {
        $this->lastError = null;
        $raw = $this->chatCompletion($systemPrompt, $userMessage, 0.1, $maxTokens, true);

        if ($raw === null) {
            return null;
        }

        $decoded = $this->parseSanitizedJson($raw);
        if ($decoded === null) {
            $this->lastError = [
                'code' => self::ERR_INVALID_JSON,
                'status' => 200,
                'message' => 'Response could not be decoded as JSON.',
            ];
        }

        return $decoded;
    }

    public function extractJsonFromImage(
        string $systemPrompt,
        string $userCaption,
        string $base64Image,
        string $mimeType = 'image/jpeg',
        int $maxTokens = 700
    ): ?array {
        $this->lastError = null;

        $apiKey = (string) config('services.openrouter.api_key');
        $baseUrl = rtrim((string) config('services.openrouter.base_url'), '/');
        $primaryVision = (string) config('services.openrouter.vision_model', 'google/gemma-4-26b-a4b-it:free');
        $visionFallbacks = (array) config('services.openrouter.vision_fallback_models', []);
        $timeout = (int) config('services.openrouter.timeout', 30);
        $proxySecret = (string) config('services.telegram-bot-api.proxy_secret', '');

        if ($apiKey === '') {
            $this->lastError = ['code' => self::ERR_CONFIG, 'status' => 500, 'message' => 'Missing OpenRouter API key.'];

            return null;
        }

        $modelsChain = array_values(array_unique(array_filter(array_merge([$primaryVision], $visionFallbacks))));

        $headers = [
            'HTTP-Referer' => (string) config('services.openrouter.site_url'),
            'X-Title' => (string) config('services.openrouter.app_name'),
        ];
        if ($proxySecret !== '') {
            $headers['X-Proxy-Secret'] = $proxySecret;
        }

        $userContent = [
            ['type' => 'text', 'text' => $userCaption !== '' ? $userCaption : 'اطلاعات مالی این رسید/فاکتور را استخراج کن.'],
            ['type' => 'image_url', 'image_url' => ['url' => "data:{$mimeType};base64,{$base64Image}"]],
        ];

        $payload = [
            'model' => $primaryVision,
            'models' => array_slice($modelsChain, 0, 3),
            'temperature' => 0.1,
            'max_tokens' => $maxTokens,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userContent],
            ],
        ];

        try {
            $response = Http::withToken($apiKey)
                ->withHeaders($headers)
                ->timeout($timeout)
                ->post("{$baseUrl}/chat/completions", $payload);

            if (in_array($response->status(), [429, 500, 502, 503, 504], true) && count($modelsChain) > 1) {
                usleep(900000);
                $payload['model'] = $modelsChain[1];
                unset($payload['models']);

                $response = Http::withToken($apiKey)
                    ->withHeaders($headers)
                    ->timeout($timeout)
                    ->post("{$baseUrl}/chat/completions", $payload);
            }

            if (! $response->successful()) {
                $status = $response->status();
                $this->lastError = [
                    'code' => $status === 429 ? self::ERR_RATE_LIMITED : self::ERR_PROVIDER,
                    'status' => $status,
                    'message' => $response->body(),
                ];
                Log::error('OpenRouter Vision request failed', ['status' => $status, 'body' => $response->body()]);

                return null;
            }

            $raw = data_get($response->json(), 'choices.0.message.content');
            if (! is_string($raw)) {
                return null;
            }

            $decoded = $this->parseSanitizedJson($raw);
            if ($decoded === null) {
                $this->lastError = ['code' => self::ERR_INVALID_JSON, 'status' => 200, 'message' => 'Vision response invalid JSON'];
            }

            return $decoded;
        } catch (Throwable $e) {
            $this->lastError = ['code' => self::ERR_NETWORK, 'status' => 0, 'message' => $e->getMessage()];
            Log::error('OpenRouter Vision exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function generateText(string $systemPrompt, string $userPrompt, int $maxTokens = 500): ?string
    {
        $this->lastError = null;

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
        $primaryModel = (string) config('services.openrouter.model', 'google/gemma-4-26b-a4b-it:free');
        $fallbackModels = (array) config('services.openrouter.fallback_models', []);
        $timeout = (int) config('services.openrouter.timeout', 25);
        $proxySecret = (string) config('services.telegram-bot-api.proxy_secret', '');

        if ($apiKey === '') {
            $this->lastError = ['code' => self::ERR_CONFIG, 'status' => 500, 'message' => 'Missing OpenRouter API key.'];
            Log::error('OpenRouter API key is not configured.');

            return null;
        }

        $modelsChain = array_values(array_unique(array_filter(array_merge([$primaryModel], $fallbackModels))));
        $modelsParam = array_slice($modelsChain, 0, 4);

        $headers = [
            'HTTP-Referer' => (string) config('services.openrouter.site_url'),
            'X-Title' => (string) config('services.openrouter.app_name'),
        ];
        if ($proxySecret !== '') {
            $headers['X-Proxy-Secret'] = $proxySecret;
        }

        $payload = [
            'model' => $primaryModel,
            'models' => $modelsParam,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userMessage],
            ],
        ];

        if ($jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        try {
            $response = Http::withToken($apiKey)
                ->withHeaders($headers)
                ->timeout($timeout)
                ->post("{$baseUrl}/chat/completions", $payload);

            if ($jsonMode && $response->status() === 400) {
                unset($payload['response_format']);
                $response = Http::withToken($apiKey)
                    ->withHeaders($headers)
                    ->timeout($timeout)
                    ->post("{$baseUrl}/chat/completions", $payload);
            }

            if (in_array($response->status(), [429, 500, 502, 503, 504], true)) {
                usleep(900000);
                unset($payload['response_format'], $payload['models']);
                $payload['model'] = 'openrouter/free';

                $response = Http::withToken($apiKey)
                    ->withHeaders($headers)
                    ->timeout($timeout)
                    ->post("{$baseUrl}/chat/completions", $payload);
            }

            if (! $response->successful()) {
                $status = $response->status();
                $this->lastError = [
                    'code' => $status === 429 ? self::ERR_RATE_LIMITED : self::ERR_PROVIDER,
                    'status' => $status,
                    'message' => $response->body(),
                ];

                Log::error('OpenRouter request failed', ['status' => $status, 'body' => $response->body()]);

                return null;
            }

            $content = data_get($response->json(), 'choices.0.message.content');

            return is_string($content) ? trim($content) : null;
        } catch (Throwable $e) {
            $this->lastError = ['code' => self::ERR_NETWORK, 'status' => 0, 'message' => $e->getMessage()];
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
                    Log::warning('OpenRouter JSON decode failed after regex fallback', ['raw' => $raw, 'error' => $e->getMessage()]);
                }
            } else {
                Log::warning('OpenRouter response did not contain valid JSON', ['raw' => $raw]);
            }
        }

        return null;
    }
}
