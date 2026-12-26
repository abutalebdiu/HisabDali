<?php

namespace App\Modules\FarmerCredits\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FarmerCredits\Models\FarmerBatch;
use App\Modules\FarmerCredits\Models\FarmerBatchSale;
use App\Modules\FarmerCredits\Models\FarmerFarm;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M60.02 What farmers owe and for which batch, worked out from the ledger
 * each time; nothing here is stored.
 *
 *  - What a person owes is their balance on 1100. It is laid over what was
 *    given, from the newest back: so the oldest is paid first.
 *  - Goods given back lower the very sale they came from.
 *  - What stands open and is for no batch is told apart. The batches and that
 *    rest are always the whole debt, no more and no less (tested).
 *
 * Added by hand (batch 36).
 */
final class FarmerBook
{
    /** Places of the list of collection days, in their order. */
    public const WHENS = ['late', 'week', 'later', 'none'];

    /**
     * For each person: what they owe (below zero: they are ahead) and what is open of each sale.
     *
     * @param  list<string>  $partyIds
     * @return array<string, array{owed: int, open: array<string, int>}> party id => owed, open by voucher id in paisa
     */
    public static function open(Business $b, array $partyIds): array
    {
        $out = array_fill_keys($partyIds, ['owed' => 0, 'open' => []]);
        $account = SalesBook::accountId((string) $b->getKey(), '1100');

        if ($partyIds === [] || $account === null) {
            return $out;
        }

        $rows = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $b->getKey())->where('l.account_id', $account)->whereIn('l.party_id', $partyIds)
            ->whereNull('e.reverses_entry_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->groupBy('l.party_id', 'l.entry_id', 'l.entry_date', 'e.posted_at', 'e.voucher_id', 'v.voucher_type', 'v.ref_voucher_id')
            ->orderBy('l.entry_date')->orderBy('e.posted_at')->orderBy('l.entry_id')
            ->selectRaw('l.party_id, l.entry_id, e.voucher_id, v.voucher_type, v.ref_voucher_id, sum(l.debit) - sum(l.credit) as net')->get();
        $given = [];

        foreach ($rows as $row) {
            $party = (string) $row->party_id;
            $net = (int) $row->net;
            $out[$party]['owed'] += $net;

            if ($net > 0) {
                $given[$party][$row->voucher_id ?? 'e-'.$row->entry_id] = ($given[$party][$row->voucher_id ?? 'e-'.$row->entry_id] ?? 0) + $net;
            } elseif ($row->voucher_type === 'sale_return' && isset($given[$party][$row->ref_voucher_id])) {
                $given[$party][$row->ref_voucher_id] = max(0, $given[$party][$row->ref_voucher_id] + $net);
            }
        }

        foreach ($out as $party => $of) {
            $left = max(0, $of['owed']);

            foreach (array_reverse($given[$party] ?? [], true) as $voucher => $sum) {
                if ($left === 0) {
                    break;
                }
                if (($take = min($left, $sum)) > 0) {
                    $out[$party]['open'][(string) $voucher] = $take;
                    $left -= $take;
                }
            }
        }

        return $out;
    }

    /**
     * The batches of some farmers with their sums.
     *
     * @param  Collection<int, FarmerFarm>  $farms
     * @return array<string, array{owed: int, other: int, batches: list<array{batch: FarmerBatch, goods: int, paid: int, left: int, moved: int, when: string}>}> by farm id; other = open and for no batch
     */
    public static function farms(Business $b, Collection $farms, ?string $today = null): array
    {
        $today ??= Farmers::today();
        $open = self::open($b, $farms->map(fn (FarmerFarm $f) => (string) $f->party_id)->values()->all());
        $batches = FarmerBatch::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('farmer_farm_id', $farms->pluck('id')->all())
            ->withCount(['days as moved' => fn ($q) => $q->where('why', 'moved')])->orderByDesc('started_on')->orderByDesc('created_at')->get()->groupBy('farmer_farm_id');
        $goods = self::goods($b, $batches->flatten(1)->pluck('id')->all());
        $out = [];

        foreach ($farms as $farm) {
            $of = $open[(string) $farm->party_id];
            $rows = [];
            $rest = max(0, $of['owed']);

            foreach ($batches->get($farm->getKey(), collect()) as $batch) {
                $mine = $goods[(string) $batch->getKey()] ?? ['sum' => 0, 'vouchers' => []];
                $left = array_sum(array_intersect_key($of['open'], array_flip($mine['vouchers'])));
                $rest -= $left;
                $rows[] = ['batch' => $batch, 'goods' => $mine['sum'], 'paid' => $mine['sum'] - $left, 'left' => $left, 'moved' => (int) $batch->moved, 'when' => self::when($batch, $today)];
            }

            $out[(string) $farm->getKey()] = ['owed' => $of['owed'], 'other' => $rest, 'batches' => $rows];
        }

        return $out;
    }

