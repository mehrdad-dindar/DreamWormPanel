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

    public function isRetryableError(): bool
    {
        $code = $this->lastError['code'] ?? null;

        return in_array($code, [
            self::ERR_RATE_LIMITED,
            self::ERR_NETWORK,
            self::ERR_PROVIDER,
        ], true);
    }

    public function buildUserFriendlyErrorMessage(
        string $respectfulName,
        string $unclearTextHint,
        bool $isSupervisor = false
    ): string {
        $code = $this->lastError['code'] ?? self::ERR_INVALID_JSON;
        $adminHint = $isSupervisor
            ? 'لطفاً لاگ سرور را بررسی بفرمایید.'
            : 'لطفاً به مهرداد عزیز اطلاع دهید تا لاگ بررسی شود.';

        return match ($code) {
            self::ERR_RATE_LIMITED => "⏳ {$respectfulName} عزیز، سرویس هوش مصنوعی در این لحظه با محدودیت موقت (خطای ۴۲۹) روبه‌روست. لطفاً لحظاتی دیگر مجدداً ارسال بفرمایید 🙏",
            self::ERR_NETWORK => "🌐 {$respectfulName} عزیز، ارتباط با سرور پردازش هوشمند برقرار نشد. لطفاً لحظاتی دیگر مجدداً ارسال بفرمایید 🙏",
            self::ERR_CONFIG => "⚙️ {$respectfulName} عزیز، تنظیمات کلید سرویس هوشمند در سرور ناقص است. {$adminHint}",
            self::ERR_PROVIDER => "⚠️ {$respectfulName} عزیز، در حال حاضر سرویس‌دهنده هوش مصنوعی خطای فنی برگرداند. {$adminHint}",
            default => $unclearTextHint,
        };
    }

    public function extractJson(string $systemPrompt, string $userMessage, int $maxTokens = 2000): ?array
    {
        $this->lastError = null;
        $raw = $this->chatCompletion($systemPrompt, $userMessage, 0.1, max($maxTokens, 2000), true);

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
            Log::error('AI JSON decode failed', ['raw' => mb_substr($raw, 0, 1000)]);
        }

        return $decoded;
    }

    public function extractJsonFromImage(
        string $systemPrompt,
        string $userCaption,
        string $base64Image,
        string $mimeType = 'image/jpeg',
        int $maxTokens = 2000
    ): ?array {
        $this->lastError = null;

        $apiKey = (string) config('services.openrouter.api_key');
        $baseUrl = rtrim((string) config('services.openrouter.base_url'), '/');
        $primaryVision = (string) config('services.openrouter.vision_model');
        $visionFallbacks = (array) config('services.openrouter.vision_fallback_models', []);
        $timeout = (int) config('services.openrouter.timeout', 30);
        $isOpenRouter = $this->isOpenRouterGateway($baseUrl);
        $proxySecret = (string) config('services.telegram-bot-api.proxy_secret', '');

        if ($apiKey === '' || $primaryVision === '') {
            $this->lastError = ['code' => self::ERR_CONFIG, 'status' => 500, 'message' => 'Missing AI API key or vision model.'];
            Log::error('AI Vision config missing', ['base_url' => $baseUrl]);

            return null;
        }

        $headers = [];
        if ($isOpenRouter) {
            $headers['HTTP-Referer'] = (string) config('services.openrouter.site_url');
            $headers['X-Title'] = (string) config('services.openrouter.app_name');
            if ($proxySecret !== '') {
                $headers['X-Proxy-Secret'] = $proxySecret;
            }
        }

        $userContent = [
            ['type' => 'text', 'text' => $userCaption !== '' ? $userCaption : 'اطلاعات مالی این رسید/فاکتور را استخراج کن.'],
            ['type' => 'image_url', 'image_url' => ['url' => "data:{$mimeType};base64,{$base64Image}"]],
        ];

        $payload = [
            'model' => $primaryVision,
            'temperature' => 0.1,
            'max_tokens' => max($maxTokens, 2000),
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userContent],
            ],
        ];

        if ($isOpenRouter && count($visionFallbacks) > 0) {
            $modelsParam = array_slice(array_values(array_unique(array_merge([$primaryVision], $visionFallbacks))), 0, 3);
            if (count($modelsParam) > 1) {
                $payload['models'] = $modelsParam;
            }
        }

        try {
            $response = Http::withToken($apiKey)
                ->withHeaders($headers)
                ->timeout($timeout)
                ->post("{$baseUrl}/chat/completions", $payload);

            if (! $response->successful()) {
                $status = $response->status();
                $this->lastError = [
                    'code' => $status === 429 ? self::ERR_RATE_LIMITED : self::ERR_PROVIDER,
                    'status' => $status,
                    'message' => $response->body(),
                ];
                Log::error('AI Vision request failed', ['base_url' => $baseUrl, 'status' => $status, 'body' => mb_substr($response->body(), 0, 1000)]);

                return null;
            }

            $raw = $this->extractMessageContent($response->json());
            if ($raw === null) {
                $this->lastError = ['code' => self::ERR_PROVIDER, 'status' => $response->status(), 'message' => 'Empty vision content'];
                Log::error('AI Vision returned empty content', ['body' => mb_substr($response->body(), 0, 1000)]);

                return null;
            }

            $decoded = $this->parseSanitizedJson($raw);
            if ($decoded === null) {
                $this->lastError = ['code' => self::ERR_INVALID_JSON, 'status' => 200, 'message' => 'Vision response invalid JSON'];
                Log::error('AI Vision JSON decode failed', ['raw' => mb_substr($raw, 0, 1000)]);
            }

            return $decoded;
        } catch (Throwable $e) {
            $this->lastError = ['code' => self::ERR_NETWORK, 'status' => 0, 'message' => $e->getMessage()];
            Log::error('AI Vision exception', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function generateText(string $systemPrompt, string $userPrompt, int $maxTokens = 2000): ?string
    {
        $this->lastError = null;

        return $this->chatCompletion($systemPrompt, $userPrompt, 0.4, max($maxTokens, 2000), false);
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
        $primaryModel = (string) config('services.openrouter.model');
        $fallbackModels = (array) config('services.openrouter.fallback_models', []);
        $timeout = (int) config('services.openrouter.timeout', 30);
        $isOpenRouter = $this->isOpenRouterGateway($baseUrl);
        $proxySecret = (string) config('services.telegram-bot-api.proxy_secret', '');

        if ($apiKey === '' || $primaryModel === '') {
            $this->lastError = ['code' => self::ERR_CONFIG, 'status' => 500, 'message' => 'Missing AI API key or model.'];
            Log::error('AI API key or model is not configured.');

            return null;
        }

        $headers = [];
        if ($isOpenRouter) {
            $headers['HTTP-Referer'] = (string) config('services.openrouter.site_url');
            $headers['X-Title'] = (string) config('services.openrouter.app_name');
            if ($proxySecret !== '') {
                $headers['X-Proxy-Secret'] = $proxySecret;
            }
        }

        $payload = [
            'model' => $primaryModel,
            'temperature' => $temperature,
            'max_tokens' => max($maxTokens, 2000),
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userMessage],
            ],
        ];

        if ($isOpenRouter && count($fallbackModels) > 0) {
            $modelsParam = array_slice(array_values(array_unique(array_filter(array_merge([$primaryModel], $fallbackModels)))), 0, 3);
            if (count($modelsParam) > 1) {
                $payload['models'] = $modelsParam;
            }
        }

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

            if ($isOpenRouter && in_array($response->status(), [400, 429, 500, 502, 503, 504], true)) {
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

                Log::error('AI request failed', [
                    'base_url' => $baseUrl,
                    'model' => $payload['model'],
                    'status' => $status,
                    'body' => mb_substr($response->body(), 0, 1000),
                ]);

                return null;
            }

            $json = $response->json();
            if (! is_array($json) || isset($json['error'])) {
                $this->lastError = [
                    'code' => self::ERR_PROVIDER,
                    'status' => $response->status(),
                    'message' => $response->body(),
                ];
                Log::error('AI returned invalid or error 200 payload', [
                    'base_url' => $baseUrl,
                    'body' => mb_substr($response->body(), 0, 1000),
                ]);

                return null;
            }

            $content = $this->extractMessageContent($json);
            if ($content === null) {
                $this->lastError = [
                    'code' => self::ERR_PROVIDER,
                    'status' => $response->status(),
                    'message' => 'Empty message content in AI response.',
                ];
                Log::error('AI returned empty message content', [
                    'base_url' => $baseUrl,
                    'model' => $payload['model'],
                    'body' => mb_substr($response->body(), 0, 1000),
                ]);

                return null;
            }

            return $content;
        } catch (Throwable $e) {
            $this->lastError = ['code' => self::ERR_NETWORK, 'status' => 0, 'message' => $e->getMessage()];
            Log::error('AI exception', ['base_url' => $baseUrl, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private function isOpenRouterGateway(string $baseUrl): bool
    {
        return str_contains($baseUrl, 'openrouter.ai') || str_contains($baseUrl, '/openrouter');
    }

    private function extractMessageContent(?array $json): ?string
    {
        if (! is_array($json)) {
            return null;
        }

        $content = data_get($json, 'choices.0.message.content');

        if (is_string($content) && trim($content) !== '') {
            return trim($content);
        }

        if (is_array($content)) {
            $joined = collect($content)
                ->map(fn ($part) => is_array($part) ? ($part['text'] ?? '') : (is_string($part) ? $part : ''))
                ->implode('');

            if (trim($joined) !== '') {
                return trim($joined);
            }
        }

        $altText = data_get($json, 'choices.0.text') ?? data_get($json, 'output_text');

        return is_string($altText) && trim($altText) !== '' ? trim($altText) : null;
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
                } catch (JsonException) {
                    return null;
                }
            }
        }

        return null;
    }
}
