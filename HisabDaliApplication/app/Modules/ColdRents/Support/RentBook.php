<?php

namespace App\Modules\ColdRents\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ColdLots\Models\ColdLot;
use App\Modules\ColdLots\Support\ColdLots;
use App\Modules\ColdRooms\Models\ColdRate;
use App\Modules\ColdRooms\Models\ColdSeason;
use App\Modules\ColdRooms\Support\Seasons;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Support\Facades\DB;

/**
 * M61.03 Reading the rent of sacks: what is in a bill, what is not, and what
 * is paid. The money is read from the sales and collections that stand each
 * time; nothing is stored. Lists take a fixed number of queries.
 * Added by hand (batch 37).
 */
final class RentBook
{
    /** Kinds of papers that close a sale (as SalesBook::collectedAgainst has them). */
    private const CLOSES = ['collection', 'service_let_off', 'salon_package_use', 'laundry_claim', 'party_set_off'];

    /** Rent of a sack of each lot: agreed with the slip, else the rate of its season; null when nobody set one. @param iterable<ColdLot> $lots @return array<string, ?int> by lot id */
    public static function rents(iterable $lots): array
    {
        $lots = collect($lots);
        $need = $lots->whereNull('rent_paisa')->pluck('season_id')->unique();
        $rates = $need->isEmpty() ? collect() : ColdRate::query()->withoutGlobalScope('business')->whereIn('season_id', $need)->get()->groupBy('season_id');

        return $lots->mapWithKeys(fn (ColdLot $l) => [(string) $l->getKey() => $l->rent_paisa ?? Seasons::rateOf($rates->get($l->season_id) ?? [], $l->goods, $l->kilos === null ? null : (float) $l->kilos / $l->sacks, (string) $l->party_id)])->all();
    }

    /** Sacks in bills that stand. @param iterable<ColdLot> $lots @return array<string, int> by lot id */
    public static function billed(iterable $lots): array
    {
        $ids = collect($lots)->map(fn (ColdLot $l) => (string) $l->getKey())->values()->all();

        return array_replace(array_fill_keys($ids, 0), DB::table('cold_rent_lines')->whereIn('lot_id', $ids)->where('stands', true)->groupBy('lot_id')->selectRaw('lot_id, sum(sacks) as n')->pluck('n', 'lot_id')->map(fn ($n) => (int) $n)->all());
    }

    /** Less and spoilt sacks. @param iterable<ColdLot> $lots @return array<string, int> by lot id */
    public static function writtenOff(iterable $lots): array
    {
        $ids = collect($lots)->map(fn (ColdLot $l) => (string) $l->getKey())->values()->all();

        return array_replace(array_fill_keys($ids, 0), DB::table('cold_counts')->whereIn('lot_id', $ids)->groupBy('lot_id')->selectRaw("lot_id, sum(case when kind = 'found' then -sacks else sacks end) as n")->pluck('n', 'lot_id')->map(fn ($n) => (int) $n)->all());
    }

    /** Sacks that pay rent and are in no bill yet; those written off are not billed. @param iterable<ColdLot> $lots @return array<string, int> by lot id */
    public static function unbilled(iterable $lots): array
    {
        [$billed, $off] = [self::billed($lots), self::writtenOff($lots)];

        return collect($lots)->mapWithKeys(fn (ColdLot $l) => [$id = (string) $l->getKey() => max(0, $l->sacks - $off[$id] - $billed[$id])])->all();
    }

    /** Bills of rent of one farmer that are not paid, oldest first. @return list<array{sale: Voucher, open: int}> */
    public static function openBills(Business $b, string $partyId): array
    {
        $ours = DB::table('cold_bills')->where('business_id', $b->getKey())->where('party_id', $partyId)->whereNull('undone_at')->pluck('voucher_id')->flip();

        return $ours->isEmpty() ? [] : array_values(array_filter(SalesBook::openSales((string) $b->getKey(), $partyId), fn (array $r) => $ours->has((string) $r['sale']->getKey())));
    }