    /**
     * The list of collection days: only what is still open, each due once.
     *
     * @return array{rows: array<string, list<array{farm: FarmerFarm, batch: ?FarmerBatch, day: ?string, left: int, moved: int}>>, sums: array<string, int>, total: int}
     */
    public static function days(Business $b, ?string $today = null): array
    {
        $rows = array_fill_keys(self::WHENS, []);
        $farms = Farmers::all($b);

        foreach (self::farms($b, $farms, $today) as $id => $of) {
            $farm = $farms->firstWhere('id', $id);

            foreach ($of['batches'] as $r) {
                if ($r['left'] > 0) {
                    $rows[$r['when']][] = ['farm' => $farm, 'batch' => $r['batch'], 'day' => $r['batch']->collect_on?->toDateString(), 'left' => $r['left'], 'moved' => $r['moved']];
                }
            }
            if ($of['other'] > 0) {
                $rows['none'][] = ['farm' => $farm, 'batch' => null, 'day' => null, 'left' => $of['other'], 'moved' => 0];
            }
        }

        foreach ($rows as &$group) {
            usort($group, fn (array $x, array $y) => [$x['day'] ?? '9', -$x['left']] <=> [$y['day'] ?? '9', -$y['left']]);
        }
        unset($group);

        $sums = array_map(fn (array $group) => array_sum(array_column($group, 'left')), $rows);

        return ['rows' => $rows, 'sums' => $sums, 'total' => array_sum($sums)];
    }

    /** late, week, later, or none when there is no day. */
    public static function when(FarmerBatch $batch, string $today): string
    {
        $day = $batch->collect_on?->toDateString();

        return match (true) {
            $day === null => 'none',
            $day < $today => 'late',
            $day <= CarbonImmutable::parse($today)->addDays((int) FarmerSettings::get('week_days'))->toDateString() => 'week',
            default => 'later',
        };
    }

