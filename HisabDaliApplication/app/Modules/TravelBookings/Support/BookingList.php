<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Business;
use App\Modules\TravelBookings\Models\TravelBooking;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;

/** M44.03 The list of bookings. Reads only. Added by hand (batch 27). */
final class BookingList
{
    /** The waiting by who came first, the others the newest first. @return Builder<TravelBooking> */
    public static function query(Business $business, ?TravelGroup $group, ?string $state, string $search): Builder
    {
        $query = self::of($business, $group)->with(['operation', 'party', 'group', 'dues'])->withCount('lines')->when($state, fn (Builder $q) => $q->where('travel_bookings.state', $state));
        self::search($query, $search);

        return $state === TravelBooking::WAITING ? $query->orderBy('travel_bookings.created_at')->orderBy('travel_bookings.id') : $query->orderByDesc('travel_bookings.created_at')->orderBy('travel_bookings.id');
    }

    /** How many there are of each state. @return array<string, int> */
    public static function counts(Business $business, ?TravelGroup $group = null): array
    {
        return array_replace(array_fill_keys(TravelBooking::STATES, 0), self::of($business, $group)->groupBy('state')->selectRaw('state, count(*) as n')->pluck('n', 'state')->map(fn ($n) => (int) $n)->all());
    }

    /** Groups that have a booking, the next departure first. @return array<string, string> */
    public static function groups(Business $business): array
    {
        return TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', TravelBooking::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->select('group_id'))
            ->orderByRaw("state in ('completed', 'cancelled')")->orderBy('departs_on')->limit(200)->get()->mapWithKeys(fn (TravelGroup $g) => [(string) $g->getKey() => $g->label()])->all();
    }

    /** @return Builder<TravelBooking> */
    private static function of(Business $business, ?TravelGroup $group): Builder
    {
        return TravelBooking::query()->withoutGlobalScope('business')->where('travel_bookings.business_id', $business->getKey())->when($group, fn (Builder $q) => $q->where('travel_bookings.group_id', $group->getKey()));
    }

    /** By number, customer or mobile, in Bangla or English digits. */
    private static function search(Builder $query, string $term): void
    {
        if ($term === '') {
            return;
        }

        $like = fn (string $text) => '%'.addcslashes(mb_strtolower($text), '%_\\').'%';
        $digits = (string) BanglaInput::digits($term);

        $query->where(fn (Builder $q) => $q
            ->whereHas('operation', fn (Builder $o) => $o->whereRaw('lower(code) like ?', [$like($digits)]))
            ->orWhereHas('party', fn (Builder $p) => $p->whereRaw('lower(name) like ?', [$like($term)])->when(preg_match('/^\+?[\d\s\-]{4,}$/', $digits) === 1, fn (Builder $m) => $m->orWhere('mobile', 'like', '%'.ltrim((string) preg_replace('/\D/', '', $digits), '0').'%'))));
    }
}