    public static function owed(Business $b, string $partyId): int
    {
        return (int) array_sum(array_column(self::openBills($b, $partyId), 'open'));
    }

    /**
     * What each sale came to and what was paid of it, returns taken off.
     *
     * @param  list<string>  $saleIds
     * @return array<string, array{billed: int, paid: int, owed: int}> paisa, by sale id
     */
    public static function money(Business $b, array $saleIds): array
    {
        $out = [];
        $sales = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $saleIds)->where('status', Voucher::POSTED)->get(['id', 'party_id', 'total_paisa', 'paid_paisa']);

        foreach ($sales as $s) {
            $out[(string) $s->getKey()] = ['billed' => (int) $s->total_paisa, 'paid' => (int) $s->paid_paisa];
        }
        foreach ($out === [] ? [] : Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', array_keys($out))->get(['id', 'ref_voucher_id', 'total_paisa', 'paid_paisa']) as $r) {
            $out[(string) $r->ref_voucher_id]['billed'] -= (int) $r->total_paisa;
            $out[(string) $r->ref_voucher_id]['paid'] -= (int) $r->paid_paisa;
        }
        foreach ($out === [] ? [] : Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('party_id', $sales->pluck('party_id')->unique()->all())->whereIn('voucher_type', self::CLOSES)->where('status', Voucher::POSTED)->get(['id', 'meta']) as $c) {
            foreach ((array) $c->metaValue('allocations', []) as $a) {
                isset($out[$id = (string) ($a['voucher_id'] ?? '')]) && $out[$id]['paid'] += (int) ($a['amount_paisa'] ?? 0);
            }
        }

