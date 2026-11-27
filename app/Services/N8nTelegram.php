<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class N8nTelegram
{
    protected ?string $webhookUrl;
    protected ?string $username;
    protected ?string $password;

    public function __construct()
    {
        $this->webhookUrl = config('services.n8n.telegram_webhook_url');
        $this->username = config('services.n8n.username');
        $this->password = config('services.n8n.password');
    }

    /**
     * @throws ConnectionException
     */
    public function sendToN8nWebhook(array $data): array
    {
        if (blank($this->webhookUrl)) {
            return [
                'status' => 'error',
                'message' => 'N8N webhook URL is not configured.',
                'status_code' => 500,
            ];
        }

        $client = Http::timeout(15);

        if (filled($this->username) && filled($this->password)) {
            $client = $client->withBasicAuth($this->username, $this->password);
        }

        $response = $client->post($this->webhookUrl, $data);

        if ($response->successful()) {
            return [
                'status' => 'success',
                'data' => $response->json(),
            ];
        }

        return [
            'status' => 'error',
            'message' => $response->reason(),
            'status_code' => $response->status(),
        ];
    }
}
