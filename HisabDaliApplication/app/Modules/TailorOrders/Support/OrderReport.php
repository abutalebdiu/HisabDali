<?php

namespace App\Modules\TailorOrders\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\TailorMeasures\Models\TailorGarment;
use App\Modules\TailorOrders\Models\TailorBill;
use App\Modules\TailorOrders\Models\TailorOrder;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M62.03 The tailoring in numbers: orders by state, by kind of clothes and by
 * day (taken, handed over, sewing income, money taken), and what is owed for
 * clothes that were handed over. Income is read from the sales of the bills
 * (less discount, returns and VAT), so it is the same as in the books. No
 * names in what is printed or exported. Reads only. Added by hand (batch 37).
 */
final class OrderReport
{
    public const REPORT = 'commerce.tailoring.orders';

    public const BY = ['day', 'garment', 'state'];

    private const COLS = ['day' => ['orders', 'pieces', 'given', 'income', 'money'], 'garment' => ['pieces', 'given', 'income'], 'state' => ['orders', 'pieces', 'sewing']];

    private const MONEY = ['income', 'money', 'sewing'];

    /** @return array{rows: list<array<string, mixed>>, sums: ?array<string, int>} */
    public static function report(Business $business, ReportPeriod $period, string $by): array
    {
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $rows = match ($by) {
            'day' => self::days($business, $from, $to), 'garment' => self::garments($business, $from, $to), default => self::states($business, $from, $to)
        };
        $sums = [];

        foreach ($rows === [] ? [] : self::COLS[$by] as $col) {
            $sums[$col] = array_sum(array_column($rows, $col));
        }

        return ['rows' => $rows, 'sums' => $sums === [] ? null : $sums];
    }

    /** @return list<array{key: string, label: string, align?: string, numeric?: bool}> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('tailor_orders.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('tailor_orders.report.cols.'.$c), 'numeric' => true, 'align' => 'right'], self::COLS[$by])];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row, string $by): array
    {
        $out = isset($row['name']) ? ['name' => $row['name']] : [];

        foreach (self::COLS[$by] as $c) {
            $out[$c] = in_array($c, self::MONEY, true) ? Money::show((int) $row[$c]) : Display::number((int) $row[$c]);
        }

        return $out;
    }

    /** @param array{rows: list<array<string, mixed>>, sums: ?array<string, int>} $report */
    public static function respond(Business $business, User $user, array $entry, ReportPeriod $period, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($business, $user, $entry, $period, self::columns($by), array_map(fn (array $r) => self::cells($r, $by), $report['rows']), $report['sums'] === null ? null : ['name' => __('reports.total')] + self::cells($report['sums'], $by), $format, true, [(string) __('tailor_orders.report.by_word') => (string) __('tailor_orders.report.by.'.$by)]);
    }

    /** Orders that are over (all given out, or called off with a charge) and not paid whole: the largest first. @return array{sum: int, count: int, orders: list<array{order: TailorOrder, due: int}>} */
    public static function owed(Business $business, int $limit = 30): array
    {
        $debtors = array_keys(array_filter(SalesBook::receivables((string) $business->getKey()), fn (int $paisa) => $paisa !== 0));
        $orders = $debtors === [] ? collect() : Orders::query($business)->whereIn('party_id', $debtors)->whereIn('state', [TailorOrder::DELIVERED, TailorOrder::CANCELLED])->with('party')->limit(1000)->get();
        $money = OrderMoney::figuresOf($business, $orders);
        $rows = $orders->map(fn (TailorOrder $o) => ['order' => $o, 'due' => $money[(string) $o->getKey()]['due']])->filter(fn (array $r) => $r['due'] > 0)->sortByDesc('due')->values();

        return ['sum' => (int) $rows->sum('due'), 'count' => $rows->count(), 'orders' => $rows->take($limit)->all()];
    }

