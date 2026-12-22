<?php

namespace App\Modules\ShopChats\Support;

use App\Models\User;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Models\ShopChatReport;
use App\Support\Audit\Audit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** M20.04 What one side tells HisabDali about a talk, and what HisabDali does with it: the only writer of shop_chat_reports. Added by hand (batch 17). */
final class ChatReports
{
    /** What this side told last, open or looked at. */
    public static function lastOf(ShopChat $chat, string $side): ?ShopChatReport
    {
        return ShopChatReport::query()->where('shop_chat_id', $chat->getKey())->where('side', $side)->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /** @throws ChatException */
    public static function report(ShopChat $chat, string $side, User $user, string $reason, ?string $note): ShopChatReport
    {
        try {
            return DB::transaction(function () use ($chat, $side, $user, $reason, $note) {
                if (! $chat->messages()->where('side', '!=', $side)->exists()) {
                    throw new ChatException('nothing_to_report', field: 'reason');
                }

                $row = new ShopChatReport;
                $row->forceFill(['shop_chat_id' => $chat->getKey(), 'side' => $side, 'user_id' => $user->getKey(), 'reason' => $reason, 'note' => $note, 'state' => ShopChatReport::OPEN])->save();
                Audit::record('commerce.shop_chat.reported', $chat, summary: __('shop_chat.audit.reported_'.$side, ['subject' => $chat->subject], 'bn'),
                    meta: ['reason' => $reason], business: $side === ShopChat::SELLER ? (string) $chat->business_id : false);
                DB::afterCommit(fn () => ChatNotices::reported($row));

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ChatException('reported', field: 'reason');
        }
    }

    /** HisabDali looked at it. @throws ChatException */
    public static function close(ShopChatReport $report, string $result, string $answer, string $adminId): ShopChatReport
    {
        return DB::transaction(function () use ($report, $result, $answer, $adminId) {
            $row = ShopChatReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->isOpen()) {
                throw new ChatException('report_closed', field: 'result');
            }

            /** @var ShopChat $chat */
            $chat = $row->chat()->firstOrFail();
            // The one the report is about is the other side.
            $buyerDidIt = $row->side === ShopChat::SELLER;

            match ($result) {
                'apart' => ChatBlocks::stop((string) $chat->business_id, (string) $chat->user_id, $adminId),
                'stopped' => ChatBlocks::stop($buyerDidIt ? null : (string) $chat->business_id, $buyerDidIt ? (string) $chat->user_id : null, $adminId),
                default => null,
            };

            $row->forceFill(['state' => ShopChatReport::CLOSED, 'result' => $result, 'answer' => $answer, 'closed_by' => $adminId, 'closed_at' => now()])->save();
            Audit::record('platform.shop_chat.report_closed', $chat, summary: __('shop_chat.audit.report_closed', ['subject' => $chat->subject, 'result' => __('shop_chat.results.'.$result, [], 'bn')], 'bn'),
                meta: ['reason' => $answer, 'result' => $result], business: false);
            DB::afterCommit(fn () => ChatNotices::closed($row));

            return $row;
        });
    }
}
