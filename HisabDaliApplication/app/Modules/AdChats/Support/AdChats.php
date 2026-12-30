<?php

namespace App\Modules\AdChats\Support;

use App\Models\User;
use App\Modules\AdChats\Models\AdCall;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdChatBlock;
use App\Modules\AdChats\Models\AdChatMessage;
use App\Modules\AdChats\Models\AdChatPhoto;
use App\Modules\AdChats\Models\AdChatReport;
use App\Modules\AdChats\Models\AdLook;
use App\Modules\AdChats\Models\AdSave;
use App\Modules\AdWriter\Support\AdAnswers;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdStats;
use App\Modules\ShopChats\Support\ChatException;
use App\Modules\ShopChats\Support\ChatText;
use App\Support\Display;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M80.06 Talks about personal ads: the only writer of ad_chats and its
 * messages.
 *
 *  - a talk begins with the first message or price offer of somebody who may
 *    get in touch (AdContacts), one for each ad and person; the poster
 *    begins none;
 *  - neither sees the other's number; what a message holds that is risky is
 *    marked for the reader (AdWarnings), and the message goes all the same;
 *  - once the ad is over the two can write for after_days, then only read;
 *  - what is new is counted until the talk is opened, and is told once;
 *  - run() deletes talks chat_months after the last message, never one with
 *    an open report.
 *
 * Locks: the person who writes, then the talk. Added by hand (batch 20).
 */
final class AdChats
{
    /** The talk of this person about this ad, when there is one. */
    public static function about(User $user, Ad $ad): ?AdChat
    {
        return AdChat::query()->where('ad_id', $ad->getKey())->where('buyer_id', $user->getKey())->first();
    }

    /** The first message about an ad; when they wrote before, one more in that talk. @param list<UploadedFile> $photos @throws AdChatException */
    public static function start(User $user, string $adId, string $body, array $photos, ?string $ready = null): AdChat
    {
        $there = AdChat::query()->where('ad_id', $adId)->where('buyer_id', $user->getKey())->first();

        if ($there !== null) {
            self::write($there, $user, $body, $photos, $ready);

            return $there->refresh();
        }

        return self::withPhotos($photos, fn (array $paths) => self::open($user, $adId, function (AdChat $chat, Ad $ad, bool $new) use ($user, $body, $paths, $ready) {
            if (! AdChatRules::get('chat_on')) {
                throw new AdChatException('off', field: 'body');
            }

            self::text($chat, AdChat::BUYER, $user, $body, $paths, $ready);
            $new && DB::afterCommit(fn () => AdStats::count($ad, 'chats', $user));
        }));
    }

    /**
     * The talk of this person about this ad, made when there is none yet, and
     * what is to be done in it, in one step.
     *
     * @internal for start() and AdOffers::make()
     *
     * @param  Closure(AdChat, Ad, bool): void  $then
     *
     * @throws AdChatException
     */
    public static function open(User $user, string $adId, Closure $then): AdChat
    {
        return DB::transaction(function () use ($user, $adId, $then) {
            $id = (string) $user->getKey();
            AdContacts::lockPerson($id);
            $ad = Ad::query()->findOrFail($adId);
            AdContacts::check($user, $ad);
            self::notTooFast($id);
            $there = self::about($user, $ad);

            if ($there === null) {
                $most = (int) AdChatRules::get('chats_per_day');

                if (AdChat::query()->where('buyer_id', $id)->where('created_at', '>', now()->subDay())->count() >= $most) {
                    throw new AdChatException('many_chats', ['max' => Display::number($most)], 'body');
                }

                $chat = new AdChat;
                $chat->forceFill(['ad_id' => $ad->getKey(), 'poster_id' => $ad->user_id, 'buyer_id' => $id, 'subject' => mb_substr((string) $ad->title, 0, 200), 'last_at' => now()])->save();
            }

            $row = self::lock($there ?? $chat);
            $then($row, $ad, $there === null);

            return $row->refresh();
        });
    }

    /** @param list<UploadedFile> $photos @throws AdChatException */
    public static function write(AdChat $chat, User $user, string $body, array $photos, ?string $ready = null): AdChatMessage
    {
        return self::withPhotos($photos, fn (array $paths) => DB::transaction(function () use ($chat, $user, $body, $paths, $ready) {
            AdContacts::lockPerson((string) $user->getKey());
            self::notTooFast((string) $user->getKey());
            $row = self::lock($chat);
            $side = $row->sideOf($user);

            if (($why = self::whyNotWrite($row, $side)) !== null) {
                throw new AdChatException($why, field: 'body');
            }

            return self::text($row, $side, $user, $body, $paths, $ready);
        }));
    }

