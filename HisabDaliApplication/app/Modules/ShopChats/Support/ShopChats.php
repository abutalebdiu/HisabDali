<?php

namespace App\Modules\ShopChats\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Models\ShopChatMessage;
use App\Modules\ShopChats\Models\ShopChatPhoto;
use App\Modules\ShopChats\Models\ShopChatReport;
use App\Support\Display;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M20.04 The chat of buyers and shops: the only writer of shop_chats and
 * its messages.
 *
 *  - a talk begins with the first message, never before; the seller begins
 *    one only about an order whose buyer has an account;
 *  - what is new for the other side is counted until they open the talk,
 *    and they hear of it once, not with every message (ChatNotices);
 *  - words and contact details go through ChatText, blocks through
 *    ChatBlocks, limits per person are asked under a lock;
 *  - run() deletes talks nobody wrote in for keep_months, never one with an
 *    open report or an open complaint or dispute about its order.
 *
 * Who may see a talk is decided by the controllers (their own user, their
 * own business) and for HisabDali by ChatReading. Added by hand (batch 17).
 */
final class ShopChats
{
    /** Why this person cannot begin a talk about it (lang shop_chat.errors.*), or null. */
    public static function whyNot(ChatSubject $subject, User $user): ?string
    {
        return match (true) {
            ! ChatSettings::enabled() => 'off',
            $subject->business->status === 'closed' => 'shop_closed',
            self::isOwn($subject->business, $user) => 'own',
            default => ChatBlocks::why((string) $subject->business->getKey(), (string) $user->getKey(), ShopChat::BUYER),
        };
    }

    public static function isOwn(Business $business, User $user): bool
    {
        return (string) $business->owner_id === (string) $user->getKey()
            || Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('user_id', $user->getKey())->where('status', Membership::ACTIVE)->exists();
    }

    /** The buyer's first message about it; when they wrote about it before, one more in that talk. @param list<UploadedFile> $photos @throws ChatException */
    public static function start(ChatSubject $subject, User $user, string $body, array $photos): ShopChat
    {
        if (($why = self::whyNot($subject, $user)) !== null) {
            throw new ChatException($why);
        }

        return self::begin($subject, (string) $user->getKey(), ShopChat::BUYER, (string) $user->getKey(), $body, $photos);
    }

    /** The seller writes to the buyer of an order. @param list<UploadedFile> $photos @throws ChatException */
    public static function startForOrder(SellerOrder $order, User $staff, string $body, array $photos): ShopChat
    {
        if (! self::sellerMay($order)) {
            throw new ChatException(ChatSettings::enabled() ? 'no_account' : 'off');
        }

        return self::begin(ChatSubject::order($order), (string) $order->buyer_user_id, ShopChat::SELLER, (string) $staff->getKey(), $body, $photos);
    }

    /** Can the seller write to this order's buyer at all? A visitor without an account cannot read it; one not paid online yet is not the seller's. */
    public static function sellerMay(SellerOrder $order): bool
    {
        return ChatSettings::enabled() && $order->buyer_user_id !== null && ($order->payment_method === 'cod' || $order->paid_at !== null)
            && User::query()->whereKey($order->buyer_user_id)->whereNotNull('mobile')->exists();
    }

    /** @param list<UploadedFile> $photos @throws ChatException */
    public static function write(ShopChat $chat, string $side, string $userId, string $body, array $photos): ShopChatMessage
    {
        if (! ChatSettings::enabled()) {
            throw new ChatException('off');
        }

        return self::withPhotos($photos, fn (array $paths) => DB::transaction(function () use ($chat, $side, $userId, $body, $paths) {
            self::notTooFast($userId);

            return self::say(self::lock($chat), $side, $userId, $body, $paths);
        }));
    }

    /** This side has the talk open: nothing is new any more. */
    public static function read(ShopChat $chat, string $side): void
    {
        if ($chat->unreadOf($side) > 0) {
            ShopChat::query()->whereKey($chat->getKey())->where('last_no', $chat->last_no)->update([$side.'_unread' => 0]);
        }
    }

    /** Talks with something new for this buyer. */
    public static function unreadOfBuyer(User $user): int
    {
        return ShopChat::query()->ofBuyer($user)->where('buyer_unread', '>', 0)->count();
    }

    public static function unreadOfSeller(Business $business): int
    {
        return ShopChat::query()->ofSeller($business)->where('seller_unread', '>', 0)->count();
    }

    /** One page of a talk, oldest first, and whether older ones are there. @return array{0: Collection<int, ShopChatMessage>, 1: bool} */
    public static function page(ShopChat $chat, ?int $before = null): array
    {
        $many = (int) ChatSettings::get('messages');
        $rows = $chat->messages()->reorder()->orderByDesc('message_no')->when($before !== null, fn ($q) => $q->where('message_no', '<', $before))
            ->with(['photos', 'writer'])->limit($many + 1)->get();

        return [$rows->take($many)->reverse()->values(), $rows->count() > $many];
    }

    /** What came after this number. @return Collection<int, ShopChatMessage> */
    public static function after(ShopChat $chat, int $no): Collection
    {
        return $chat->messages()->where('message_no', '>', $no)->with(['photos', 'writer'])->limit((int) ChatSettings::get('messages'))->get();
    }

    /** The buyer's account is deleted: their talks go now, and those that a report, complaint or dispute still keeps as soon as it is over. */
    public static function forget(string $userId): void
    {
        ShopChat::query()->where('user_id', $userId)->update(['delete_after' => now()]);
        self::purge(fn ($q) => $q->where('user_id', $userId));
    }

