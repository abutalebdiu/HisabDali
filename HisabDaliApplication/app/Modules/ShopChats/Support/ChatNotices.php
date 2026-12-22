<?php

namespace App\Modules\ShopChats\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\Notifications\Support\Notify;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Models\ShopChatReport;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M20.04 Who hears of a message: the shop's people who may read chats
 * (chat.for_seller), the buyer (chat.for_buyer), and of a report
 * HisabDali's admins (chat.for_support). ShopChats calls wrote() only when
 * nothing was new for that side, so ten messages are one notice until they
 * look. What was written is never in it, and a notice that fails undoes
 * nothing. Added by hand (batch 17).
 */
final class ChatNotices
{
    /** @param string $to the side that has something to read */
    public static function wrote(ShopChat $chat, string $to): void
    {
        self::to($chat, $to, $to.'.wrote', 'm'.$chat->last_no);
    }

    public static function reported(ShopChatReport $report): void
    {
        $chat = $report->chat()->firstOrFail();
        self::send($chat, null, self::admins(), 'chat.for_support', 'support.reported', (string) $report->getKey(), route('admin.shop_chats.show', $chat, absolute: false));
    }

    /** The one who reported hears that it was looked at, the other one a warning when it came to that. */
    public static function closed(ShopChatReport $report): void
    {
        $chat = $report->chat()->firstOrFail();
        self::to($chat, $report->side, $report->side.'.closed', (string) $report->getKey());

        if ($report->result === 'warned') {
            $other = $report->side === ShopChat::BUYER ? ShopChat::SELLER : ShopChat::BUYER;
            self::to($chat, $other, $other.'.warned', 'w'.$report->getKey());
        }
    }

    private static function to(ShopChat $chat, string $side, string $key, string $subject): void
    {
        $side === ShopChat::SELLER
            ? self::send($chat, $chat->business()->first(), null, 'chat.for_seller', $key, $subject, route('panel.shop_chats.show', $chat, absolute: false))
            : self::send($chat, null, [(string) $chat->user_id], 'chat.for_buyer', $key, $subject, route('account.chats.show', $chat, absolute: false));
    }

    /** Who settles reported talks, also those about personal ads (AdChats, batch 20). @return list<string> */
    public static function admins(): array
    {
        $roles = PlatformRoles::rolesFor('admin.shop_chat.decide');

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
    }

    /** @param list<string>|null $userIds */
    private static function send(ShopChat $chat, ?Business $business, ?array $userIds, string $type, string $key, string $subject, string $url): void
    {
        if ($business === null && ($userIds === null || $userIds === [])) {
            return;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('shop_chat.notice.'.$key.'.'.$part, ['subject' => $chat->subject, 'shop' => (string) $chat->business?->name], $locale), '{}', '()');
            }
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($chat->getKey().':'.$subject, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('shop_chats.notice failed', ['type' => $type, 'chat' => (string) $chat->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
