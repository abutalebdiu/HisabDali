<?php

namespace App\Modules\AdChats\Support;

use App\Models\User;
use App\Modules\AdChats\Models\AdSave;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Support\AdStats;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M80.05 Ads somebody keeps for later: the only writer of ad_saves. One that
 * is not shown any more stays in the list and says so, without the reason
 * and with the title of the day it was saved. Added by hand (batch 20).
 */
final class SavedAds
{
    private const MEMO = 'ad_saves.ids';

    public static function has(?User $user, Ad $ad): bool
    {
        return $user !== null && in_array((string) $ad->getKey(), self::ids($user), true);
    }

    /** Read once for a request. @return list<string> */
    public static function ids(User $user): array
    {
        $memo = request()->attributes;
        $key = self::MEMO.'.'.$user->getKey();

        if (! $memo->has($key)) {
            $memo->set($key, AdSave::query()->where('user_id', $user->getKey())->pluck('ad_id')->map(strval(...))->all());
        }

        return $memo->get($key);
    }

    public static function count(User $user): int
    {
        return AdSave::query()->where('user_id', $user->getKey())->count();
    }

    /** Save it, or take it off when it is there. @return string added, removed, full, own or gone */
    public static function toggle(User $user, string $adId): string
    {
        $done = DB::transaction(function () use ($user, $adId) {
            AdContacts::lockPerson((string) $user->getKey());

            if (AdSave::query()->where('user_id', $user->getKey())->where('ad_id', $adId)->delete() > 0) {
                return 'removed';
            }

            $ad = Ad::query()->shown()->find($adId);

            if ($ad === null) {
                return 'gone';
            }

            if ((string) $ad->user_id === (string) $user->getKey()) {
                return 'own';
            }

            if (self::count($user) >= (int) AdChatRules::get('saves_max')) {
                return 'full';
            }

            DB::table('ad_saves')->insert(['id' => (string) Str::uuid7(), 'user_id' => $user->getKey(), 'ad_id' => $adId, 'title' => mb_substr((string) $ad->title, 0, 200), 'price_paisa' => $ad->price_paisa, 'created_at' => now()]);
            DB::afterCommit(fn () => AdStats::count($ad, 'saves', $user));

            return 'added';
        });
        request()->attributes->remove(self::MEMO.'.'.$user->getKey());

        return $done;
    }

    /** The newest first; the relation "ad" is there only while everybody can see the ad, and "sold" says that it was sold. */
    public static function list(User $user): LengthAwarePaginator
    {
        $page = AdSave::query()->where('user_id', $user->getKey())->orderByDesc('created_at')->orderByDesc('id')->paginate((int) AdChatRules::get('per_page'));
        $ids = $page->pluck('ad_id')->all();
        $shown = Ad::query()->shown()->whereIn('ads.id', $ids)->with(['category.parent.conditionSet', 'category.conditionSet', 'photos', 'business'])->get()->keyBy(fn (Ad $a) => (string) $a->getKey());
        $sold = Ad::query()->whereIn('id', $ids)->where('state', Ad::SOLD)->pluck('id')->map(strval(...))->all();
        $page->each(fn (AdSave $s) => $s->setRelation('ad', $shown->get((string) $s->ad_id))->setAttribute('sold', in_array((string) $s->ad_id, $sold, true)));

        return $page;
    }
}
