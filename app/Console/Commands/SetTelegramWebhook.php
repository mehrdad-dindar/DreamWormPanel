<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SetTelegramWebhook extends Command
{
    protected $signature = 'telegram:set-webhook
                            {--url= : Override full webhook URL (defaults to APP_URL/api/v1/telegram/webhook)}
                            {--drop-pending : Drop all pending updates}
                            {--info : Show current Telegram webhook info without changing it}';

    protected $description = 'Register or inspect the Telegram bot webhook with secret token verification';

    public function handle(): int
    {
        $token = (string) config('services.telegram-bot-api.token');
        $secret = (string) config('services.telegram-bot-api.secret_token');

        if ($token === '') {
            $this->error('TELEGRAM_BOT_TOKEN is not set in .env.');

            return self::FAILURE;
        }

        if ($this->option('info')) {
            $info = Http::timeout(15)->get("https://api.telegram.org/bot{$token}/getWebhookInfo");
            $this->line(json_encode($info->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $info->successful() ? self::SUCCESS : self::FAILURE;
        }

        if ($secret === '') {
            $this->error('TELEGRAM_WEBHOOK_SECRET is not set in .env.');

            return self::FAILURE;
        }

        $webhookUrl = $this->option('url')
            ?: rtrim((string) config('app.url'), '/') . '/api/v1/telegram/webhook';

        $response = Http::timeout(15)->post("https://api.telegram.org/bot{$token}/setWebhook", [
            'url' => $webhookUrl,
            'secret_token' => $secret,
            'allowed_updates' => ['message'],
            'drop_pending_updates' => (bool) $this->option('drop-pending'),
        ]);

        $this->line(json_encode($response->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        if ($response->successful() && data_get($response->json(), 'ok') === true) {
            $this->info("Webhook registered successfully: {$webhookUrl}");

            return self::SUCCESS;
        }

        $this->error('Failed to register Telegram webhook.');

        return self::FAILURE;
    }
}
