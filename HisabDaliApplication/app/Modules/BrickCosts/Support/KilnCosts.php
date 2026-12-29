<?php

namespace App\Modules\BrickCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Kiln;
use App\Modules\Stock\Support\Num;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Trades;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M72.02 What a season cost, out of the ledger: every line of a cost with the
 * operation of the season, whichever page wrote it, so the sums here are what
 * the books say. Money given ahead is a loan and stands on 1120: it is not in
 * here. Bricks sorted into the stock (5901, M72.04) take their worth out of
 * the costs of the season in the books; that is no saving, so it is left out
 * of the total and stands apart as "moved". Reads only. Added by hand (batch 42).
 */
final class KilnCosts
{
    /** In this order on the pages; "wages" and what came from other pages are told by the heading. */
    public const KINDS = ['coal', 'soil', 'truck', 'wages', 'power', 'repair', 'land', 'other'];

    /** Cost of bricks moved to stock (BrickGoods\Support\BrickStockType). */
    private const MOVED = '5901';

    private const BY_CODE = ['5951' => 'coal', '5952' => 'soil', '5120' => 'truck', '5140' => 'wages', '5110' => 'power', '5160' => 'repair'];

    /**
     * @return array{total: int, moved: int, kinds: array<string, int>, months: array<string, array<string, int>>, lots: array<string, array<string, int>>, here: int, elsewhere: int, wages: array{reckoned: int, open: int, unrated: int}, bricks: array<string, int>, ready: ?int, ready_all: ?int, raw: ?int, raw_unrated: int, coal: array{milli: int, paisa: int, uncounted: int, lakh: ?int}, counts: list<array{kind: string, unit: string, milli: int, paisa: int}>}
     *                                                                                                                                                                                                                                                                                                                                                                                                                                                            In paisa. ready, raw: for a thousand bricks; ready_all: with the wages not reckoned yet; coal milli: thousandths of a ton; lakh: the same for a lakh ready bricks.
     */
    public static function season(Business $b, BrickSeason $season): array
    {
        $none = array_fill_keys(self::KINDS, 0);
        $out = ['total' => 0, 'moved' => self::moved($b, $season), 'kinds' => $none, 'months' => [], 'lots' => [], 'here' => 0, 'elsewhere' => 0];

        foreach (self::lines($b, $season) as $r) {
            $paisa = (int) $r->paisa;
            $kind = $r->kind !== null && isset($none[$r->kind]) ? $r->kind : (self::BY_CODE[$r->code] ?? 'other');
            $out['total'] += $paisa;
            $out['kinds'][$kind] += $paisa;
            $out['months'][$r->month] ??= $none;
            $out['months'][$r->month][$kind] += $paisa;
            $out[$r->kind !== null || $kind === 'wages' ? 'here' : 'elsewhere'] += $paisa;

            if ($r->lot !== null) {
                $out['lots'][$r->lot] ??= $none;
                $out['lots'][$r->lot][$kind] += $paisa;
            }
        }

        krsort($out['months']);
        $op = (string) $season->operation_id;
        $out['wages'] = Entries::byOperation($b, [$op])[$op];
        $out['bricks'] = Kiln::now($season);
        $out += self::counted($b, $season);
        $thousand = fn (int $paisa, int $n) => $n > 0 && $paisa > 0 ? Num::mulDiv($paisa, 1000, $n) : null;
        $out['ready'] = $thousand($out['total'], $out['bricks']['good']);
        $out['ready_all'] = $out['wages']['open'] > 0 ? $thousand($out['total'] + $out['wages']['open'], $out['bricks']['good']) : null;
        // A raw brick: its soil and the wages of who made it, reckoned or not.
        $raw = Entries::query($b, Trades::BRICK)->where('operation_id', $op)->where('step', 'raw')->toBase()->selectRaw('coalesce(sum(amount_paisa), 0) as paisa, count(*) filter (where amount_paisa is null) as waits')->first();
        $out['raw'] = $thousand($out['kinds']['soil'] + (int) $raw->paisa, $out['bricks']['made']);
        $out['raw_unrated'] = (int) $raw->waits;
        $out['coal']['uncounted'] = max(0, $out['kinds']['coal'] - $out['coal']['paisa']);
        $out['coal']['lakh'] = $out['coal']['milli'] > 0 && $out['bricks']['good'] > 0 ? Num::mulDiv($out['coal']['milli'], 100000, $out['bricks']['good']) : null;

        return $out;
    }

