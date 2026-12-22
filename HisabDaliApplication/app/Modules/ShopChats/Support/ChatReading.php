<?php

namespace App\Modules\ShopChats\Support;

use App\Modules\Complaints\Models\Complaint;
use App\Modules\Disputes\Models\Dispute;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopChats\Models\ShopChat;
use App\Support\Audit\Audit;

/**
 * M20.04 When HisabDali may read a talk: one side reported it, or there is
 * a complaint or a dispute about the order it is about. Nothing else opens
 * one, and every reading is written in the audit. Added by hand (batch 17).
 */
final class ChatReading
{
    /** report, complaint, dispute or null. */
    public static function why(ShopChat $chat): ?string
    {
        $order = $chat->seller_order_id;

        return match (true) {
            $chat->reports()->exists() => 'report',
            $order !== null && Dispute::query()->where('seller_order_id', $order)->exists() => 'dispute',
            $order !== null && Complaint::query()->where('seller_order_id', $order)->exists() => 'complaint',
            default => null,
        };
    }

    /** The talk for an admin's page, with the audit row, or 404. */
    public static function open(string $id): ShopChat
    {
        $chat = self::find($id);
        Audit::record('platform.shop_chat.read', $chat, summary: __('shop_chat.audit.read', ['subject' => $chat->subject, 'why' => __('shop_chat.admin.why.'.self::why($chat), [], 'bn')], 'bn'),
            meta: ['why' => self::why($chat), 'messages' => $chat->last_no], business: false);

        return $chat;
    }

    /** The same without a new audit row: a picture or a button of a page that was opened. */
    public static function find(string $id): ShopChat
    {
        $chat = ShopChat::query()->with(['business', 'buyer', 'order'])->find($id);
        abort_if($chat === null || self::why($chat) === null, 404);

        return $chat;
    }

    /** The talk about this order, for the link on a complaint's or dispute's page. */
    public static function ofOrder(SellerOrder $order): ?ShopChat
    {
        return ShopChat::query()->where('seller_order_id', $order->getKey())->first();
    }
}
