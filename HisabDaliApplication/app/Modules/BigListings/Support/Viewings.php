<?php

namespace App\Modules\BigListings\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\BigListings\Models\ListingViewing;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Listings\Support\PublicListings;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M15.14 Coming to see a vehicle or machine; the only place that writes
 * listing_viewings:
 *
 *     asked ──accept (seller)──▶ agreed ──▶ done | missed
 *       │  ◀──another time (buyer)──┐  ▲
 *       └──offer (seller)──▶ offered ──┘ accept (buyer)
 *
 * The seller refuses or calls off with a reason, the buyer takes it back
 * whenever they like, and one whose time passed without a word is over by
 * itself. Both hear of every step of the other and are reminded before the
 * time. Added by hand (batch 17).
 */
final class Viewings
{
    /** The seller's steps => the states they start from. */
    private const SELLER = [
        'accept' => [ListingViewing::ASKED],
        'offer' => [ListingViewing::ASKED, ListingViewing::OFFERED, ListingViewing::AGREED],
        'refuse' => [ListingViewing::ASKED, ListingViewing::OFFERED],
        'call_off' => [ListingViewing::AGREED],
        'done' => [ListingViewing::AGREED],
        'missed' => [ListingViewing::AGREED],
    ];

    /** @throws BigListingException */
    public static function ask(OnlineListing $listing, string $day, string $time, string $name, string $mobile, ?string $note, ?User $user): ListingViewing
    {
        if ($user === null && ! BigSettings::get('guest_viewings')) {
            throw new BigListingException('login_first', field: 'mobile');
        }

        if ($user !== null && self::isOwn($listing, $user)) {
            throw new BigListingException('own_thing', field: 'day');
        }

        $viewing = DB::transaction(function () use ($listing, $day, $time, $name, $mobile, $note, $user) {
            // One after another for a thing, so that nobody asks twice at once.
            OnlineListing::query()->withoutGlobalScope('business')->whereKey($listing->getKey())->lockForUpdate()->firstOrFail();
            $at = ViewingTimes::pick(BigListings::of($listing), $day, $time) ?? throw new BigListingException('time', field: 'time');
            $mine = fn () => ListingViewing::query()->whereNull('over_at')->where(fn ($q) => $q->where('person_mobile', $mobile)->when($user, fn ($w) => $w->orWhere('user_id', $user->getKey())));

            if ($mine()->where('online_listing_id', $listing->getKey())->exists()) {
                throw new BigListingException('asked_already', field: 'day');
            }

            if ($mine()->count() >= BigSettings::get('max_open')) {
                throw new BigListingException('too_many', field: 'day');
            }

            $viewing = new ListingViewing;
            $viewing->forceFill([
                'business_id' => $listing->business_id, 'online_listing_id' => $listing->getKey(), 'user_id' => $user?->getKey(), 'view_key' => Str::random(40),
                'person_name' => $name, 'person_mobile' => $mobile, 'state' => ListingViewing::ASKED, 'wanted_at' => $at, 'note' => $note,
            ])->save();

            return $viewing;
        });
        BigNotices::toSeller($viewing, 'asked');

        return $viewing;
    }

    /** @return list<string> what the seller may do now */
    public static function sellerSteps(ListingViewing $viewing): array
    {
        return array_values(array_filter(array_keys(self::SELLER), fn (string $step) => in_array($viewing->state, self::SELLER[$step], true) && match ($step) {
            // Came or did not come: known once the time is there.
            'done', 'missed' => $viewing->meets_at->isPast(),
            'call_off' => $viewing->meets_at->isFuture(),
            'accept' => $viewing->wanted_at->isFuture(),
            default => true,
        }));
    }

    /**
     * @param  string  $step  accept, offer (with $day and $time), refuse, call_off (both with $words), done, missed
     *
     * @throws BigListingException
     */
    public static function bySeller(Business $business, ListingViewing $viewing, string $step, ?string $words, ?string $day, ?string $time, ?string $userId): ListingViewing
    {
        $row = self::under($viewing, function (ListingViewing $row) use ($step, $words, $day, $time) {
            if (! in_array($step, self::sellerSteps($row), true)) {
                throw new BigListingException('step', ['state' => $row->stateLabel()], 'step');
            }

            if (in_array($step, ['refuse', 'call_off'], true) && blank($words)) {
                throw new BigListingException('reason', field: 'answer');
            }

            $row->forceFill(['answer' => filled($words) ? $words : null, 'answered_at' => now()] + match ($step) {
                'accept' => ['state' => ListingViewing::AGREED, 'meets_at' => $row->wanted_at, 'reminded_at' => null],
                'offer' => ['state' => ListingViewing::OFFERED, 'meets_at' => null, 'reminded_at' => null,
                    'offered_at' => ViewingTimes::pick(BigListings::of($row->listing), (string) $day, (string) $time) ?? throw new BigListingException('time', field: 'time')],
                'refuse' => ['state' => ListingViewing::REFUSED, 'over_at' => now()],
                'call_off' => ['state' => ListingViewing::CALLED_OFF, 'over_at' => now()],
                'done' => ['state' => ListingViewing::DONE, 'over_at' => now()],
                'missed' => ['state' => ListingViewing::MISSED, 'over_at' => now()],
            });
        });
        Audit::record('commerce.seller.viewing.'.$step, $row, summary: __('big_listings.audit.viewing', ['name' => (string) $row->listing?->name, 'state' => __('listing_viewings.state.'.$row->state, [], 'bn')], 'bn'), business: $business);

        if (! in_array($step, ['done', 'missed'], true)) {
            BigNotices::toBuyer($row, $row->state);
        }

        return $row;
    }

