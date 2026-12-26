<?php

namespace App\Modules\Repairs\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Repairs\Models\RepairTicket as T;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M63.03 The repairs in numbers, by day, technician, kind of fault and state:
 * taken in, ready, could not be done, handed back, income, cost of the parts
 * of the shop and what is left. Income is read from the bills (less discount,
 * returns and VAT) and the cost from the stock movements of the same papers,
 * so both are what the books say. Cost and what is left only with the key of
 * the books. No names of customers. Reads only. Added by hand (batch 38).
 */
final class RepairReport
{
    public const REPORT = 'commerce.phone_shop.repairs';

    public const BY = ['day', 'worker', 'fault', 'state'];

    /** Who sees what the parts cost, as in the reports of the stock. */
    public const COST_KEY = 'core.ledger.ledger.view';

    private const MONEY = ['income', 'cost', 'left', 'told'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>} */
    public static function report(Business $business, ReportPeriod $period, string $by, bool $cost): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $rows = $by === 'state' ? self::states($business, $from, $to) : self::rows($business, $from, $to, $by);
        $sums = [];

        foreach ($rows === [] ? [] : self::cols($by, $cost) as $col) {
            $sums[$col] = array_sum(array_column($rows, $col));
        }

        return ['rows' => $rows, 'sums' => $sums === [] ? null : $sums];
    }

    /** @return list<string> */
    public static function cols(string $by, bool $cost): array
    {
        return $by === 'state' ? ['taken', 'told'] : ['taken', 'ready', 'failed', 'given', 'income', ...($cost ? ['cost', 'left'] : [])];
    }

    public static function seesCost(): bool
    {
        return Access::allows(self::COST_KEY);
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool}> */
    public static function columns(string $by, bool $cost): array
    {
        return [['key' => 'name', 'label' => (string) __('repairs.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('repairs.report.cols.'.$c), 'numeric' => true, 'align' => 'right'], self::cols($by, $cost))];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row, string $by, bool $cost): array
    {
        $out = isset($row['name']) ? ['name' => $row['name']] : [];

        foreach (self::cols($by, $cost) as $c) {
            $out[$c] = in_array($c, self::MONEY, true) ? Money::show((int) $row[$c]) : Display::number((int) $row[$c]);
        }

        return $out;
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, bool $cost, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by, $cost), array_map(fn (array $r) => self::cells($r, $by, $cost), $report['rows']), $report['sums'] === null ? null : ['name' => __('reports.total')] + self::cells($report['sums'], $by, $cost), $format, true, [(string) __('repairs.report.by_word') => (string) __('repairs.report.by.'.$by)]);
    }

    /** @return list<array<string, mixed>> */
    private static function rows(Business $business, string $from, string $to, string $by): array
    {
        $rows = [];
        $what = fn (string $day) => match ($by) {
            'day' => $day, 'worker' => "coalesce(nullif(btrim(t.worker_name), ''), '')", default => "coalesce(t.fault_id::text, '')"
        };
        $add = function (iterable $found, string $col) use (&$rows) {
            foreach ($found as $r) {
                $rows['k'.$r->k][$col] = ($rows['k'.$r->k][$col] ?? 0) + (int) $r->n;
            }
        };
        $local = fn (string $col) => "(t.$col AT TIME ZONE 'Asia/Dhaka')::date";
        $tickets = fn () => DB::table('repair_tickets as t')->where('t.business_id', $business->getKey())->where('t.state', '!=', T::CANCELLED);
        $count = fn ($query, string $day) => $query->groupByRaw('1')->selectRaw(($by === 'day' ? $day.'::text' : $what($day)).' as k, count(*) as n')->get();
        $add($count($tickets()->whereBetween('t.taken_on', [$from, $to]), 't.taken_on'), 'taken');
        $add($count($tickets()->where('t.outcome', T::FIXED)->whereRaw($local('ready_at').' between ? and ?', [$from, $to]), $local('ready_at')), 'ready');
        $add($count($tickets()->where('t.outcome', T::FAILED)->whereRaw($local('ready_at').' between ? and ?', [$from, $to]), $local('ready_at')), 'failed');
        $add($count($tickets()->join('repair_bills as b', 'b.ticket_id', '=', 't.id')->where('b.state', 'open')->whereBetween('b.given_on', [$from, $to]), 'b.given_on'), 'given');

        foreach (self::money($business, $from, $to) as $m) {
            $key = 'k'.($by === 'day' ? $m['day'] : ($by === 'worker' ? $m['worker'] : $m['fault']));
            $rows[$key]['income'] = ($rows[$key]['income'] ?? 0) + $m['income'];
            $rows[$key]['cost'] = ($rows[$key]['cost'] ?? 0) + $m['cost'];
        }

        $names = $by === 'fault' ? Faults::of($business, true)->mapWithKeys(fn ($f) => [(string) $f->getKey() => $f->label()])->all() : [];
        ksort($rows);
        $out = [];

        foreach ($rows as $key => $row) {
            $key = substr($key, 1);
            $row += array_fill_keys(['taken', 'ready', 'failed', 'given', 'income', 'cost'], 0);
            $name = match (true) {
                $by === 'day' => Display::date(CarbonImmutable::parse($key)),
                $key === '' => (string) __('repairs.report.no_'.$by),
                default => $names[$key] ?? $key,
            };
            $out[] = ['name' => $name] + $row + ['left' => $row['income'] - $row['cost']];
        }

        $by === 'day' || usort($out, fn ($a, $b) => [$b['income'], $b['taken']] <=> [$a['income'], $a['taken']]);

        return $out;
    }

    /** Income and cost of the bills and what came back of them, by paper. @return list<array{day: string, worker: string, fault: string, income: int, cost: int}> */
    private static function money(Business $business, string $from, string $to): array
    {
        $bills = DB::table('repair_bills as b')->join('repair_tickets as t', 't.id', '=', 'b.ticket_id')->where('b.business_id', $business->getKey())->whereNotNull('b.voucher_id')->get(['b.voucher_id', 't.worker_name', 't.fault_id'])->keyBy('voucher_id');
        $papers = $bills->isEmpty() ? collect() : Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Voucher::POSTED)->whereBetween('voucher_date', [$from, $to])
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('voucher_type', 'sale')->whereIn('id', $bills->keys()))->orWhere(fn ($r) => $r->where('voucher_type', 'sale_return')->whereIn('ref_voucher_id', $bills->keys())))->get(['id', 'voucher_type', 'voucher_date', 'ref_voucher_id']);

        if ($papers->isEmpty()) {
            return [];
        }

        $net = [];

        foreach (VoucherLine::query()->withoutGlobalScopes()->whereIn('voucher_id', $papers->modelKeys())->where('line_kind', VoucherLine::ITEM)->get(['voucher_id', 'amount_paisa', 'discount_paisa', 'meta']) as $l) {
            $vat = (array) (((array) $l->meta)['vat'] ?? []);
            $net[(string) $l->voucher_id] = ($net[(string) $l->voucher_id] ?? 0) + (int) $l->amount_paisa - (int) $l->discount_paisa - (! empty($vat['inclusive']) ? (int) ($vat['vat_paisa'] ?? 0) : 0);
        }

        // Out of the stock is below zero, back into it above.
        $cost = DB::table('stock_movements')->where('business_id', $business->getKey())->where('source_type', (new Voucher)->getMorphClass())->whereIn('source_id', array_map(strval(...), $papers->modelKeys()))->groupBy('source_id')->selectRaw('source_id, -sum(total_cost_paisa) as paisa')->pluck('paisa', 'source_id');

        return $papers->map(function (Voucher $v) use ($bills, $net, $cost) {
            $sale = $v->voucher_type === 'sale';
            $of = $bills[(string) ($sale ? $v->getKey() : $v->ref_voucher_id)];

            return ['day' => CarbonImmutable::parse($v->voucher_date)->toDateString(), 'worker' => trim((string) $of->worker_name), 'fault' => (string) $of->fault_id, 'income' => ($sale ? 1 : -1) * ($net[(string) $v->getKey()] ?? 0), 'cost' => (int) ($cost[(string) $v->getKey()] ?? 0)];
        })->all();
    }

    /** Tickets of these days, by where they are now. @return list<array<string, mixed>> */
    private static function states(Business $business, string $from, string $to): array
    {
        $found = DB::table('repair_tickets')->where('business_id', $business->getKey())->whereBetween('taken_on', [$from, $to])->groupByRaw('1')->selectRaw("case when outcome = 'failed' and state in ('ready', 'delivered') then 'failed_' || state else state end as s, count(*) as n, coalesce(sum(price_paisa), 0) as told")->get()->keyBy('s');
        $order = [T::PLANNED, T::ACTIVE, T::READY, 'failed_ready', T::DELIVERED, 'failed_delivered', T::CANCELLED];

        return collect($order)->filter(fn (string $s) => isset($found[$s]))->map(fn (string $s) => ['name' => (string) __('repairs.states.'.$s), 'taken' => (int) $found[$s]->n, 'told' => (int) $found[$s]->told])->values()->all();
    }
}
