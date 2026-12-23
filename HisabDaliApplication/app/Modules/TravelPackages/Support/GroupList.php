<?php

namespace App\Modules\TravelPackages\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\Travellers\Support\Travellers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * M44.01 Who travels with a group: for the guide, for rooms, for the airline.
 * Passport numbers with the last four only; whole ones when the caller has
 * checked service.travel.traveller.reveal, and that is written in the change
 * log. Mobiles are never on it. Added by hand (batch 27).
 */
final class GroupList
{
    /**
     * People of bookings that stand, booking by booking; somebody not named yet has an empty name.
     *
     * @return list<array{booking: string, waiting: bool, party: string, name: ?string, name_bn: ?string, traveller: ?Traveller, price: string, for_whom: string, age: string, passport: ?string, until: ?string, lacking: list<array{kind: string, state: string, text: string}>}>
     */
    public static function rows(TravelGroup $group, bool $whole = false): array
    {
        if (! Schema::hasTable('travel_booking_lines')) {
            return [];
        }

        $lines = DB::table('travel_booking_lines as l')->join('travel_bookings as b', 'b.id', '=', 'l.booking_id')->join('operations as o', 'o.id', '=', 'b.operation_id')->join('parties as p', 'p.id', '=', 'b.party_id')
            ->where('b.group_id', $group->getKey())->whereIn('b.state', ['waiting', 'active', 'completed'])->where('l.state', 'in')
            ->orderByRaw("case when b.state = 'waiting' then 1 else 0 end")->orderBy('b.created_at')->orderBy('b.id')->orderBy('l.sort')->orderBy('l.id')
            ->get(['l.traveller_id', 'l.name', 'l.price_name', 'l.for_whom', 'l.takes_seat', 'b.state', 'o.code', 'p.name as party']);
        $people = Traveller::query()->withoutGlobalScope('business')->whereIn('id', $lines->pluck('traveller_id')->filter()->unique()->all())->get()->keyBy(fn (Traveller $t) => (string) $t->getKey());
        $settings = TravelSettings::of(Business::query()->findOrFail($group->business_id));
        $day = $group->departs_on->toDateString();

        return $lines->map(function (object $l) use ($people, $settings, $group, $day, $whole) {
            $who = $people->get((string) $l->traveller_id);

            return [
                'booking' => (string) $l->code, 'waiting' => $l->state === 'waiting', 'party' => (string) $l->party, 'name' => $who?->name ?? $l->name, 'name_bn' => $who?->name_bn, 'traveller' => $who,
                'price' => trim(($l->price_name ? $l->price_name.', ' : '').__('travel_packages.for_whom.'.$l->for_whom).($l->takes_seat ? '' : ' '.__('travel_packages.no_seat'))), 'for_whom' => (string) $l->for_whom,
                'age' => $who?->ageText($day) ?? '—', 'passport' => $who === null || $who->passport_last4 === null ? null : ($whole ? $who->passport : '•••• '.$who->passport_last4),
                'until' => $who?->passport_until === null ? null : Display::date($who->passport_until), 'lacking' => $who === null ? [] : Travellers::lacking($who, $group, $settings),
            ];
        })->values()->all();
    }

    /** Whole numbers were shown or taken away as a file: who and when. */
    public static function seen(TravelGroup $group, string $how, bool $whole, int $people): void
    {
        Audit::record('service.travel.group.list_'.$how, $group, summary: __('travel_packages.audit.list_'.($whole ? 'whole' : 'plain'), ['name' => $group->auditLabel(), 'n' => Display::number($people)], 'bn'), meta: ['people' => $people, 'whole' => $whole], business: (string) $group->business_id);
    }

    public static function excel(TravelGroup $group, Business $business, User $user, bool $whole): Response
    {
        $rows = self::rows($group, $whole);
        $column = fn (string $key) => ['key' => $key, 'label' => (string) __('travel_packages.list.'.$key)];

        return ReportExport::excel([
            'business' => $business, 'user' => $user, 'title' => __('travel_packages.list.title').': '.$group->label(), 'period' => ReportPeriod::make('today', default: 'today'),
            'columns' => array_map($column, ['no', 'name', 'name_bn', 'passport', 'until', 'age', 'price', 'party', 'booking', 'lacking']),
            'rows' => array_map(fn (array $r, int $i) => [
                'no' => Display::number($i + 1), 'name' => $r['name'] ?? (string) __('travel_packages.list.unnamed'), 'name_bn' => (string) $r['name_bn'], 'passport' => (string) $r['passport'], 'until' => (string) $r['until'], 'age' => $r['age'], 'price' => $r['price'],
                'party' => $r['party'], 'booking' => $r['booking'].($r['waiting'] ? ' ('.__('travel_packages.waiting').')' : ''), 'lacking' => implode('; ', array_column($r['lacking'], 'text')),
            ], $rows, array_keys($rows)),
            'totals' => null, 'filters' => [],
        ], 'travellers-'.$group->number().'.xlsx');
    }
}