    /** Why this side cannot write in a talk that is there (lang ad_chat.errors.*), or null. */
    public static function whyNotWrite(AdChat $chat, string $side): ?string
    {
        return ! AdChatRules::get('chat_on') ? 'off' : self::whyShut($chat, $side);
    }

    /** The same for the steps of a price offer, which do not need the chat. */
    public static function whyShut(AdChat $chat, string $side): ?string
    {
        return match (true) {
            self::isOver($chat) => 'over',
            AdSanction::banOf($chat->personOf($side)) !== null => 'banned',
            $chat->delete_after !== null => 'person_gone',
            default => AdChatBlocks::why($chat->personOf($side), $chat->personOf(AdChat::other($side))),
        };
    }

    /** The ad has been over for after_days, or is not there any more. */
    public static function isOver(AdChat $chat): bool
    {
        $ad = $chat->ad;

        return $ad === null || (($end = self::endOf($ad)) !== null && $end->lte(now()->subDays((int) AdChatRules::get('after_days'))));
    }

    /** One step of a price offer, as a line in the talk. @internal only AdOffers, with the talk locked */
    public static function step(AdChat $chat, string $side, User $user, string $what, int $paisa): AdChatMessage
    {
        return self::add($chat, $side, $user, ['what' => $what, 'paisa' => $paisa]);
    }

    /** This side has the talk open: nothing is new any more. */
    public static function read(AdChat $chat, string $side): void
    {
        if ($chat->unreadOf($side) > 0) {
            AdChat::query()->whereKey($chat->getKey())->where('last_no', $chat->last_no)->update([$side.'_unread' => 0]);
        }
    }

    /** Talks with something new for this person, as asker or as poster. */
    public static function unread(User $user): int
    {
        return AdChat::query()->where(fn ($q) => $q->where(fn ($w) => $w->where('buyer_id', $user->getKey())->where('buyer_unread', '>', 0))
            ->orWhere(fn ($w) => $w->where('poster_id', $user->getKey())->where('poster_unread', '>', 0)))->count();
    }

    /** One page of a talk, oldest first, and whether older ones are there. @return array{0: Collection<int, AdChatMessage>, 1: bool} */
    public static function page(AdChat $chat, ?int $before = null): array
    {
        $many = (int) AdChatRules::get('messages');
        $rows = $chat->messages()->reorder()->orderByDesc('message_no')->when($before !== null, fn ($q) => $q->where('message_no', '<', $before))
            ->with('photos')->limit($many + 1)->get();

        return [$rows->take($many)->reverse()->values(), $rows->count() > $many];
    }

    /** What came after this number. @return Collection<int, AdChatMessage> */
    public static function after(AdChat $chat, int $no): Collection
    {
        return $chat->messages()->where('message_no', '>', $no)->with('photos')->limit((int) AdChatRules::get('messages'))->get();
    }

    /** M01.05 The account is deleted: what it kept and asked goes now, its talks too, and those that a report still keeps as soon as that is over. */
    public static function forget(string $userId): void
    {
        AdSave::query()->where('user_id', $userId)->delete();
        AdLook::query()->where('user_id', $userId)->delete();
        AdCall::query()->where('user_id', $userId)->orWhere('poster_id', $userId)->delete();
        AdChatBlock::query()->where('user_id', $userId)->orWhere('by_id', $userId)->delete();
        AdChat::query()->where(fn ($q) => $q->where('buyer_id', $userId)->orWhere('poster_id', $userId))->update(['delete_after' => now()]);
        self::purge(fn ($q) => $q->where(fn ($w) => $w->where('buyer_id', $userId)->orWhere('poster_id', $userId)));
    }

    /** The job of each night: old talks and their pictures, old looks and calls. @return int talks */
    public static function run(): int
    {
        $old = \App\Support\Privacy\Retention::before('messages', now()->subMonths((int) AdChatRules::get('chat_months')));
        \App\Support\Privacy\Retention::free(AdLook::query(), 'messages', people: ['user_id'])->where('created_at', '<', $old)->delete();
        AdCalls::run();

        return self::purge(fn ($q) => \App\Support\Privacy\Retention::free($q, 'messages', people: ['poster_id', 'buyer_id'])->where(fn ($w) => $w->where('last_at', '<', $old)->orWhere('delete_after', '<=', now())));
    }

    // -------------------------------------------------------------- inside

    private static function endOf(Ad $ad): ?Carbon
    {
        return match ($ad->state) {
            Ad::SOLD => $ad->sold_at ?? $ad->closed_at,
            Ad::CLOSED, Ad::REJECTED => $ad->closed_at,
            Ad::EXPIRED, Ad::LIVE => $ad->expires_at,
            default => null,
        };
    }