    /** Income of the sewing by day and by item, from sales and returns that stand. @return list<array{day: string, item: string, paisa: int}> */
    public static function income(Business $business, string $from, string $to): array
    {
        $bills = TailorBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('voucher_id')->select('voucher_id');
        $papers = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Voucher::POSTED)->whereBetween('voucher_date', [$from, $to])
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('voucher_type', 'sale')->whereIn('id', $bills))->orWhere(fn ($r) => $r->where('voucher_type', 'sale_return')->whereIn('ref_voucher_id', clone $bills)))->get(['id', 'voucher_type', 'voucher_date'])->keyBy(fn (Voucher $v) => (string) $v->getKey());

        return VoucherLine::query()->withoutGlobalScopes()->whereIn('voucher_id', $papers->keys())->where('line_kind', VoucherLine::ITEM)->get(['voucher_id', 'item_id', 'amount_paisa', 'discount_paisa', 'meta'])->map(function (VoucherLine $l) use ($papers) {
            $paper = $papers[(string) $l->voucher_id];
            $vat = (array) (((array) $l->meta)['vat'] ?? []);
            $net = (int) $l->amount_paisa - (int) $l->discount_paisa - (! empty($vat['inclusive']) ? (int) ($vat['vat_paisa'] ?? 0) : 0);

            return ['day' => CarbonImmutable::parse($paper->voucher_date)->toDateString(), 'item' => (string) $l->item_id, 'paisa' => $paper->voucher_type === 'sale' ? $net : -$net];
        })->all();
    }

    /** @return list<array<string, mixed>> */
    private static function days(Business $business, string $from, string $to): array
    {
        $days = [];
        $add = function (string $day, string $col, int $n) use (&$days) {
            $days[$day][$col] = ($days[$day][$col] ?? 0) + $n;
        };

        foreach (self::taken($business, $from, $to)->groupBy('taken_on')->selectRaw('taken_on::text as day, count(distinct tailor_orders.id) as orders, sum(l.pieces) as pieces')->get() as $r) {
            $add($r->day, 'orders', (int) $r->orders);
            $add($r->day, 'pieces', (int) $r->pieces);
        }

        foreach (self::given($business, $from, $to)->groupByRaw('1')->selectRaw("(p.given_at AT TIME ZONE 'Asia/Dhaka')::date::text as day, count(*) as n")->get() as $r) {
            $add($r->day, 'given', (int) $r->n);
        }

        foreach (self::income($business, $from, $to) as $r) {
            $add($r['day'], 'income', $r['paisa']);
        }

        foreach (DB::table('vouchers')->where('business_id', $business->getKey())->where('voucher_type', 'collection')->where('status', Voucher::POSTED)->whereRaw("meta->>'tailor_order_id' IS NOT NULL")->whereBetween('voucher_date', [$from, $to])->groupBy('voucher_date')->selectRaw('voucher_date::text as day, sum(total_paisa) as paisa')->get() as $r) {
            $add($r->day, 'money', (int) $r->paisa);
        }

        ksort($days);

        return array_values(array_map(fn (string $day) => ['name' => Display::date(CarbonImmutable::parse($day))] + $days[$day] + array_fill_keys(self::COLS['day'], 0), array_keys($days)));
    }

    /** @return list<array<string, mixed>> */
    private static function garments(Business $business, string $from, string $to): array
    {
        $all = TailorGarment::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderBy('sort')->orderBy('name_bn')->get();
        $taken = self::taken($business, $from, $to)->groupBy('l.garment_id')->selectRaw('l.garment_id, sum(l.pieces) as n')->pluck('n', 'garment_id');
        $given = self::given($business, $from, $to)->groupBy('l.garment_id')->selectRaw('l.garment_id, count(*) as n')->pluck('n', 'garment_id');
        $income = collect(self::income($business, $from, $to))->groupBy('item')->map(fn (Collection $r) => (int) $r->sum('paisa'));
        $rows = [];

        foreach ($all as $g) {
            $row = ['name' => $g->label(), 'pieces' => (int) ($taken[$g->getKey()] ?? 0), 'given' => (int) ($given[$g->getKey()] ?? 0), 'income' => (int) ($income->pull((string) $g->item_id) ?? 0)];
            array_sum([$row['pieces'], $row['given'], abs($row['income'])]) > 0 && $rows[] = $row;
        }

        // Urgent charges and work on orders that were called off.
        if ($income->sum() !== 0) {
            $rows[] = ['name' => (string) __('tailor_orders.report.other'), 'pieces' => 0, 'given' => 0, 'income' => (int) $income->sum()];
        }

        return $rows;
    }

    /** Orders taken in these days, by where they are now. @return list<array<string, mixed>> */
    private static function states(Business $business, string $from, string $to): array
    {
        $found = DB::table('tailor_orders')->where('business_id', $business->getKey())->whereBetween('taken_on', [$from, $to])->groupBy('state')
            ->selectRaw('state, count(*) as orders, sum((select count(*) from tailor_pieces p where p.order_id = tailor_orders.id)) as pieces, sum(total_paisa) as sewing')->get()->keyBy('state');

        return collect(TailorOrder::STATES)->filter(fn (string $s) => isset($found[$s]))->map(fn (string $s) => ['name' => (string) __('tailor_orders.states.'.$s), 'orders' => (int) $found[$s]->orders, 'pieces' => (int) $found[$s]->pieces, 'sewing' => (int) $found[$s]->sewing])->values()->all();
    }

    private static function taken(Business $business, string $from, string $to): \Illuminate\Database\Query\Builder
    {
        return DB::table('tailor_orders')->join('tailor_order_lines as l', 'l.order_id', '=', 'tailor_orders.id')->where('tailor_orders.business_id', $business->getKey())->where('state', '!=', TailorOrder::CANCELLED)->whereBetween('taken_on', [$from, $to]);
    }

    /** Pieces by the day they were first handed over. */
    private static function given(Business $business, string $from, string $to): \Illuminate\Database\Query\Builder
    {
        return DB::table('tailor_pieces as p')->join('tailor_order_lines as l', 'l.id', '=', 'p.line_id')->where('p.business_id', $business->getKey())->whereRaw("(p.given_at AT TIME ZONE 'Asia/Dhaka')::date BETWEEN ? AND ?", [$from, $to]);
    }
}
