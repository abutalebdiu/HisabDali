<?php

namespace App\Modules\SalonCustomers\Support;

use App\Models\Business;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M42.06 When a customer was in the salon: the day of a bill that stands, or
 * of a visit that was done without one (a visit with its bill counts once).
 * For the list of customers, the reminders and the count of who came back.
 * Added by hand (batch 26).
 */
final class Seen
{
    /** One row for each time: party_id, day, paisa (what the bill came to). */
    public static function visits(Business $business): Builder
    {
        return DB::table('salon_bills')->where('business_id', $business->getKey())->where('state', 'open')->whereNotNull('party_id')->selectRaw('party_id, day, total_paisa as paisa')
            ->unionAll(DB::table('appointments')->where('business_id', $business->getKey())->where('state', 'completed')->whereNull('salon_bill_id')->whereNotNull('party_id')->selectRaw('party_id, day, 0 as paisa'));
    }

    /** party_id, visits, last_day, paisa. */
    public static function sums(Business $business): Builder
    {
        return DB::query()->fromSub(self::visits($business), 'v')->groupBy('party_id')->selectRaw('party_id, COUNT(*) as visits, MAX(day) as last_day, SUM(paisa) as paisa');
    }

    /** party_id, last_day. */
    public static function lastVisit(Business $business): Builder
    {
        return DB::query()->fromSub(self::visits($business), 'v')->groupBy('party_id')->selectRaw('party_id, MAX(day) as last_day');
    }

    /** The last time of a service (or of any): party_id, last_day, service_id. */
    public static function lastOfService(Business $business, ?string $serviceId): Builder
    {
        $rows = self::services($business, $serviceId);

        return DB::query()->fromSub($rows, 'x')->selectRaw('DISTINCT ON (party_id) party_id, day as last_day, service_id')->orderBy('party_id')->orderByDesc('day')->orderBy('service_id');
    }

    /** Every service done on a customer: party_id, day, service_id, staff_id. */
    public static function services(Business $business, ?string $serviceId = null, ?string $partyId = null): Builder
    {
        return DB::table('salon_bill_lines as l')->join('salon_bills as b', 'b.id', '=', 'l.salon_bill_id')->where('b.business_id', $business->getKey())->where('b.state', 'open')->whereNotNull('l.service_id')
            ->when($partyId !== null, fn ($q) => $q->where('b.party_id', $partyId), fn ($q) => $q->whereNotNull('b.party_id'))
            ->when($serviceId !== null, fn ($q) => $q->where('l.service_id', $serviceId))->selectRaw('b.party_id, b.day, l.service_id, l.staff_id')
            ->unionAll(DB::table('appointment_lines as l')->join('appointments as a', 'a.id', '=', 'l.appointment_id')->where('a.business_id', $business->getKey())->where('a.state', 'completed')->whereNull('a.salon_bill_id')
                ->when($partyId !== null, fn ($q) => $q->where('a.party_id', $partyId), fn ($q) => $q->whereNotNull('a.party_id'))
                ->when($serviceId !== null, fn ($q) => $q->where('l.service_id', $serviceId))->selectRaw('a.party_id, a.day, l.service_id, l.staff_id'));
    }
}
