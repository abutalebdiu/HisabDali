<?php

namespace App\Modules\SchoolOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SchoolOrders\Models\School;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M66.03 What schools owe, by bill, with the days over their days to pay. The
 * whole debt is the books' (1100); what is open of a bill is what the common
 * collection page says of it (SalesBook::openSales), here for many at once.
 * The rest (an older balance, or money not set against a bill) is told apart,
 * so bills and rest, less what came free, are always the whole debt (tested). Added by hand (batch 39).
 */
final class SchoolDues
{
    /**
     * Sales with something still open, the oldest first.
     *
     * @param  list<string>  $partyIds
     * @param  bool  $over  also those with more set against them than they come to by now (goods came back): open is below zero there
     * @return array<string, list<array{voucher_id: string, number: string, day: string, total: int, open: int}>> by party
     */
    public static function open(Business $b, array $partyIds, bool $over = false): array
    {
        $out = array_fill_keys($partyIds, []);
        $papers = fn () => DB::table('vouchers')->where('business_id', $b->getKey())->where('status', Voucher::POSTED);
        $sales = $partyIds === [] ? collect() : $papers()->where('voucher_type', 'sale')->whereIn('party_id', $partyIds)->where('due_paisa', '>', 0)->orderBy('voucher_date')->orderBy('created_at')->get(['id', 'number', 'party_id', 'voucher_date', 'total_paisa', 'due_paisa']);

        if ($sales->isEmpty()) {
            return $out;
        }

        $off = $papers()->where('voucher_type', 'sale_return')->whereIn('ref_voucher_id', $sales->pluck('id'))->groupBy('ref_voucher_id')->selectRaw('ref_voucher_id, sum(due_paisa) as n')->pluck('n', 'ref_voucher_id')->map(fn ($n) => (int) $n)->all();

        foreach ($papers()->whereIn('voucher_type', SalesBook::CLOSERS)->whereIn('party_id', $partyIds)->pluck('meta') as $meta) {
            foreach ((array) (json_decode((string) $meta, true)['allocations'] ?? []) as $a) {
                $off[(string) ($a['voucher_id'] ?? '')] = ($off[(string) ($a['voucher_id'] ?? '')] ?? 0) + (int) ($a['amount_paisa'] ?? 0);
            }
        }

        foreach ($sales as $s) {
            $open = (int) $s->due_paisa - ($off[(string) $s->id] ?? 0);
            ($open > 0 || ($over && $open < 0)) && $out[(string) $s->party_id][] = ['voucher_id' => (string) $s->id, 'number' => (string) $s->number, 'day' => substr((string) $s->voucher_date, 0, 10), 'total' => (int) $s->total_paisa, 'open' => $open];
        }

        return $out;
    }

    /**
     * Each school with what it owes.
     *
     * @param  Collection<int, School>  $schools  with party
     * @return array<string, array{owed: int, free: int, rest: int, late: int, oldest: ?string, over: int, bills: list<array{voucher_id: string, number: string, day: string, total: int, open: int, over: ?int}>}> by school id; over: days past the days to pay (null: none agreed), free: paid for goods that came back (SchoolMoney, batch 41), rest: for no bill (below zero: ahead)
     */
    public static function of(Business $b, Collection $schools): array
    {
        $parties = $schools->map(fn (School $s) => (string) $s->party_id)->unique()->values()->all();
        $owed = $parties === [] ? [] : SalesBook::receivables((string) $b->getKey(), $parties);
        $all = self::open($b, $parties, true);
        $free = SchoolMoney::free($b, $parties, $all);
        $open = array_map(fn (array $rows) => array_values(array_filter($rows, fn (array $r) => $r['open'] > 0)), $all);
        $today = CarbonImmutable::parse(SchoolSettings::today());
        $out = [];

        foreach ($schools as $s) {
            $days = $s->party?->credit_days;
            $bills = array_map(fn (array $r) => $r + ['over' => $days === null ? null : max(0, (int) CarbonImmutable::parse($r['day'])->diffInDays($today) - (int) $days)], $open[(string) $s->party_id] ?? []);
            $sum = (int) ($owed[(string) $s->party_id] ?? 0);
            $out[(string) $s->getKey()] = ['owed' => $sum, 'free' => $ahead = array_sum($free[(string) $s->party_id] ?? []), 'rest' => $sum - array_sum(array_column($bills, 'open')) + $ahead, 'late' => array_sum(array_map(fn (array $r) => $r['over'] > 0 ? $r['open'] : 0, $bills)), 'oldest' => $bills[0]['day'] ?? null, 'over' => max([0, ...array_map(fn (array $r) => (int) $r['over'], $bills)]), 'bills' => $bills];
        }

        return $out;
    }
}
