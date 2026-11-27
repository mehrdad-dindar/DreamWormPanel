<?php

namespace App\Services;

use App\Models\ChatMemory;
use App\Models\User;

class ChatMemoryService
{
    public const MAX_TURNS = 5;

    public function rememberTurn(
        int $telegramId,
        ?User $user,
        ?string $hashtag,
        string $userMessage,
        string $assistantReply,
        array $meta = []
    ): void {
        ChatMemory::create([
            'user_id' => $user?->id,
            'telegram_id' => $telegramId,
            'role' => 'user',
            'hashtag' => $hashtag,
            'content' => mb_substr($userMessage, 0, 1500),
            'meta' => $meta ?: null,
        ]);

        ChatMemory::create([
            'user_id' => $user?->id,
            'telegram_id' => $telegramId,
            'role' => 'assistant',
            'hashtag' => $hashtag,
            'content' => mb_substr($assistantReply, 0, 1500),
        ]);

        $keepIds = ChatMemory::query()
            ->where('telegram_id', $telegramId)
            ->latest('id')
            ->limit(self::MAX_TURNS * 2)
            ->pluck('id');

        if ($keepIds->isNotEmpty()) {
            ChatMemory::query()
                ->where('telegram_id', $telegramId)
                ->whereNotIn('id', $keepIds)
                ->delete();
        }
    }

    public function getRecentTurnsText(int $telegramId): string
    {
        $records = ChatMemory::query()
            ->where('telegram_id', $telegramId)
            ->latest('id')
            ->limit(self::MAX_TURNS * 2)
            ->get()
            ->reverse()
            ->values();

        if ($records->isEmpty()) {
            return 'سابقه مکالمه قبلی ثبت نشده است.';
        }

        return $records->map(function (ChatMemory $memory) {
            $speaker = $memory->role === 'user' ? 'پیام عضو تیم' : 'پاسخ دستیار';
            $tag = $memory->hashtag ? " ({$memory->hashtag})" : '';

            return "{$speaker}{$tag}: {$memory->content}";
        })->implode("\n");
    }
}
