<?php

namespace App\Modules\AdChats\Support;

use App\Modules\AdChats\Models\AdCall;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdChatReport;
use App\Modules\AdChats\Models\AdOffer;
use App\Modules\Classifieds\Support\AdNotices;
use App\Modules\ShopChats\Support\ChatNotices;

/**
 * M80.05, M80.06 Who hears of what about an ad, always through
 * AdNotices::tell(). Never what was written, a price or a number: a notice
 * may show on a locked phone. Added by hand (batch 20).
 */
final class AdChatNotices
{
    /** AdChats calls it only when nothing was new for that side, so ten messages are one notice. */
    public static function wrote(AdChat $chat, string $to): void
    {
        self::to($chat, $to, 'wrote.'.$to, 'm'.$chat->last_no);
    }

    /** @param string $step offered, yes, no, other, agreed */
    public static function offer(AdChat $chat, string $to, string $step, AdOffer $offer): void
    {
        self::to($chat, $to, 'offer.'.$step, $step.$offer->getKey());
    }

    public static function called(AdCall $call): void
    {
        AdNotices::tell((string) $call->poster_id, 'ad_chat.notice.called', ['subject' => (string) $call->ad?->title], 'call:'.$call->getKey(), route('account.ad_calls.index', absolute: false));
    }

    public static function reported(AdChatReport $report): void
    {
        $chat = $report->chat()->firstOrFail();

        foreach (ChatNotices::admins() as $adminId) {
            AdNotices::tell($adminId, 'ad_chat.notice.reported', [], 'adchat:'.$report->getKey(), route('admin.ad_chats.show', $chat, absolute: false), 'chat.for_support');
        }
    }

    /** The one who reported hears that it was looked at, the other one a warning when it came to that. */
    public static function closed(AdChatReport $report): void
    {
        $chat = $report->chat()->firstOrFail();
        self::to($chat, $report->side, 'closed', (string) $report->getKey());

        if ($report->result === 'warned') {
            self::to($chat, AdChat::other($report->side), 'warned', 'w'.$report->getKey());
        }
    }

    private static function to(AdChat $chat, string $side, string $key, string $subject): void
    {
        AdNotices::tell($chat->personOf($side), 'ad_chat.notice.'.$key, ['subject' => (string) $chat->subject], $chat->getKey().':'.$subject,
            route('account.ad_chats.show', $chat, absolute: false), $side === AdChat::POSTER ? 'ad.for_poster' : 'ad.for_buyer');
    }
}