    /** Only the sum of season(): what the season has cost now, in paisa. Batch 44. */
    public static function total(Business $b, BrickSeason $season): int
    {
        return (int) self::lines($b, $season)->sum('paisa');
    }

    /** What one voucher cost each season it names, by operation: its entry as it was written, taken back or not; asked for vouchers of every business, so in one query. Batch 44. @return array<string, int> */
    public static function ofVoucher(Voucher $v): array
    {
        return $v->journal_entry_id === null ? [] : DB::table('ledger_lines as l')->join('brick_seasons as bs', 'bs.operation_id', '=', 'l.operation_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.entry_id', $v->journal_entry_id)->where('a.account_type', 'expense')->where('a.code', '!=', self::MOVED)->where('l.is_closing', false)
            ->groupBy('l.operation_id')->havingRaw('sum(l.debit - l.credit) <> 0')->selectRaw('l.operation_id as op, sum(l.debit - l.credit) as paisa')->pluck('paisa', 'op')->map(fn ($p) => (int) $p)->all();
    }

    /** What bricks of the season were worth when they went into the stock, those taken back left out. */
    public static function moved(Business $b, BrickSeason $season): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->where('l.operation_id', $season->operation_id)->where('a.code', self::MOVED)->where('l.is_closing', false)->selectRaw('coalesce(sum(l.credit - l.debit), 0) as paisa')->value('paisa');
    }

    /** Costs of the ledger with this season on them, a row for each month, heading, button and round. */
    private static function lines(Business $b, BrickSeason $season): Collection
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $b->getKey())->where('l.operation_id', $season->operation_id)->where('a.account_type', 'expense')->where('a.code', '!=', self::MOVED)->where('l.is_closing', false)
            ->selectRaw("to_char(l.entry_date, 'YYYY-MM') as month, a.code, v.meta->'brick_cost'->>'kind' as kind, v.meta->'brick_cost'->>'lot' as lot, sum(l.debit - l.credit) as paisa")->groupByRaw('1, 2, 3, 4')->havingRaw('sum(l.debit - l.credit) <> 0')->get();
    }

    /** How much was bought or burnt, by button and unit, and the coal of all in tons. @return array{coal: array{milli: int, paisa: int}, counts: list<array{kind: string, unit: string, milli: int, paisa: int}>} */
    private static function counted(Business $b, BrickSeason $season): array
    {
        $counts = [];
        $add = function (string $kind, string $unit, int $milli, int $paisa) use (&$counts) {
            $counts[$kind.'|'.$unit] ??= ['kind' => $kind, 'unit' => $unit, 'milli' => 0, 'paisa' => 0];
            $counts[$kind.'|'.$unit]['milli'] += $milli;
            $counts[$kind.'|'.$unit]['paisa'] += $paisa;
        };

        foreach (Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('operation_id', $season->operation_id)->where('status', Voucher::POSTED)->where('voucher_type', 'expense')->whereNotNull('meta->brick_cost->qty')->get(['id', 'meta', 'total_paisa']) as $v) {
            $m = (array) $v->metaValue('brick_cost');
            in_array($m['unit'] ?? null, Costs::UNITS, true) && $add((string) $m['kind'], $m['unit'], Num::parse((string) $m['qty'], Num::QTY), (int) $v->total_paisa);
        }

        $used = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('items as i', 'i.id', '=', 'l.item_id')->join('units as u', 'u.id', '=', 'i.base_unit_id')
            ->where('v.business_id', $b->getKey())->where('v.operation_id', $season->operation_id)->where('v.status', Voucher::POSTED)->where('v.voucher_type', 'brick_use')->where('l.line_kind', VoucherLine::ITEM)->whereIn('u.key', Costs::UNITS)
            ->groupBy('u.key')->selectRaw('u.key as unit, sum(l.qty_base) as qty, sum(l.amount_paisa) as paisa')->get();

        foreach ($used as $r) {
            $add('coal', $r->unit, Num::parse((string) $r->qty, Num::QTY), (int) $r->paisa);
        }

        [$milli, $paisa] = [0, 0];

        foreach (['ton' => 1, 'kg' => 1000] as $unit => $per) {
            $milli += intdiv(($counts['coal|'.$unit]['milli'] ?? 0) + intdiv($per, 2), $per);
            $paisa += $counts['coal|'.$unit]['paisa'] ?? 0;
        }

        ksort($counts);

        return ['coal' => ['milli' => $milli, 'paisa' => $paisa], 'counts' => array_values($counts)];
    }
}