    /** The buyer says yes to the time the seller gave. */
    public static function accept(ListingViewing $viewing): void
    {
        $row = self::under($viewing, function (ListingViewing $row) {
            if ($row->state !== ListingViewing::OFFERED || $row->offered_at->isPast()) {
                throw new BigListingException('step', ['state' => $row->stateLabel()], 'step');
            }

            $row->forceFill(['state' => ListingViewing::AGREED, 'meets_at' => $row->offered_at, 'reminded_at' => null]);
        });
        BigNotices::toSeller($row, 'agreed');
    }

    /** The buyer asks for another time; the seller answers again. */
    public static function again(ListingViewing $viewing, string $day, string $time): void
    {
        $row = self::under($viewing, function (ListingViewing $row) use ($day, $time) {
            if (! $row->isOpen() || PublicListings::find((string) $row->listing->slug) === null) {
                throw new BigListingException('step', ['state' => $row->stateLabel()], 'step');
            }

            $row->forceFill(['state' => ListingViewing::ASKED, 'meets_at' => null, 'offered_at' => null, 'reminded_at' => null, 'answer' => null,
                'wanted_at' => ViewingTimes::pick(BigListings::of($row->listing), $day, $time) ?? throw new BigListingException('time', field: 'time')]);
        });
        BigNotices::toSeller($row, 'asked');
    }

    public static function withdraw(ListingViewing $viewing): void
    {
        $row = self::under($viewing, function (ListingViewing $row) {
            if (! $row->isOpen()) {
                throw new BigListingException('step', ['state' => $row->stateLabel()], 'step');
            }

            $row->forceFill(['state' => ListingViewing::WITHDRAWN, 'over_at' => now()]);
        });
        BigNotices::toSeller($row, 'withdrawn');
    }

    /** Everybody who still wanted to come hears that it is off. @param string $why a key of listing_viewings.closed */
    public static function closeFor(OnlineListing $listing, string $why): void
    {
        foreach (ListingViewing::query()->where('online_listing_id', $listing->getKey())->whereNull('over_at')->get() as $viewing) {
            $row = self::under($viewing, fn (ListingViewing $row) => $row->isOpen()
                ? $row->forceFill(['state' => ListingViewing::CALLED_OFF, 'answer' => __('listing_viewings.closed.'.$why, [], 'bn'), 'over_at' => now()]) : null);

            if ($row->wasChanged('state')) {
                BigNotices::toBuyer($row, $row->state);
            }
        }
    }

    /** Every hour: reminders before the time, wishes nobody answered in time, and old ones deleted. @return array{reminded: int, over: int, deleted: int} */
    public static function run(): array
    {
        $out = ['reminded' => 0, 'over' => 0, 'deleted' => 0];

        if (! Schema::hasTable('listing_viewings')) {
            return $out;
        }

        foreach (ListingViewing::query()->where('state', ListingViewing::AGREED)->whereNull('reminded_at')->whereBetween('meets_at', [now(), now()->addHours(BigSettings::get('remind_hours'))])->get() as $viewing) {
            $viewing->forceFill(['reminded_at' => now()])->save();
            BigNotices::toSeller($viewing, 'reminder');
            BigNotices::toBuyer($viewing, 'reminder');
            $out['reminded']++;
        }

        $late = ListingViewing::query()->where(fn ($q) => $q->where(fn ($w) => $w->where('state', ListingViewing::ASKED)->where('wanted_at', '<=', now()))
            ->orWhere(fn ($w) => $w->where('state', ListingViewing::OFFERED)->where('offered_at', '<=', now())))->get();

        foreach ($late as $viewing) {
            $asked = $viewing->state === ListingViewing::ASKED;
            $row = self::under($viewing, fn (ListingViewing $row) => $row->state === $viewing->state ? $row->forceFill(['state' => ListingViewing::NO_ANSWER, 'over_at' => now()]) : null);

            if (! $row->wasChanged('state')) {
                continue;
            }

            // The one who did not answer knows; the other hears it.
            $asked ? BigNotices::toBuyer($row, ListingViewing::NO_ANSWER) : BigNotices::toSeller($row, ListingViewing::NO_ANSWER);
            $out['over']++;
        }

        // Agreed, and nobody said what came of it: after a week it counts as over.
        ListingViewing::query()->where('state', ListingViewing::AGREED)->where('meets_at', '<=', now()->subWeek())->update(['state' => ListingViewing::DONE, 'over_at' => now(), 'updated_at' => now()]);
        $out['deleted'] = \App\Support\Privacy\Retention::free(ListingViewing::query(), 'messages', 'business_id', ['user_id'])->whereNotNull('over_at')->where('over_at', '<', \App\Support\Privacy\Retention::before('messages', now()->subMonths((int) BigSettings::get('keep_months'))))->delete();

        return $out;
    }

    /** Somebody of the selling business. */
    public static function isOwn(OnlineListing $listing, User $user): bool
    {
        return Membership::query()->withoutGlobalScopes()->where('business_id', $listing->business_id)->where('user_id', $user->getKey())->where('status', Membership::ACTIVE)->exists()
            || (string) $listing->business?->owner_id === (string) $user->getKey();
    }

    /** @param Closure(ListingViewing): mixed $change on the locked row, before it is saved */
    private static function under(ListingViewing $viewing, Closure $change): ListingViewing
    {
        return DB::transaction(function () use ($viewing, $change) {
            $row = ListingViewing::query()->with(['listing', 'business'])->lockForUpdate()->findOrFail($viewing->getKey());
            $change($row);
            $row->save();

            return $row;
        });
    }
}
