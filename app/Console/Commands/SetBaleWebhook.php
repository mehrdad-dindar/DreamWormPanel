<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class SetBaleWebhook extends Command
{
    protected $signature = 'bale:set-webhook
                            {--url= : Override full base URL (defaults to APP_URL/api/v1/bale/webhook/{secret})}
                            {--info : Show current Bale webhook info without changing it}';

    protected $description = 'Register or inspect the Bale Messenger bot webhook';

    public function handle(): int
    {
        $token = (string) config('services.bale.token');
        $secret = (string) config('services.bale.webhook_secret');

        if ($token === '') {
            $this->error('BALE_BOT_TOKEN is not set in .env.');

            return self::FAILURE;
        }

        if ($this->option('info')) {
            $info = Http::timeout(15)->get("https://tapi.bale.ai/bot{$token}/getWebhookInfo");
            $this->line(json_encode($info->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return $info->successful() ? self::SUCCESS : self::FAILURE;
        }

        if ($secret === '') {
            $this->error('BALE_WEBHOOK_SECRET is not set in .env.');

            return self::FAILURE;
        }

        $webhookUrl = $this->option('url')
            ?: rtrim((string) config('app.url'), '/') . "/api/v1/bale/webhook/{$secret}";

        $response = Http::timeout(15)->post("https://tapi.bale.ai/bot{$token}/setWebhook", [
            'url' => $webhookUrl,
        ]);

        $this->line(json_encode($response->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        if ($response->successful() && data_get($response->json(), 'ok') === true) {
            $this->info("Bale webhook registered successfully: {$webhookUrl}");

            return self::SUCCESS;
        }

        $this->error('Failed to register Bale webhook.');

        return self::FAILURE;
    }
}
