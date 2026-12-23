<?php

namespace App\Modules\CommerceReports\Support;

use App\Modules\Commission\Models\SellerLedgerEntry as Entry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M23.05 Commission, VAT on it and tax at source from the sellers' accounts
 * with HisabDali, by the day they were written there. What came back is taken
 * off, payments are not counted: the same lines the invoices (M18.12) are
 * made of, so a month here and its invoices can be laid side by side. Added
 * by hand (batch 16); reads only.
 */
final class CommissionFigures
{
    /** Money that came in, never commission. "offset" is dues kept out of a payout (M18.06). */
    private const PAID = [...Entry::PAYMENTS, 'offset'];

    /** The kinds of each column. */
    private const COLUMNS = [
        'commission' => [Entry::COMMISSION, Entry::COMMISSION_BACK],
        'vat' => [Entry::VAT, Entry::VAT_BACK],
        'tax' => [Entry::TAX, Entry::TAX_BACK],
        // Batch 23: fees of services (M81.14).
        'fees' => Entry::FEES,
        'other' => [Entry::ADJUSTMENT],
    ];

    public const MONEY = ['commission', 'vat', 'tax', 'fees', 'other', 'total', 'invoiced', 'not_invoiced'];

    /** @param array{seller?: ?string, district?: ?string, category?: ?string} $f a district or a category leaves out what has no order */
    public static function entries(CarbonImmutable $from, CarbonImmutable $to, array $f): Builder
    {
        return DB::table('seller_ledger_entries as e')->whereNotIn('e.kind', array_unique(self::PAID))
            ->whereBetween('e.entry_on', [$from->toDateString(), $to->toDateString()])
            ->leftJoin('commission_invoice_lines as il', 'il.seller_ledger_entry_id', '=', 'e.id')->leftJoin('commission_invoices as i', 'i.id', '=', 'il.commission_invoice_id')
            ->when($f['seller'] ?? null, fn (Builder $q, string $v) => $q->where('e.business_id', $v))
            ->when(($f['district'] ?? null) || ($f['category'] ?? null), fn (Builder $q) => $q->whereExists(fn (Builder $o) => OrderFigures::only(
                $o->from('seller_orders as o')->whereColumn('o.id', 'e.seller_order_id'), ['district' => $f['district'] ?? null, 'category' => $f['category'] ?? null])));
    }

    /**
     * @param  string  $by  day, month, seller or order
     * @return list<array<string, mixed>> key, number (of the order), invoices and the money, paisa
     */
    public static function grouped(Builder $entries, string $by): array
    {
        $key = match ($by) {
            'day' => 'e.entry_on::text',
            'month' => "to_char(e.entry_on, 'YYYY-MM')",
            'seller' => 'e.business_id::text',
            'order' => "coalesce(e.seller_order_id::text, '')",
        };

        return (clone $entries)->leftJoin('seller_orders as so', 'so.id', '=', 'e.seller_order_id')
            ->selectRaw($key.' as key, max(so.number) as number, min(e.entry_on)::text as day, min(e.entry_no) as first, '
                ."coalesce(string_agg(distinct i.number, ', '), '') as invoices, ".self::sums())
            ->groupByRaw($key)->get()->map(fn (object $r) => ['key' => (string) $r->key, 'number' => $r->number, 'day' => (string) $r->day, 'first' => (int) $r->first, 'invoices' => (string) $r->invoices] + self::money($r))->all();
    }

    /** @return array<string, int> */
    public static function total(Builder $entries): array
    {
        return self::money((clone $entries)->selectRaw(self::sums())->first());
    }

    /** Line by line, the newest first. @return list<object> */
    public static function each(Builder $entries): array
    {
        return (clone $entries)->leftJoin('seller_orders as so', 'so.id', '=', 'e.seller_order_id')->leftJoin('order_returns as r', 'r.id', '=', 'e.order_return_id')
            ->orderByDesc('e.entry_no')->get(['e.id', 'e.entry_on', 'e.kind', 'e.amount_paisa', 'e.base_paisa', 'e.rate_bp', 'e.note', 'e.seller_order_id', 'so.number', 'r.number as return_number', 'i.number as invoice'])->all();
    }

    /**
     * Invoices with a line in this time whose total is not the sum of their own lines. Always none; the page says so.
     *
     * @return array{count: int, wrong: list<string>} how many were looked at
     */
    public static function check(Builder $entries): array
    {
        $ids = (clone $entries)->whereNotNull('i.id')->distinct()->pluck('i.id');
        $sums = DB::table('commission_invoice_lines as l')->join('seller_ledger_entries as e', 'e.id', '=', 'l.seller_ledger_entry_id')->whereIn('l.commission_invoice_id', $ids)
            ->groupBy('l.commission_invoice_id')->selectRaw('l.commission_invoice_id as id, sum(e.amount_paisa) as paisa')->pluck('paisa', 'id');
        $wrong = DB::table('commission_invoices')->whereIn('id', $ids)->orderBy('number')->get(['id', 'number', 'total_paisa'])
            ->filter(fn (object $i) => (int) $i->total_paisa !== (int) ($sums[$i->id] ?? 0))->pluck('number')->all();

        return ['count' => $ids->count(), 'wrong' => array_values($wrong)];
    }

    private static function sums(): string
    {
        $out = [];

        foreach (self::COLUMNS as $as => $kinds) {
            $out[] = "coalesce(sum(e.amount_paisa) filter (where e.kind in ('".implode("','", $kinds)."')), 0) as {$as}";
        }

        return implode(', ', [...$out, 'coalesce(sum(e.amount_paisa), 0) as total', 'coalesce(sum(e.amount_paisa) filter (where i.id is not null), 0) as invoiced', 'coalesce(sum(e.amount_paisa) filter (where i.id is null), 0) as not_invoiced']);
    }

    /** @return array<string, int> */
    private static function money(object $r): array
    {
        return array_map(fn (string $k) => (int) $r->{$k}, array_combine(self::MONEY, self::MONEY));
    }
}
