<?php

namespace App\Modules\ShopChats\Support;

use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Models\ShopChatBlock;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M20.04 Who may not write to whom: the only writer of shop_chat_blocks. A
 * buyer and a shop can block each other; HisabDali can keep the two apart
 * or stop one of them everywhere. Bargaining (PriceOffers) asks here too.
 * Added by hand (batch 17).
 */
final class ChatBlocks
{
    /** Why this side cannot write now (lang shop_chat.errors.*), or null. */
    public static function why(string $businessId, string $userId, string $side): ?string
    {
        $rows = self::between($businessId, $userId);

        return match (true) {
            $rows === [] => null,
            in_array(ShopChatBlock::SUPPORT, $rows, true) => 'stopped',
            in_array($side, $rows, true) => 'you_blocked',
            default => 'blocked',
        };
    }

    /** Whose blocks stand between the two. @return list<string> buyer, seller, support */
    public static function between(string $businessId, string $userId): array
    {
        return ShopChatBlock::query()
            ->where(fn ($q) => $q->where('business_id', $businessId)->orWhereNull('business_id'))
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhereNull('user_id'))
            ->pluck('by_side')->unique()->values()->all();
    }

    public static function block(ShopChat $chat, string $side, ?string $userId): void
    {
        DB::transaction(function () use ($chat, $side, $userId) {
            if (self::put((string) $chat->business_id, (string) $chat->user_id, $side, $userId)) {
                Audit::record('commerce.shop_chat.blocked', $chat, summary: __('shop_chat.audit.blocked_'.$side, ['subject' => $chat->subject], 'bn'), business: (string) $chat->business_id);
            }
        });
    }

    public static function unblock(ShopChat $chat, string $side): void
    {
        DB::transaction(function () use ($chat, $side) {
            if (ShopChatBlock::query()->where('business_id', $chat->business_id)->where('user_id', $chat->user_id)->where('by_side', $side)->delete() > 0) {
                Audit::record('commerce.shop_chat.unblocked', $chat, summary: __('shop_chat.audit.unblocked_'.$side, ['subject' => $chat->subject], 'bn'), business: (string) $chat->business_id);
            }
        });
    }

    /** HisabDali: the two apart (both given), or one of them stopped everywhere. @internal inside ChatReports' own step */
    public static function stop(?string $businessId, ?string $userId, string $adminId): void
    {
        self::put($businessId, $userId, ShopChatBlock::SUPPORT, $adminId);
    }

    /** HisabDali lets the two of this talk write again: everything it stopped that touches them. */
    public static function letAgain(ShopChat $chat): bool
    {
        return DB::transaction(function () use ($chat) {
            $gone = ShopChatBlock::query()->where('by_side', ShopChatBlock::SUPPORT)
                ->where(fn ($q) => $q->where('business_id', $chat->business_id)->orWhereNull('business_id'))
                ->where(fn ($q) => $q->where('user_id', $chat->user_id)->orWhereNull('user_id'))->delete();

            if ($gone > 0) {
                Audit::record('platform.shop_chat.let_again', $chat, summary: __('shop_chat.audit.let_again', ['subject' => $chat->subject], 'bn'), business: false);
            }

            return $gone > 0;
        });
    }

    private static function put(?string $businessId, ?string $userId, string $side, ?string $by): bool
    {
        return DB::table('shop_chat_blocks')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'business_id' => $businessId, 'user_id' => $userId, 'by_side' => $side, 'made_by' => $by, 'created_at' => now(),
        ]) > 0;
    }
}
