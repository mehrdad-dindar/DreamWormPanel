<?php

namespace App\Jobs;

use App\Models\BankAccount;
use App\Models\BankSmsLog;
use App\Models\Transaction;
use App\Services\BaleBotService;
use App\Services\BankSmsService;
use App\Services\MessengerService;
use App\Services\TelegramBotService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BroadcastBankSmsNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 15;

    public function __construct(
        public int $bankSmsLogId,
        public ?int $matchedTransactionId = null,
    ) {}

    public function handle(
        BankSmsService $bankSmsService,
        TelegramBotService $telegram,
        BaleBotService $bale,
    ): void {
        $log = BankSmsLog::with(['bankAccount', 'transaction.user'])->find($this->bankSmsLogId);

        if (! $log || ! $log->transaction || ! $log->bankAccount) {
            return;
        }

        $matchedTx = $this->matchedTransactionId
            ? Transaction::with('user')->find($this->matchedTransactionId)
            : null;

        $cardHtml = $bankSmsService->formatCardMessage($log->transaction, $log->bankAccount, $log, $matchedTx);
        $keyboard = $bankSmsService->buildInlineKeyboard($log->transaction, $matchedTx);

        $updates = [];

        if (filled(config('services.telegram-bot-api.token'))) {
            $tgChatId = (string) (config('services.telegram-bot-api.partners_chat_id')
                ?: config('services.telegram-bot-api.team_chat_id'));

            if ($tgChatId !== '') {
                $res = $telegram->sendMessage($tgChatId, $cardHtml, null, 'HTML', $keyboard);
                $msgId = MessengerService::extractSentMessageId($res);
                if ($msgId !== null) {
                    $updates['telegram_chat_id'] = (int) $tgChatId;
                    $updates['telegram_message_id'] = $msgId;
                }
            }
        }

        if ($bale->isEnabled()) {
            $baleChatId = (string) (config('services.bale.partners_chat_id')
                ?: config('services.bale.team_chat_id'));

            if ($baleChatId !== '') {
                $res = $bale->sendMessage($baleChatId, $cardHtml, null, $keyboard);
                $msgId = MessengerService::extractSentMessageId($res);
                if ($msgId !== null) {
                    $updates['bale_chat_id'] = (int) $baleChatId;
                    $updates['bale_message_id'] = $msgId;
                }
            }
        }

        if (! empty($updates)) {
            $log->update($updates);
        }
    }
}
