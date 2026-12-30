<?php

namespace App\Modules\AdChats\Support;

use App\Models\User;
use App\Modules\AdChats\Models\AdCall;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdSanction;
use App\Modules\Classifieds\Support\AdStats;
use App\Support\Display;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * M80.05 "Call me back": the only writer of ad_calls. The asker's own proved
 * number is shown to that one poster until the call is marked as done, taken
 * back or call_days old. Added by hand (batch 20).
 */
final class AdCalls
{
    /** @throws AdChatException */
    public static function ask(User $user, string $adId, string $time): AdCall
    {
        return DB::transaction(function () use ($user, $adId, $time) {
            AdContacts::lockPerson((string) $user->getKey());
            $ad = Ad::query()->findOrFail($adId);
            AdContacts::check($user, $ad);

            if (! AdContacts::ways($ad)['call']) {
                throw new AdChatException('no_call');
            }

            $mine = fn () => AdCall::query()->where('user_id', $user->getKey());

            if ($mine()->waiting()->where('ad_id', $ad->getKey())->exists()) {
                throw new AdChatException('call_waits');
            }

            $most = (int) AdChatRules::get('numbers_per_day');

            if ($mine()->where('created_at', '>', now()->subDay())->count() >= $most) {
                throw new AdChatException('many_calls', ['max' => Display::number($most)]);
            }

            $call = new AdCall;
            $call->forceFill(['ad_id' => $ad->getKey(), 'poster_id' => $ad->user_id, 'user_id' => $user->getKey(), 'time_of_day' => $time])->save();
            DB::afterCommit(function () use ($ad, $user, $call) {
                AdStats::count($ad, 'calls', $user);
                AdChatNotices::called($call->setRelation('ad', $ad));
            });

            return $call;
        });
    }

    /** The asker needs no call any more. */
    public static function takeBack(User $user, string $adId): void
    {
        AdCall::query()->waiting()->where('user_id', $user->getKey())->where('ad_id', $adId)->update(['done_at' => now(), 'done_by' => 'asker', 'updated_at' => now()]);
    }

    /** The poster called, or does not want to. */
    public static function done(User $poster, string $id): AdCall
    {
        $call = self::ofPoster($poster, $id);
        AdCall::query()->waiting()->whereKey($call->getKey())->update(['done_at' => now(), 'done_by' => 'poster', 'updated_at' => now()]);

        return $call;
    }

    /** One wish about an ad of this person, or 404. */
    public static function ofPoster(User $poster, string $id): AdCall
    {
        return AdCall::query()->where('poster_id', $poster->getKey())->findOrFail($id);
    }

    public static function waitingFor(User $poster): int
    {
        return AdCall::query()->waiting()->where('poster_id', $poster->getKey())->count();
    }

    public static function list(User $poster): LengthAwarePaginator
    {
        return AdCall::query()->where('poster_id', $poster->getKey())->with(['ad', 'asker'])
            ->orderByRaw('done_at IS NOT NULL')->orderByDesc('created_at')->orderByDesc('id')->paginate((int) AdChatRules::get('per_page'));
    }

    /** Somebody shut out of ads gets no numbers of others. */
    public static function maySeeNumbers(User $poster): bool
    {
        return $poster->status === 'active' && AdSanction::banOf((string) $poster->getKey()) === null;
    }

    /** One blocked the other: what waits between them is over. @internal inside AdChatBlocks::block() */
    public static function endBetween(string $one, string $two): void
    {
        AdCall::query()->waiting()->where(fn ($q) => $q->where(fn ($w) => $w->where('user_id', $one)->where('poster_id', $two))->orWhere(fn ($w) => $w->where('user_id', $two)->where('poster_id', $one)))
            ->update(['done_at' => now(), 'done_by' => 'system', 'updated_at' => now()]);
    }

    /** The job of each night: @return int how many ended or went */
    public static function run(): int
    {
        return AdCall::query()->waiting()->where('created_at', '<', now()->subDays((int) AdChatRules::get('call_days')))->update(['done_at' => now(), 'done_by' => 'system', 'updated_at' => now()])
            + \App\Support\Privacy\Retention::free(AdCall::query(), 'messages', people: ['poster_id', 'user_id'])->where('created_at', '<', \App\Support\Privacy\Retention::before('messages', now()->subMonths((int) AdChatRules::get('chat_months'))))->delete();
    }
}
