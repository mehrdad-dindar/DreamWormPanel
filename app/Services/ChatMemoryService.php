<?php

namespace App\Services;

use App\Models\ChatMemory;
use App\Models\User;

class ChatMemoryService
{
    public const MAX_TURNS = 5;

    public function rememberTurn(
        string $platform,
        int $externalUserId,
        ?User $user,
        ?string $hashtag,
        string $userMessage,
        string $assistantReply,
        array $meta = []
    ): void {
        ChatMemory::create([
            'user_id' => $user?->id,
            'platform' => $platform,
            'telegram_id' => $externalUserId,
            'role' => 'user',
            'hashtag' => $hashtag,
            'content' => mb_substr($userMessage, 0, 1500),
            'meta' => $meta ?: null,
        ]);

        ChatMemory::create([
            'user_id' => $user?->id,
            'platform' => $platform,
            'telegram_id' => $externalUserId,
            'role' => 'assistant',
            'hashtag' => $hashtag,
            'content' => mb_substr($assistantReply, 0, 1500),
        ]);

        $scope = ChatMemory::query();
        if ($user) {
            $scope->where('user_id', $user->id);
        } else {
            $scope->where('platform', $platform)->where('telegram_id', $externalUserId);
        }

        $keepIds = (clone $scope)->latest('id')->limit(self::MAX_TURNS * 2)->pluck('id');

        if ($keepIds->isNotEmpty()) {
            (clone $scope)->whereNotIn('id', $keepIds)->delete();
        }
    }

    public function getRecentTurnsText(?User $user, ?string $platform = null, ?int $externalUserId = null): string
    {
        $query = ChatMemory::query();

        if ($user) {
            $query->where('user_id', $user->id);
        } elseif ($platform && $externalUserId) {
            $query->where('platform', $platform)->where('telegram_id', $externalUserId);
        } else {
            return 'سابقه مکالمه قبلی ثبت نشده است.';
        }

        $records = $query->latest('id')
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