        return array_map(fn (array $m) => $m + ['owed' => max(0, $m['billed'] - $m['paid'])], $out);
    }

    /**
     * Every farmer of a season; who has sacks here after the last day or owes comes first.
     *
     * @return list<array{party_id: string, name: string, in: int, out: int, off: int, left: int, billed_sacks: int, all_paisa: int, open_sacks: int, open_paisa: int, no_rate: int, billed: int, paid: int, owed: int, free: int}>
     */
    public static function farmers(Business $b, ColdSeason $season, ?string $partyId = null): array
    {
        $lots = ColdLots::rows($b)->where('cold_lots.season_id', $season->getKey())->when($partyId !== null, fn ($q) => $q->where('cold_lots.party_id', $partyId))->with('party:id,name')->get()->toBase();
        [$rents, $billed, $off] = [self::rents($lots), self::billed($lots), self::writtenOff($lots)];
        $bills = DB::table('cold_bills')->where('season_id', $season->getKey())->whereNull('undone_at')->when($partyId !== null, fn ($q) => $q->where('party_id', $partyId))->pluck('party_id', 'voucher_id');
        $money = self::money($b, $bills->keys()->map(strval(...))->all());
        $free = Rents::money($b, $partyId)->get(['id', 'party_id', 'meta', 'total_paisa'])->groupBy('party_id')->map(fn ($rows) => (int) $rows->sum(Rents::rest(...)));
        $rows = [];

        foreach ($lots as $lot) {
            $id = (string) $lot->getKey();
            $rows[$p = (string) $lot->party_id] ??= ['party_id' => $p, 'name' => (string) $lot->party?->name] + array_fill_keys(['in', 'out', 'off', 'left', 'billed_sacks', 'all_paisa', 'open_sacks', 'open_paisa', 'no_rate', 'billed', 'paid', 'owed'], 0) + ['free' => $free[$p] ?? 0];
            $open = max(0, $lot->sacks - $off[$id] - $billed[$id]);
            $rows[$p]['in'] += $lot->sacks;
            $rows[$p]['off'] += $off[$id];
            $rows[$p]['left'] += (int) $lot->getAttribute('left');
            $rows[$p]['out'] += $lot->sacks - $off[$id] - (int) $lot->getAttribute('left');
            $rows[$p]['billed_sacks'] += $billed[$id];
            $rows[$p]['all_paisa'] += ($lot->sacks - $off[$id]) * (int) $rents[$id];
            $rows[$p]['open_sacks'] += $open;
            $rows[$p]['open_paisa'] += $open * (int) $rents[$id];
            $rows[$p]['no_rate'] += $rents[$id] === null ? $open : 0;
        }
        foreach ($bills as $voucher => $party) {
            foreach (isset($rows[$party]) ? ['billed', 'paid', 'owed'] : [] as $k) {
                $rows[$party][$k] += $money[(string) $voucher][$k] ?? 0;
            }
        }

        $over = $season->ends_on->toDateString() < ColdLots::today();

        return collect($rows)->sortBy([fn ($x, $y) => ($over ? ($y['left'] > 0) <=> ($x['left'] > 0) : 0) ?: ($y['owed'] > 0) <=> ($x['owed'] > 0) ?: strcmp($x['name'], $y['name'])])->values()->all();
    }

    /**
     * Rooms of a season: sacks brought in or carried in, gone out or carried away, there now; and the rent of the bills by the room a lot came into.
     *
     * @return list<array{room: string, in: int, out: int, off: int, left: int, billed: int, paid: int, owed: int}>
     */
    public static function rooms(Business $b, ColdSeason $season): array
    {
        $lots = ColdLots::rows($b)->where('cold_lots.season_id', $season->getKey())->get()->toBase()->keyBy(fn (ColdLot $l) => (string) $l->getKey());
        $ids = $lots->keys()->all();
        $names = DB::table('cold_rooms')->where('business_id', $b->getKey())->pluck('name', 'id');
        $rows = $names->map(fn ($name) => ['room' => (string) $name] + array_fill_keys(['in', 'out', 'off', 'left', 'billed', 'paid', 'owed'], 0))->all();
        $add = function (string $room, string $key, int $n) use (&$rows) {
            isset($rows[$room]) && $rows[$room][$key] += $n;
        };
        $lots->each(fn (ColdLot $l) => $add((string) $l->room_id, 'in', $l->sacks));

        foreach (DB::table('cold_moves')->whereIn('lot_id', $ids)->get(['from_room_id', 'to_room_id', 'sacks']) as $m) {
            $add($m->from_room_id, 'out', (int) $m->sacks);
            $add($m->to_room_id, 'in', (int) $m->sacks);
        }
        foreach (DB::table('cold_out_lines as l')->join('cold_outs as o', 'o.id', '=', 'l.out_id')->whereNull('o.undone_at')->whereIn('l.lot_id', $ids)->pluck('l.took_from') as $from) {
            foreach ((array) json_decode((string) $from, true) as $room => $n) {
                $add((string) $room, 'out', (int) $n);
            }
        }
        foreach (DB::table('cold_counts')->whereIn('lot_id', $ids)->get(['room_id', 'kind', 'sacks']) as $c) {
            $add($c->room_id, 'off', $c->kind === 'found' ? -(int) $c->sacks : (int) $c->sacks);
        }
        foreach (DB::table('cold_places')->whereIn('lot_id', $ids)->get(['room_id', 'sacks']) as $p) {
            $add($p->room_id, 'left', (int) $p->sacks);
        }

        $lines = DB::table('cold_rent_lines as r')->join('cold_bills as b', 'b.id', '=', 'r.bill_id')->where('b.season_id', $season->getKey())->where('r.stands', true)->orderBy('r.id')->get(['b.voucher_id', 'r.lot_id', 'r.sacks', 'r.rent_paisa'])->groupBy('voucher_id');

        foreach (self::money($b, $lines->keys()->map(strval(...))->all()) as $voucher => $m) {
            $of = $lines[$voucher]->values();

            foreach (['billed', 'paid', 'owed'] as $k) {
                foreach (SaleBuilder::spread($m[$k], $of->map(fn ($l) => (int) $l->sacks * (int) $l->rent_paisa)->all()) as $i => $share) {
                    $add((string) $lots[$of[$i]->lot_id]->room_id, $k, $share);
                }
            }
        }

        return collect($rows)->filter(fn (array $r) => array_filter(array_diff_key($r, ['room' => 1])) !== [])->sortBy('room', SORT_NATURAL)->values()->all();
    }
}
