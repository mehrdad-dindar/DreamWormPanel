<?php

namespace App\Console\Commands;

use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\TelegramUpdate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class FarmRetryPendingAiCommand extends Command
{
    protected $signature = 'farm:retry-pending-ai {--limit=10 : Max updates to retry per run}';

    protected $description = 'Automatically retry Telegram/Bale updates whose AI call failed temporarily';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        $dueUpdates = TelegramUpdate::query()
            ->where('status', 'retry_scheduled')
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->orderBy('next_retry_at')
            ->limit($limit)
            ->get();

        if ($dueUpdates->isEmpty()) {
            return self::SUCCESS;
        }

        $processed = 0;

        foreach ($dueUpdates as $update) {
            $payload = is_string($update->payload)
                ? json_decode($update->payload, true)
                : $update->payload;

            if (! is_array($payload)) {
                $update->update([
                    'status' => TelegramUpdate::STATUS_FAILED,
                    'error_message' => 'Missing or corrupted payload for retry.',
                    'next_retry_at' => null,
                ]);
                continue;
            }

            try {
                ProcessTelegramUpdateJob::dispatchSync($update->id, $payload);
                $processed++;
            } catch (Throwable $e) {
                Log::error('FarmRetryPendingAiCommand exception', [
                    'telegram_update_id' => $update->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Retried {$processed} pending AI update(s).");

        return self::SUCCESS;
    }
}
