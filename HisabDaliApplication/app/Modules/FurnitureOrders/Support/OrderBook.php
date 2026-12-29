<?php

namespace App\Modules\FurnitureOrders\Support;

use App\Models\Business;
use App\Modules\FurnitureOrders\Models\FurnitureOrder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\WorkWages\Support\Entries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M71.01 The lists of quotes and orders, who owes, and what an order cost.
 * Costs are read from the ledger by the operation of the order: goods used
 * (furniture_use), wages that were reckoned (furniture_wage) and every other
 * cost that names it; wages that are written but not reckoned stand beside
 * them (WorkWages). Nothing is stored and nothing written here. Added by hand
 * (batch 42).
 */
final class OrderBook
{
    public const TABS = ['open', 'late', 'ordered', 'making', 'delivered', 'owe', 'cancelled'];

    public const QUOTE_TABS = ['open', 'old', 'answered'];

    /** @return Builder<FurnitureOrder> */
    public static function orders(Business $business, string $tab): Builder
    {
        $query = FurnitureOrders::query($business);

        return match ($tab) {
            'late' => FurnitureOrders::late($business)->orderBy('ready_on'),
            'ordered', 'making' => $query->where('state', $tab)->orderByRaw('ready_on nulls last'),
            'delivered' => $query->where('state', FurnitureOrder::DELIVERED)->orderByDesc('delivered_on'),
            'owe' => $query->whereIn('id', self::owing($business)->keys()->all())->orderBy('billed_on'),
            // A quote that was not taken stands with the quotes.
            'cancelled' => $query->where('state', FurnitureOrder::CANCELLED)->whereNotNull('ordered_on')->orderByDesc('cancelled_at'),
            default => $query->whereIn('state', FurnitureOrder::OPEN)->orderByRaw('ready_on nulls last'),
        };
    }

    /** Quotes without an answer, those whose last day is over, and those that were taken or not. @return Builder<FurnitureOrder> */
    public static function quotes(Business $business, string $tab): Builder
    {
        $query = FurnitureOrders::query($business)->whereNotNull('quoted_on');
        $today = FurnitureOrder::today();

        return match ($tab) {
            'old' => $query->where('state', FurnitureOrder::QUOTE)->where('valid_until', '<', $today)->orderByDesc('valid_until'),
            'answered' => $query->where('state', '!=', FurnitureOrder::QUOTE)->orderByDesc('updated_at'),
            default => $query->where('state', FurnitureOrder::QUOTE)->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $today))->orderByDesc('created_at'),
        };
    }

    /** Ready and not taken yet, the longest first. @return Builder<FurnitureOrder> */
    public static function ready(Business $business): Builder
    {
        return FurnitureOrders::query($business)->where('state', FurnitureOrder::READY)->orderBy('finished_on');
    }

    /**
     * Orders whose bill is not paid whole, or with money that came free (called off, goods taken back, or more was paid): figures by order id.
     * Before the bill an advance is no debt of anybody and is not here.
     *
     * @return Collection<string, array<string, int>>
     */
    public static function owing(Business $business): Collection
    {
        // Only customers whose account is not even can owe something, or who have more than one order: what is owed for one and the advance for another can come out even.
        $uneven = array_keys(array_filter(SalesBook::receivables((string) $business->getKey()), fn (int $paisa) => $paisa !== 0));
        $many = FurnitureOrders::query($business)->whereNotNull('ordered_on')->groupBy('party_id')->havingRaw('count(*) > 1')->select('party_id')->toBase();
        $orders = FurnitureOrders::query($business)->where(fn ($q) => $q->whereNotNull('billed_on')->orWhere('state', FurnitureOrder::CANCELLED))->whereNotNull('ordered_on')
            ->where(fn ($q) => $q->whereIn('party_id', $uneven)->orWhereIn('party_id', $many))->get();

        return collect(FurnitureMoney::figuresOf($business, $orders))->filter(fn (array $m) => $m['due'] > 0 || $m['over'] > 0);
    }

    /** What all these orders have on the accounts of their customers (1100): what is owed on their bills less advances and money that is free. @param iterable<FurnitureOrder> $orders */
    public static function onAccounts(Business $business, iterable $orders): int
    {
        return array_sum(array_map(fn (array $m) => $m['billed'] - $m['paid'], FurnitureMoney::figuresOf($business, $orders)));
    }

    /**
     * What orders brought and cost, from the ledger. price = the income of the bill (and money kept of one that was called off), before the bill what was agreed without VAT.
     *
     * @param  iterable<FurnitureOrder>  $orders
     * @return array<string, array{price: int, goods: int, wages: int, open: int, unrated: int, others: int, cost: int, left: int, final: bool}> paisa by order id; open = wages that are not reckoned yet, unrated = pieces of work without a rate
     */
    public static function results(Business $business, iterable $orders): array
    {
        $orders = collect($orders)->keyBy(fn (FurnitureOrder $o) => (string) $o->getKey());
        $ids = $orders->keys()->all();

        if ($ids === []) {
            return [];
        }

        $out = array_fill_keys($ids, ['price' => 0, 'goods' => 0, 'wages' => 0, 'open' => 0, 'unrated' => 0, 'others' => 0, 'cost' => 0, 'left' => 0, 'final' => false]);
        $lines = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $business->getKey())->where('l.is_closing', false)->whereIn('l.operation_id', $ids)->whereIn('a.account_type', ['income', 'expense'])
            ->groupBy('l.operation_id', 'a.account_type', 'v.voucher_type')->selectRaw('l.operation_id::text as op, a.account_type as kind, v.voucher_type as type, coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as paisa')->get();

        foreach ($lines as $l) {
            $where = match (true) {
                $l->kind === 'income' => 'price', $l->type === 'furniture_use' => 'goods', $l->type === 'furniture_wage' => 'wages', default => 'others'
            };
            $out[$l->op][$where] += $where === 'price' ? -(int) $l->paisa : (int) $l->paisa;
        }

        $money = FurnitureMoney::figuresOf($business, $orders->filter(fn (FurnitureOrder $o) => ! $o->isBilled() && $o->isOpen()));
        $work = class_exists(Entries::class) ? Entries::byOperation($business, $ids) : [];

        foreach ($out as $id => &$row) {
            isset($money[$id]) && $row['price'] += $money[$id]['total'] - $money[$id]['vat'];
            $row['open'] = (int) ($work[$id]['open'] ?? 0);
            $row['unrated'] = (int) ($work[$id]['unrated'] ?? 0);
            $row['cost'] = $row['goods'] + $row['wages'] + $row['open'] + $row['others'];
            $row['left'] = $row['price'] - $row['cost'];
            $row['final'] = $orders[$id]->state === FurnitureOrder::DELIVERED && $row['open'] === 0 && $row['unrated'] === 0;
        }

        return $out;
    }
}
