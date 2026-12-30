<?php

namespace App\Modules\AdChats\Support;

use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AdChats\Models\AdCall;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\AdChats\Models\AdLook;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdStats;
use App\Modules\Privacy\Support\Age;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M80.05 Who may get in touch about an ad and by which ways; the only place
 * that gives the number of an ad to somebody else, and the only writer of
 * ad_looks. A number is given on a press, to a signed-in person whose own
 * number is proved, so many ads a day; each look is written down. The poster
 * learns how many looked, never who. Added by hand (batch 20).
 */
final class AdContacts
{
    /**
     * Why this person cannot get in touch about this ad (lang
     * ad_chat.errors.*), or null: own, gone, login, prove, minor, age (nobody asked yet), banned,
     * and of the blocks blocked, you_blocked or stopped.
     */
    public static function whyNot(?User $user, Ad $ad): ?string
    {
        return match (true) {
            $user !== null && (string) $ad->user_id === (string) $user->getKey() => 'own',
            ! $ad->isShown() => 'gone',
            $user === null => 'login',
            $user->mobile_verified_at === null => 'prove',
            // Plan 07 §9: numbers and meeting people are for those of 18 and more.
            Age::why($user) !== null => Age::why($user),
            AdSanction::banOf((string) $user->getKey()) !== null => 'banned',
            default => AdChatBlocks::why((string) $user->getKey(), (string) $ad->user_id),
        };
    }

    /** The ways this ad and the admin's switches leave open. @return array{number: bool, whatsapp: bool, chat: bool, offer: bool, call: bool} */
    public static function ways(Ad $ad): array
    {
        $phone = $ad->contact_mode === 'phone_chat' && Mobile::normalize($ad->contact_mobile) !== null;

        return [
            'number' => $phone,
            'whatsapp' => $phone && $ad->whatsapp,
            'chat' => (bool) AdChatRules::get('chat_on'),
            // A fixed price is talked about by message.
            'offer' => AdChatRules::get('offers_on') && $ad->negotiable && $ad->price_paisa !== null,
            // Who wants only messages is not asked to use the phone either.
            'call' => $phone && AdChatRules::get('calls_on'),
        ];
    }

    /** What the box on the ad's page shows. @return array{why: ?string, ways: array<string, bool>, chat: ?AdChat, call: ?AdCall} */
    public static function box(?User $user, Ad $ad): array
    {
        $why = self::whyNot($user, $ad);
        $mine = $user !== null && $why === null;

        return [
            'why' => $why, 'ways' => self::ways($ad),
            'chat' => $mine ? AdChat::query()->where('ad_id', $ad->getKey())->where('buyer_id', $user->getKey())->first() : null,
            'call' => $mine ? AdCall::query()->waiting()->where('ad_id', $ad->getKey())->where('user_id', $user->getKey())->first() : null,
        ];
    }

    /** @throws AdChatException */
    public static function check(User $user, Ad $ad): void
    {
        if (($why = self::whyNot($user, $ad)) !== null) {
            throw new AdChatException($why);
        }
    }

    /**
     * The number of the ad for this person, as +8801XXXXXXXXX, and that they asked for it.
     *
     * @param  string  $kind  AdLook::NUMBER or WHATSAPP
     *
     * @throws AdChatException
     */
    public static function look(User $user, string $adId, string $kind): string
    {
        return DB::transaction(function () use ($user, $adId, $kind) {
            self::lockPerson((string) $user->getKey());
            $ad = Ad::query()->findOrFail($adId);
            self::check($user, $ad);

            if (! self::ways($ad)[$kind]) {
                throw new AdChatException('no_'.$kind);
            }

            $today = fn () => AdLook::query()->where('user_id', $user->getKey())->where('created_at', '>', now()->subDay());
            $again = $today()->where('ad_id', $ad->getKey())->exists();
            $most = (int) AdChatRules::get('numbers_per_day');

            if (! $again && $today()->distinct()->count('ad_id') >= $most) {
                throw new AdChatException('many_numbers', ['max' => Display::number($most)]);
            }

            (new AdLook)->forceFill(['ad_id' => $ad->getKey(), 'user_id' => $user->getKey(), 'kind' => $kind, 'created_at' => now()])->save();
            $again || DB::afterCommit(fn () => AdStats::count($ad, 'numbers', $user));

            return (string) Mobile::normalize($ad->contact_mobile);
        });
    }

    /** One step at a time of one person: what is counted per day cannot be passed by pressing twice at once. Always the first lock. */
    public static function lockPerson(string $userId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['ad_chats.user.'.$userId]);
    }
}
