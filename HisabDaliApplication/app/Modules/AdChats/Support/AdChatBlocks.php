<?php

namespace App\Modules\AdChats\Support;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdChatBlock;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M80.06 Who may not reach whom about ads: the only writer of
 * ad_chat_blocks. A block of one person holds for every ad and for number,
 * offer and call as well; HisabDali can keep two people apart or stop one
 * from reaching anybody. Added by hand (batch 20).
 */
final class AdChatBlocks
{
    /** Why the first cannot reach the second now (lang ad_chat.errors.*), or null. */
    public static function why(string $me, string $other): ?string
    {
        $rows = AdChatBlock::query()->whereIn('user_id', [$me, $other])->where(fn ($q) => $q->whereNull('by_id')->orWhereIn('by_id', [$me, $other]))->get();

        return match (true) {
            $rows->isEmpty() => null,
            $rows->contains(fn (AdChatBlock $b) => $b->by_support) => 'stopped',
            $rows->contains(fn (AdChatBlock $b) => (string) $b->by_id === $me) => 'you_blocked',
            default => 'blocked',
        };
    }

    /** Has HisabDali stopped the two of this talk, or one of them? */
    public static function stopped(AdChat $chat): bool
    {
        return self::supportRows($chat)->exists();
    }

    public static function block(string $userId, string $byId): void
    {
        if ($userId === $byId) {
            return;
        }

        DB::transaction(function () use ($userId, $byId) {
            if (self::put($userId, $byId, false, null)) {
                AdCalls::endBetween($userId, $byId);
                Audit::record('market.ad_chat.blocked', summary: __('ad_chat.audit.blocked', [], 'bn'), business: false);
            }
        });
    }

    public static function unblock(string $userId, string $byId): void
    {
        DB::transaction(function () use ($userId, $byId) {
            if (AdChatBlock::query()->where('user_id', $userId)->where('by_id', $byId)->where('by_support', false)->delete() > 0) {
                Audit::record('market.ad_chat.unblocked', summary: __('ad_chat.audit.unblocked', [], 'bn'), business: false);
            }
        });
    }

    /** Whom this person has blocked. @return Collection<int, AdChatBlock> */
    public static function of(User $user): Collection
    {
        return AdChatBlock::query()->where('by_id', $user->getKey())->where('by_support', false)->with('person:id,name')->orderByDesc('created_at')->limit(100)->get();
    }

    /** HisabDali: this one reaches nobody (no $byId), or not this person. @internal inside AdChatReports' own step */
    public static function stop(string $userId, ?string $byId, string $adminId): void
    {
        self::put($userId, $byId, true, $adminId);
    }

    /** HisabDali lets the two of this talk write again: everything it stopped that touches them. */
    public static function letAgain(AdChat $chat): void
    {
        DB::transaction(function () use ($chat) {
            if (self::supportRows($chat)->delete() > 0) {
                Audit::record('platform.ad_chat.let_again', $chat, summary: __('ad_chat.audit.let_again', ['number' => $chat->auditLabel()], 'bn'), business: false);
            }
        });
    }

    private static function supportRows(AdChat $chat): mixed
    {
        $two = [(string) $chat->poster_id, (string) $chat->buyer_id];

        return AdChatBlock::query()->where('by_support', true)->whereIn('user_id', $two)->where(fn ($q) => $q->whereNull('by_id')->orWhereIn('by_id', $two));
    }

    private static function put(string $userId, ?string $byId, bool $support, ?string $adminId): bool
    {
        return DB::table('ad_chat_blocks')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'user_id' => $userId, 'by_id' => $byId, 'by_support' => $support, 'admin_id' => $adminId, 'created_at' => now(),
        ]) > 0;
    }
}