    /** The job of each night: old talks and their pictures. */
    public static function run(): int
    {
        $old = \App\Support\Privacy\Retention::before('messages', now()->subMonths((int) ChatSettings::get('keep_months')));

        return self::purge(fn ($q) => \App\Support\Privacy\Retention::free($q, 'messages', 'business_id', ['user_id'])->where(fn ($w) => $w->where('last_at', '<', $old)->orWhere('delete_after', '<=', now())));
    }

    // -------------------------------------------------------------- inside

    /** @param list<UploadedFile> $photos */
    private static function begin(ChatSubject $subject, string $buyerId, string $side, string $userId, string $body, array $photos): ShopChat
    {
        if (($there = $subject->of($buyerId)) !== null) {
            self::write($there, $side, $userId, $body, $photos);

            return $there->refresh();
        }

        try {
            return self::withPhotos($photos, fn (array $paths) => DB::transaction(function () use ($subject, $buyerId, $side, $userId, $body, $paths) {
                self::notTooFast($userId);
                self::notTooMany($buyerId, $side);
                $chat = new ShopChat;
                $chat->forceFill($subject->columns() + ['business_id' => $subject->business->getKey(), 'user_id' => $buyerId, 'last_at' => now()])->save();
                self::say(self::lock($chat), $side, $userId, $body, $paths);

                return $chat->refresh();
            }));
        } catch (UniqueConstraintViolationException $e) {
            // The same page sent twice at the same moment: the first one is the talk.
            return $subject->of($buyerId) ?? throw $e;
        }
    }

    /** Under the talk's lock. @param list<string> $paths */
    private static function say(ShopChat $chat, string $side, string $userId, string $body, array $paths): ShopChatMessage
    {
        if (($why = ChatBlocks::why((string) $chat->business_id, (string) $chat->user_id, $side)) !== null) {
            throw new ChatException($why);
        }

        [$body, $contact] = ChatText::clean($body, $chat->kind === ShopChat::ORDER || self::haveOrder($chat));
        $same = $paths !== [] ? null : $chat->messages()->reorder()->orderByDesc('message_no')->first();

        // Sent twice with one press.
        if ($same !== null && $same->side === $side && $same->body === $body && (string) $same->user_id === $userId && $same->created_at->gt(now()->subSeconds((int) ChatSettings::get('same_seconds')))) {
            return $same;
        }

        $other = $side === ShopChat::BUYER ? ShopChat::SELLER : ShopChat::BUYER;
        $message = new ShopChatMessage;
        $message->forceFill([
            'shop_chat_id' => $chat->getKey(), 'business_id' => $chat->business_id, 'message_no' => $chat->last_no + 1, 'side' => $side, 'user_id' => $userId,
            'body' => $body === '' ? null : $body, 'contact' => $contact, 'created_at' => now(),
        ])->save();
        ChatPhotos::attach($message, $paths);
        $new = $chat->unreadOf($other) === 0;
        $chat->forceFill(['last_no' => $chat->last_no + 1, 'last_side' => $side, 'last_at' => now(), $other.'_unread' => $chat->unreadOf($other) + 1, $side.'_unread' => 0])->save();

        if ($new) {
            DB::afterCommit(fn () => ChatNotices::wrote($chat, $other));
        }

        return $message;
    }

    /** The buyer ordered from this shop and it was not called off: from then on they need each other's number. */
    private static function haveOrder(ShopChat $chat): bool
    {
        return SellerOrder::query()->withoutGlobalScope('business')->where('business_id', $chat->business_id)->where('buyer_user_id', $chat->user_id)
            ->whereNotIn('state', [SellerOrder::UNPAID, SellerOrder::REFUSED, SellerOrder::CANCELLED])->exists();
    }

    /** One person cannot flood others. */
    private static function notTooFast(string $userId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['shop_chats.user.'.$userId]);
        $max = (int) ChatSettings::get('per_minute');

        if (ShopChatMessage::query()->where('user_id', $userId)->where('created_at', '>', now()->subMinute())->count() >= $max) {
            throw new ChatException('too_fast', ['max' => Display::number($max)]);
        }
    }

    /** New talks of one buyer in a day; a seller only begins one about an order. */
    private static function notTooMany(string $buyerId, string $side): void
    {
        $max = (int) ChatSettings::get('new_per_day');

        if ($side === ShopChat::BUYER && ShopChat::query()->where('user_id', $buyerId)->where('created_at', '>', now()->subDay())->count() >= $max) {
            throw new ChatException('too_many', ['max' => Display::number($max)]);
        }
    }

    private static function lock(ShopChat $chat): ShopChat
    {
        return ShopChat::query()->whereKey($chat->getKey())->lockForUpdate()->firstOrFail();
    }

    /** The files are written first; when the rest fails they go again. @param list<UploadedFile> $photos */
    private static function withPhotos(array $photos, callable $do): mixed
    {
        $paths = ChatPhotos::store($photos);

        try {
            return $do($paths);
        } catch (Throwable $e) {
            ChatPhotos::remove($paths);
            throw $e;
        }
    }

    private static function purge(callable $which): int
    {
        $done = 0;

        foreach (tap(ShopChat::query(), $which)->orderBy('id')->pluck('id') as $id) {
            try {
                $done += DB::transaction(function () use ($id) {
                    $chat = ShopChat::query()->whereKey($id)->lockForUpdate()->with('order')->first();

                    if ($chat === null || $chat->reports()->where('state', ShopChatReport::OPEN)->exists() || ($chat->order !== null && Complaints::holds($chat->order))) {
                        return 0;
                    }

                    $paths = ShopChatPhoto::query()->where('shop_chat_id', $id)->pluck('path')->all();
                    $chat->delete();
                    DB::afterCommit(fn () => ChatPhotos::remove($paths));

                    return 1;
                });
            } catch (Throwable $e) {
                Log::warning('shop_chats.purge failed', ['chat' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }
}
