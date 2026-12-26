<?php

namespace App\Modules\UsedPhones\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * M63.04 What used phones cost and brought, read from the vouchers: bought for
 * (the stock), put into it (ordinary expenses with meta used_phone, which do
 * not raise the cost of the stock), sold for (after discount, returns and
 * without VAT), and what is left. Added by hand (batch 38).
 */
final class UsedFigures
{
    public const REPORT = 'commerce.phone_shop.used_phones';

    public const BY = ['month', 'phone'];

    private const COLS = ['sold', 'paisa', 'cost', 'extra', 'profit'];

    /** A new battery, polish ...: an ordinary expense beside the phone. @param array<string, mixed> $data what, paisa, account_id, form_key @throws PhoneShopException and those of Vouchers */
    public static function spend(Business $b, UsedPhone $phone, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($b, $phone, $data, $userId) {
            UsedBook::lock($b);
            $again = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('client_uuid', strtolower((string) $data['form_key']))->first();

            if ($again !== null) {
                return $again;
            }

            $phone->isUndone() && throw new PhoneShopException('used_phones.undone_already');
            $heading = Headings::firstOf($b, ['5160', '5290'], []) ?? throw new PhoneShopException('used_phones.heading');
            $voucher = CategoryVouchers::record($b, 'expense', [
                'voucher_date' => UsedBook::today(), 'used_phone' => (string) $phone->getKey(), 'client_uuid' => strtolower((string) $data['form_key']), 'notes' => $phone->label().': '.$data['what'],
                'lines' => [['account_id' => $heading, 'amount_paisa' => (int) $data['paisa'], 'description' => mb_substr((string) $data['what'], 0, 200)]], 'payments' => [['account_id' => (string) $data['account_id'], 'amount_paisa' => (int) $data['paisa']]],
            ], $userId);
            Audit::record('commerce.phone_shop.used.cost', $phone, summary: (string) __('used_phones.audit.cost', ['name' => $phone->label()], 'bn'), meta: ['voucher_id' => (string) $voucher->getKey()], business: $b);

            return $voucher;
        });
    }

    /** Expenses written to one phone. @return Collection<int, Voucher> */
    public static function spent(Business $b, UsedPhone $phone): Collection
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'expense')->where('status', Voucher::POSTED)->whereRaw("meta->>'used_phone' = ?", [(string) $phone->getKey()])->orderBy('voucher_date')->orderBy('created_at')->get();
    }

    /**
     * Phone id => figures in paisa. state: here, sold, undone, out (went back
     * or is gone); days: how long it has stood, or stood until it was sold.
     *
     * @param  iterable<UsedPhone>  $phones
     * @return array<string, array{state: string, days: int, cost: int, extra: int, paisa: int, profit: ?int, sold_on: ?string, sale_id: ?string}>
     */
    public static function of(Business $b, iterable $phones): array
    {
        $phones = UsedPhone::make()->newCollection(collect($phones)->all());
        $items = $phones->pluck('item_id')->map(fn ($id) => (string) $id)->all();

        if ($items === []) {
            return [];
        }

        $here = DB::table('stock_balances')->whereIn('item_id', $items)->groupBy('item_id')->selectRaw('item_id, sum(qty_base) as n')->pluck('n', 'item_id');
        $cost = DB::table('stock_movements as m')->join('used_phones as p', 'p.item_id', '=', 'm.item_id')->whereIn('m.item_id', $items)->where('m.movement_type', 'purchase_in')->whereRaw('m.source_id = p.voucher_id::text')->whereNull('m.reverses_movement_id')->groupBy('m.item_id')->selectRaw('m.item_id, sum(m.total_cost_paisa) as paisa')->pluck('paisa', 'item_id');
        $sold = self::lines($b)->whereIn('l.item_id', $items)->orderBy('v.voucher_date')->orderBy('v.created_at')->get(['l.item_id', 'v.id', 'v.voucher_type', 'v.voucher_date', DB::raw(self::NET.' as paisa'), 'l.qty_base'])->groupBy('item_id');
        $gone = self::costs($b)->whereIn('m.item_id', $items)->groupBy('m.item_id')->selectRaw('m.item_id, -sum(m.total_cost_paisa) as paisa')->pluck('paisa', 'item_id');
        $extra = self::extras($b)->whereIn('p.id', $phones->modelKeys())->groupBy('p.id')->selectRaw('p.id, sum(v.total_paisa) as paisa')->pluck('paisa', 'id');
        $today = CarbonImmutable::parse(UsedBook::today());
        $out = [];

        foreach ($phones as $phone) {
            $item = (string) $phone->item_id;
            $rows = $sold[$item] ?? collect();
            $net = $rows->sum(fn ($r) => (float) $r->qty_base * ($r->voucher_type === 'sale' ? 1 : -1));
            $last = $rows->where('voucher_type', 'sale')->last();
            $state = $phone->isUndone() ? 'undone' : ((float) ($here[$item] ?? 0) > 0 ? 'here' : ($net > 0 ? 'sold' : 'out'));
            $paisa = (int) $rows->sum(fn ($r) => (int) $r->paisa * ($r->voucher_type === 'sale' ? 1 : -1));
            $more = (int) ($extra[(string) $phone->getKey()] ?? 0);
            $day = $state === 'sold' ? CarbonImmutable::parse($last->voucher_date)->toDateString() : null;
            $out[(string) $phone->getKey()] = [
                'state' => $state, 'days' => max(0, (int) CarbonImmutable::parse($phone->bought_on->toDateString())->diffInDays($day === null ? $today : CarbonImmutable::parse($day))), 'cost' => (int) ($cost[$item] ?? 0), 'extra' => $more, 'paisa' => $paisa,
                'profit' => $state === 'sold' ? $paisa - (int) ($gone[$item] ?? 0) - $more : null, 'sold_on' => $day, 'sale_id' => $state === 'sold' ? (string) $last->id : null,
            ];
        }

        return $out;
    }

    /** Phones in the shop now: how many and what they cost. @return array{n: int, paisa: int} */
    public static function stock(Business $b): array
    {
        $row = DB::table('used_phones as p')->join('item_costs as c', 'c.item_id', '=', 'p.item_id')->where('p.business_id', $b->getKey())->where('c.qty_on_hand', '>', 0)->selectRaw('count(*) as n, coalesce(sum(c.value_paisa), 0) as paisa')->first();

        return ['n' => (int) $row->n, 'paisa' => (int) $row->paisa];
    }

    /**
     * Sold and earned in a time, by month or by phone. A return counts on its
     * own day, a cost on the day it was paid, so the sums are those of the books.
     *
     * @return array{rows: list<array<string, mixed>>, sums: array<string, int>}
     */
    public static function report(Business $b, ReportPeriod $p, string $by): array
    {
        $days = [$p->from->toDateString(), $p->to->toDateString()];
        $key = $by === 'month' ? "to_char(%s, 'YYYY-MM')" : 'p.id::text';
        $rows = [];
        $add = function (iterable $found, array $cols) use (&$rows) {
            foreach ($found as $r) {
                $rows[$r->k] ??= array_fill_keys(self::COLS, 0);

                foreach ($cols as $col) {
                    $rows[$r->k][$col] += (int) $r->{$col};
                }
            }
        };
        $sign = "(case when v.voucher_type = 'sale' then 1 else -1 end)";
        $add(self::lines($b)->whereBetween('v.voucher_date', $days)->groupBy('k')->selectRaw(sprintf($key, 'v.voucher_date').' as k, sum(l.qty_base * '.$sign.') as sold, sum('.self::NET.' * '.$sign.') as paisa')->get(), ['sold', 'paisa']);
        $add(self::costs($b)->whereBetween('v.voucher_date', $days)->groupBy('k')->selectRaw(sprintf($key, 'v.voucher_date').' as k, -sum(m.total_cost_paisa) as cost')->get(), ['cost']);
        $add(self::extras($b)->whereBetween('v.voucher_date', $days)->groupBy('k')->selectRaw(sprintf($key, 'v.voucher_date').' as k, sum(v.total_paisa) as extra')->get(), ['extra']);
        $names = $by === 'phone' ? UsedBook::query($b)->whereIn('id', array_keys($rows))->with('unit')->get()->keyBy(fn (UsedPhone $u) => (string) $u->getKey()) : collect();
        $by === 'month' ? ksort($rows) : uasort($rows, fn ($a, $c) => $c['paisa'] <=> $a['paisa']);
        $out = [];

        foreach ($rows as $k => $row) {
            $row['profit'] = $row['paisa'] - $row['cost'] - $row['extra'];
            $out[] = ['name' => $by === 'month' ? Display::digits(substr((string) $k, 5).'/'.substr((string) $k, 0, 4)) : trim($names[$k]->label().' '.$names[$k]->lastFour())] + $row;
        }

        return ['rows' => $out, 'sums' => array_combine(self::COLS, array_map(fn (string $c) => (int) array_sum(array_column($out, $c)), self::COLS))];
    }

    /** @return list<array<string, mixed>> */
    public static function columns(string $by): array
    {
        return [['key' => 'name', 'label' => (string) __('used_phones.report.by.'.$by)], ...array_map(fn (string $c) => ['key' => $c, 'label' => (string) __('used_phones.report.cols.'.$c), 'numeric' => true, 'align' => 'right'], self::COLS)];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    public static function cells(array $row): array
    {
        $out = isset($row['name']) ? ['name' => $row['name']] : [];

        foreach (self::COLS as $c) {
            $out[$c] = $c === 'sold' ? Display::number($row[$c]) : Money::show((int) $row[$c]);
        }

        return $out;
    }

    /** @param array{rows: list<array<string, mixed>>, sums: array<string, int>} $report */
    public static function respond(Business $b, User $user, array $entry, ReportPeriod $p, string $by, array $report, string $format): Response
    {
        return ReportExport::respond($b, $user, $entry, $p, self::columns($by), array_map(self::cells(...), $report['rows']), $report['rows'] === [] ? null : ['name' => __('reports.total')] + self::cells($report['sums']), $format, true, [(string) __('used_phones.report.by_word') => (string) __('used_phones.report.by.'.$by)]);
    }

    /** What a line of a sale brought: after discount, without the VAT inside. */
    private const NET = "(l.amount_paisa - coalesce(l.discount_paisa, 0) - (case when coalesce((l.meta->'vat'->>'inclusive')::boolean, false) then coalesce((l.meta->'vat'->>'vat_paisa')::bigint, 0) else 0 end))";

    private static function lines(Business $b): Builder
    {
        return DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('used_phones as p', 'p.item_id', '=', 'l.item_id')->where('p.business_id', $b->getKey())->where('v.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', ['sale', 'sale_return'])->where('l.line_kind', 'item');
    }

    /** Stock that left with sales and came back with returns. */
    private static function costs(Business $b): Builder
    {
        return DB::table('stock_movements as m')->join('used_phones as p', 'p.item_id', '=', 'm.item_id')->join('vouchers as v', DB::raw('v.id::text'), '=', 'm.source_id')->where('p.business_id', $b->getKey())->where('m.business_id', $b->getKey())->where('v.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->whereIn('v.voucher_type', ['sale', 'sale_return']);
    }

    private static function extras(Business $b): Builder
    {
        return DB::table('vouchers as v')->join('used_phones as p', DB::raw('p.id::text'), '=', DB::raw("v.meta->>'used_phone'"))->where('v.business_id', $b->getKey())->where('p.business_id', $b->getKey())->where('v.status', Voucher::POSTED)->where('v.voucher_type', 'expense');
    }
}
