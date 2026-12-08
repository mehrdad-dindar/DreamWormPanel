<?php

namespace App\Http\Controllers;

use App\Services\BankSmsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BankSmsWebhookController extends Controller
{
    public function __invoke(Request $request, BankSmsService $service): JsonResponse
    {
        $validated = $request->validate([
            'sender' => ['required', 'string', 'max:64'],
            'body' => ['required', 'string', 'max:2000'],
            'received_at' => ['nullable', 'string', 'max:64'],
            'device_id' => ['nullable', 'string', 'max:100'],
        ]);

        $result = $service->processIncomingSms(
            sender: $validated['sender'],
            rawBody: $validated['body'],
            deviceReceivedAt: $validated['received_at'] ?? null,
            deviceId: $validated['device_id'] ?? null,
        );

        return response()->json([
            'ok' => true,
            ...$result,
        ]);
    }
}