    /**
     * Everything with one farmer in one order of days, the oldest first: goods given, given back, money taken. A sale that was
     * paid at once stands there too, with no change. What was taken back is left out.
     *
     * @return list<array{day: string, type: string, what: string, said: string, batch: ?string, batch_id: ?string, voucher_id: ?string, number: ?string, link: bool, sum: int, change: int, left: int}>
     */
    public static function statement(Business $b, string $partyId): array
    {
        $account = SalesBook::accountId((string) $b->getKey(), '1100');
        $lines = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.business_id', $b->getKey())->where('l.account_id', $account)->where('l.party_id', $partyId)
            ->whereNull('e.reverses_entry_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->groupBy('l.entry_id', 'l.entry_date', 'e.voucher_id', 'e.posted_at')->selectRaw('l.entry_id, l.entry_date, e.voucher_id, e.posted_at, sum(l.debit) - sum(l.credit) as net')->get();
        $vouchers = Voucher::withoutGlobalScope('business')->where('business_id', $b->getKey())->where(fn ($q) => $q->where(fn ($w) => $w->where('party_id', $partyId)->whereIn('voucher_type', ['sale', 'sale_return'])->where('status', Voucher::POSTED))
            ->orWhereIn('id', $lines->pluck('voucher_id')->filter()->unique()))->get()->keyBy(fn (Voucher $v) => (string) $v->getKey());
        $rows = [];

        foreach ($lines as $l) {
            $rows[] = ['day' => substr((string) $l->entry_date, 0, 10), 'at' => (string) $l->posted_at, 'voucher_id' => $l->voucher_id === null ? null : (string) $l->voucher_id, 'change' => (int) $l->net];
        }
        foreach ($vouchers->except(array_filter(array_column($rows, 'voucher_id'))) as $id => $v) {
            $rows[] = ['day' => $v->voucher_date->toDateString(), 'at' => (string) $v->created_at, 'voucher_id' => $id, 'change' => 0];
        }

        usort($rows, fn (array $x, array $y) => [$x['day'], $x['at']] <=> [$y['day'], $y['at']]);
        $said = self::said($vouchers);
        $of = FarmerBatchSale::query()->withoutGlobalScope('business')->whereIn('voucher_id', $vouchers->keys())->with('batch')->get()->keyBy(fn (FarmerBatchSale $s) => (string) $s->voucher_id);
        $left = 0;

        return array_map(function (array $row) use ($vouchers, $said, $of, &$left) {
            $v = $vouchers->get($row['voucher_id']);
            // Goods given back belong to the batch of their sale.
            $batch = ($of->get($row['voucher_id']) ?? ($v?->ref_voucher_id === null ? null : $of->get((string) $v->ref_voucher_id)))?->batch;
            $left += $row['change'];

            return [
                'day' => $row['day'], 'type' => (string) $v?->voucher_type, 'what' => $v === null ? (string) __('farmer_credits.other_entry') : (in_array($v->voucher_type, ['sale', 'sale_return', 'collection'], true) ? (string) __('farmer_credits.whats.'.$v->voucher_type) : Vouchers::label($v->voucher_type)),
                'said' => $said[$row['voucher_id']] ?? '', 'batch' => $batch?->name, 'batch_id' => $batch === null ? null : (string) $batch->getKey(), 'voucher_id' => $row['voucher_id'], 'number' => $v?->number, 'link' => $v !== null && VoucherAccess::canView($v->voucher_type),
                'sum' => (int) $v?->total_paisa, 'change' => $row['change'], 'left' => $left,
            ];
        }, $rows);
    }

    // ------------------------------------------------------------------ steps

    /** Worth of the goods of each batch less what came back, and their vouchers. @param list<string> $batchIds @return array<string, array{sum: int, vouchers: list<string>}> */
    private static function goods(Business $b, array $batchIds): array
    {
        $sales = $batchIds === [] ? collect() : DB::table('farmer_batch_sales as s')->join('vouchers as v', 'v.id', '=', 's.voucher_id')->where('s.business_id', $b->getKey())->whereIn('s.farmer_batch_id', $batchIds)->where('v.status', Voucher::POSTED)->get(['s.farmer_batch_id', 'v.id', 'v.total_paisa']);
        $back = $sales->isEmpty() ? collect() : DB::table('vouchers')->where('business_id', $b->getKey())->where('voucher_type', 'sale_return')->where('status', Voucher::POSTED)->whereIn('ref_voucher_id', $sales->pluck('id'))->groupBy('ref_voucher_id')->selectRaw('ref_voucher_id, sum(total_paisa) as paisa')->pluck('paisa', 'ref_voucher_id');
        $out = [];

        foreach ($sales as $s) {
            $id = (string) $s->farmer_batch_id;
            $out[$id] ??= ['sum' => 0, 'vouchers' => []];
            $out[$id]['sum'] += (int) $s->total_paisa - (int) ($back[$s->id] ?? 0);
            $out[$id]['vouchers'][] = (string) $s->id;
        }

        return $out;
    }

    /** The goods in words, or the note; dues by site (M64.02) says it the same way. @param Collection<string, Voucher> $vouchers @return array<string, string> */
    public static function said(Collection $vouchers): array
    {
        $en = app()->getLocale() === 'en';
        $items = VoucherLine::withoutGlobalScope('business')->whereIn('voucher_id', $vouchers->keys())->where('line_kind', VoucherLine::ITEM)->leftJoin('units as u', 'u.id', '=', 'voucher_lines.unit_id')->orderBy('line_no')
            ->get(['voucher_lines.voucher_id', 'voucher_lines.description', 'voucher_lines.qty', 'u.name_bn', 'u.name_en'])->groupBy('voucher_id');

        return $vouchers->map(fn (Voucher $v) => isset($items[$v->getKey()]) ? $items[$v->getKey()]->map(fn ($l) => trim($l->description.' '.Display::quantity($l->qty).' '.($en ? $l->name_en : $l->name_bn)))->implode(', ') : (string) $v->notes)->all();
    }
}
