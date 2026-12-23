<?php

namespace App\Modules\Travellers\Support;

use App\Models\Business;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\Travellers\Models\Traveller;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** M44.02 Finding travellers, and the journeys one of them is in. Added by hand (batch 27). */
final class TravellerList
{
    /** Months ahead in which a passport or visa counts as "ending". */
    private const SOON = 6;

    /**
     * By name, by the customer, by a whole passport number (through its hash) or its last four signs.
     *
     * @param  array{q: string, show: ?string, party: ?string}  $filters  show: ending or off
     */
    public static function page(Business $business, array $filters, int $perPage): LengthAwarePaginator
    {
        $term = trim($filters['q']);
        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $number = Travellers::number($term);
        $soon = CarbonImmutable::now('Asia/Dhaka')->addMonths(self::SOON)->toDateString();

        return Traveller::query()->with('party')->where('active', $filters['show'] !== 'off')
            ->when($filters['party'], fn ($q) => $q->where('party_id', $filters['party']))
            ->when($filters['show'] === 'ending', fn ($q) => $q->where(fn ($w) => $w->where('passport_until', '<=', $soon)->orWhere('visa_until', '<=', $soon)))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(travellers.name) like ?', [$like])->orWhereRaw("lower(coalesce(travellers.name_bn, '')) like ?", [$like])
                ->orWhereHas('party', fn ($p) => $p->withoutGlobalScope('business')->whereColumn('parties.business_id', 'travellers.business_id')->whereRaw('lower(parties.name) like ?', [$like]))
                ->when($number !== null && mb_strlen($number) === 4, fn ($x) => $x->orWhere('passport_last4', $number))
                ->when($number !== null && mb_strlen($number) >= 5, fn ($x) => $x->orWhere(fn ($y) => $y->whereSensitive('passport', $number)))))
            ->when($filters['show'] === 'ending', fn ($q) => $q->orderByRaw('least(coalesce(passport_until, visa_until), coalesce(visa_until, passport_until))'))
            ->orderBy('name')->orderBy('id')->paginate($perPage)->withQueryString();
    }

    /** Groups this person is booked in that are not over, the next first. @return Collection<int, TravelGroup> */
    public static function ahead(Traveller $traveller): Collection
    {
        if (! Schema::hasTable('travel_booking_lines')) {
            return collect();
        }

        return TravelGroup::query()->withoutGlobalScope('business')->where('business_id', $traveller->business_id)->inState(TravelGroup::PLANNED, TravelGroup::ACTIVE, TravelGroup::TRAVELLING)
            ->whereIn('id', fn ($q) => $q->from('travel_booking_lines as l')->join('travel_bookings as b', 'b.id', '=', 'l.booking_id')->where('l.traveller_id', $traveller->getKey())->where('l.state', 'in')->whereIn('b.state', ['waiting', 'active', 'completed'])->select('b.group_id'))
            ->with(['package', 'operation'])->orderBy('departs_on')->get();
    }

    public static function term(mixed $value): string
    {
        return mb_substr(trim(is_string($value) ? (string) BanglaInput::text($value) : ''), 0, 60);
    }
}