    /** Under the talk's lock. @param list<string> $paths @throws AdChatException empty, word */
    private static function text(AdChat $chat, string $side, User $user, string $body, array $paths, ?string $ready): AdChatMessage
    {
        if ($ready !== null) {
            // The words themselves are kept too: in what the person exports, and when the list changes one day.
            $body = (string) __('ad_chat.ready.'.$side.'.'.$ready);
        }

        if ($body === '' && $paths === []) {
            throw new AdChatException('empty', field: 'body');
        }

        try {
            ChatText::words($body);
        } catch (ChatException $e) {
            throw new AdChatException('word', $e->values, 'body');
        }

        $body = $body === '' ? null : $body;
        $last = $paths !== [] ? null : $chat->messages()->reorder()->orderByDesc('message_no')->first();

        // Sent twice with one press.
        if ($last !== null && $last->side === $side && $last->what === AdChatMessage::TEXT && $last->body === $body && $last->created_at->gt(now()->subSeconds((int) AdChatRules::get('same_seconds')))) {
            return $last;
        }

        $message = self::add($chat, $side, $user, ['body' => $body, 'ready' => $ready, 'warnings' => $ready === null ? AdWarnings::of((string) $body) : []]);
        AdChatPhotos::attach($message, $paths);

        // M80.17 (batch 48): "is it still there?" is answered by itself, once, where the poster switched that on.
        if ($side === AdChat::BUYER && AdAnswers::mayGo($chat, $message)) {
            self::answerItself($chat);
        }

        return $message;
    }

    /** @param array<string, mixed> $columns */
    private static function add(AdChat $chat, string $side, User $user, array $columns): AdChatMessage
    {
        $other = AdChat::other($side);
        $message = new AdChatMessage;
        $message->forceFill($columns + ['ad_chat_id' => $chat->getKey(), 'message_no' => $chat->last_no + 1, 'side' => $side, 'user_id' => $user->getKey(), 'created_at' => now()])->save();
        $new = $chat->unreadOf($other) === 0;
        $chat->forceFill(['last_no' => $chat->last_no + 1, 'last_side' => $side, 'last_at' => now(), $other.'_unread' => $chat->unreadOf($other) + 1, $side.'_unread' => 0])->save();

        // An offer is told by AdOffers in its own words.
        if ($new && $message->what === AdChatMessage::TEXT) {
            DB::afterCommit(fn () => AdChatNotices::wrote($chat, $other));
        }

        return $message;
    }

    /** Says only that it is there. Nothing changes for the poster: the question is still new and unanswered; and the asker looks at the talk right now, so no notice. */
    private static function answerItself(AdChat $chat): void
    {
        $message = new AdChatMessage;
        $message->forceFill(['ad_chat_id' => $chat->getKey(), 'message_no' => $chat->last_no + 1, 'side' => AdChat::POSTER, 'user_id' => null, 'body' => (string) __('ad_chat.ready.poster.yes', [], 'bn'), 'ready' => 'yes', 'auto' => true, 'created_at' => now()])->save();
        $chat->forceFill(['last_no' => $chat->last_no + 1, 'last_at' => now(), 'buyer_unread' => $chat->buyer_unread + 1])->save();
    }

    private static function notTooFast(string $userId): void
    {
        $max = (int) AdChatRules::get('per_minute');

        if (AdChatMessage::query()->where('user_id', $userId)->where('created_at', '>', now()->subMinute())->count() >= $max) {
            throw new AdChatException('too_fast', ['max' => Display::number($max)], 'body');
        }
    }

    /** @internal also for AdOffers */
    public static function lock(AdChat $chat): AdChat
    {
        return AdChat::query()->whereKey($chat->getKey())->lockForUpdate()->with('ad')->firstOrFail();
    }

    /** The files are written first; when the rest fails they go again. @param list<UploadedFile> $photos */
    private static function withPhotos(array $photos, callable $do): mixed
    {
        $paths = AdChatPhotos::store($photos);

        try {
            return $do($paths);
        } catch (Throwable $e) {
            AdChatPhotos::remove($paths);
            throw $e;
        }
    }

    private static function purge(callable $which): int
    {
        $done = 0;

        foreach (tap(AdChat::query(), $which)->orderBy('id')->pluck('id') as $id) {
            try {
                $done += DB::transaction(function () use ($id) {
                    $chat = AdChat::query()->whereKey($id)->lockForUpdate()->first();

                    if ($chat === null || $chat->reports()->where('state', AdChatReport::OPEN)->exists()) {
                        return 0;
                    }

                    $paths = AdChatPhoto::query()->where('ad_chat_id', $id)->pluck('path')->all();
                    $chat->delete();
                    DB::afterCommit(fn () => AdChatPhotos::remove($paths));

                    return 1;
                });
            } catch (Throwable $e) {
                Log::warning('ad_chats.purge failed', ['chat' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $done;
    }
}
