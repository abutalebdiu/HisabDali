<?php

namespace App\Modules\Trips\Support;

use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyBalances;
use App\Modules\Trips\Models\TripLoad;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M39.04 Customers who still owe the freight of trips, and the loads of one
 * customer with what is owed for each; from the ledger lines of 1100 that
 * carry a trip. Reads only. Added by hand (batch 24).
 */
final class TripDues
{
    /**
     * Who owes, most first; who paid ahead comes last.
     *
     * @return list<array{party: Party, owed: int, ahead: int, trips: int, oldest: ?string, days: ?int, all: int}> all = whatever stands on 1100 for the party, trips or not
     */
    public static function customers(string $businessId): array
    {
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('trips as t', 't.operation_id', '=', 'l.operation_id')
            ->where('l.business_id', $businessId)->where('a.code', TripSettings::DUE)->whereNotNull('l.party_id')->groupBy('l.party_id', 'l.operation_id')
            ->havingRaw('SUM(l.debit) <> SUM(l.credit)')->selectRaw('l.party_id, l.operation_id, SUM(l.debit) - SUM(l.credit) AS net, MIN(CASE WHEN l.debit > 0 THEN l.entry_date END) AS day')->get()->groupBy('party_id');

        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->keys()->map(fn ($id) => (string) $id)->all();
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $ids)->get()->keyBy(fn (Party $p) => (string) $p->getKey());
        $all = PartyBalances::receivables($businessId, $ids);
        $out = [];

        foreach ($rows as $id => $trips) {
            $open = $trips->filter(fn (object $r) => (int) $r->net > 0);
            $oldest = $open->min('day');
            $oldest = $oldest === null ? null : substr((string) $oldest, 0, 10);
            $out[] = ['party' => $parties[(string) $id], 'owed' => (int) $open->sum('net'), 'ahead' => -(int) $trips->filter(fn (object $r) => (int) $r->net < 0)->sum('net'), 'trips' => $open->count(), 'oldest' => $oldest,
                'days' => $oldest === null ? null : (int) CarbonImmutable::parse($oldest)->diffInDays(CarbonImmutable::parse(TripSettings::today())), 'all' => (int) ($all[(string) $id] ?? 0)];
        }

        usort($out, fn (array $a, array $b) => [$b['owed'], $a['party']->name] <=> [$a['owed'], $b['party']->name]);

        return $out;
    }

    /** What stands on 1100 for one party, for whatever reason. */
    public static function all(string $businessId, string $partyId): int
    {
        return PartyBalances::onCodes($businessId, $partyId, [TripSettings::DUE]);
    }

    /**
     * Loads of a customer whose freight is in the books, or that were paid ahead, newest trip first; each with "money" (TripMoney::ofLoads).
     *
     * @param  bool  $open  only those that still owe something
     * @return Collection<int, TripLoad>
     */
    public static function loads(string $businessId, string $partyId, bool $open, int $limit = 200): Collection
    {
        $loads = TripLoad::query()->withoutGlobalScope('business')->where('trip_loads.business_id', $businessId)->where('trip_loads.party_id', $partyId)->whereHas('entries')
            ->join('trips', 'trips.operation_id', '=', 'trip_loads.operation_id')->orderByDesc('trips.from_on')->orderByDesc('trip_loads.created_at')->select('trip_loads.*')
            ->when($open, fn ($q) => $q->whereIn('trip_loads.id', DB::table('trip_entries as e')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->where('e.business_id', $businessId)->where('v.status', Voucher::POSTED)->whereNotNull('e.load_id')
                ->groupBy('e.load_id')->havingRaw("SUM(CASE e.kind WHEN 'freight' THEN v.total_paisa - v.paid_paisa WHEN 'refund' THEN v.total_paisa ELSE -v.total_paisa END) <> 0")->select('e.load_id')))
            ->with(['trip.operation', 'trip.asset'])->limit($limit)->get();
        $money = TripMoney::ofLoads($loads->map(fn (TripLoad $l) => (string) $l->getKey())->all());

        return $loads->each(fn (TripLoad $l) => $l->setAttribute('money', $money[(string) $l->getKey()]));
    }
}
