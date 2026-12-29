<?php

namespace App\Modules\BakeOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\BakeOrders\Models\BakeOrderMove;
use App\Modules\BuyerAdvances\Support\AdvanceBackType;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Quotations\Models\QuotationLink;
use App\Modules\Quotations\Support\QuotationInvoicer;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SchoolOrders\Support\SchoolDues;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Collection;

/**
 * M67.03 The money of an order for an event. What is taken is the ordinary
 * advance of the order (a collection that is set against its bills and nothing
 * else); once all is billed, an ordinary collection for these bills, linked
 * to the order as well. What is
 * over when an order is called off goes back (KF advance_back) or is kept as
 * an income (4090), and is marked on the collection it came from, as
 * TailorOrders does it. Nothing is kept here: OrderBook::figures() reads the
 * papers. BakeOrderKeeper sees to papers that are taken back. collect, settle
 * and loosen serve any PartOrder (batch 42). Added by hand (batch 40).
 */
final class OrderMoney
{
    /** Heading of money that was kept when an order was called off. */
    public const KEPT = '4090';

    /** Money on one of the money accounts, as the sales services take it. @return array{account_id: string, amount: string} */
    public static function to(Business $b, ?string $accountId, int $paisa): array
    {
        return ['account_id' => (string) ($accountId ?: SalesBook::cashAccountId($b)), 'amount' => Money::toTaka($paisa)];
    }

    /** Money for an order, at any time. $data: form_key, day, paid (taka), account_id. @param array<string, mixed> $data @throws BakeOrderException amount, paid_over; SalesException */
    public static function take(Business $b, BakeOrder $order, array $data, string $userId): BakeOrderMove
    {
        return BakeOrders::once($b, $order, BakeOrderMove::MONEY, (string) $data['form_key'], $userId, fn (BakeOrder $row) => self::collect($b, $row, Money::toPaisa((string) ($data['paid'] ?: '0')), $data['account_id'] ?? null, (string) $data['day'], $userId));
    }

    /** Inside a transaction that holds the order. @throws BakeOrderException amount, paid_over */
    public static function collect(Business $b, PartOrder $row, int $paisa, ?string $accountId, string $day, string $userId): Voucher
    {
        $of = OrderBook::figures($b, collect([$row]))[(string) $row->getKey()];
        $paisa <= 0 && throw new BakeOrderException('amount', [], 'paid');
        $paisa > $of['due'] && throw new BakeOrderException('paid_over', ['sum' => Money::show($of['due'])], 'paid');

        if (! $row->isOff() && $row->quotation->canTakeAdvance()) {
            return QuotationInvoicer::advance($b, $row->quotation, ['voucher_date' => $day, 'payments' => [self::to($b, $accountId, $paisa)]], $userId);
        }

        $to = [];
        $left = $paisa;

        foreach ($of['bills'] as $bill) {
            $sum = min($left, $bill['open']);
            $sum > 0 && $to[$bill['id']] = Money::toTaka($sum);
            $left -= max(0, $sum);
        }

        $voucher = SalesService::createCollection($b, ['party_id' => (string) $row->quotation->party_id, 'voucher_date' => $day, 'payments' => [self::to($b, $accountId, $paisa)], 'allocations' => $to, 'notes' => __('quotations.advance.note', ['order' => $row->quotation->order_number], 'bn'),
            'meta' => ['sales_order_id' => (string) $row->quotation_id, 'sales_order_number' => (string) $row->quotation->order_number]], $userId);
        // It stays money of this order when goods come back or the bill is taken back and written anew (batch 42).
        (new QuotationLink)->forceFill(['business_id' => $b->getKey(), 'quotation_id' => $row->quotation_id, 'kind' => QuotationLink::ADVANCE, 'voucher_id' => $voucher->getKey(), 'amount_paisa' => (int) $voucher->total_paisa, 'lines' => [], 'created_by' => $userId])->save();

        return $voucher;
    }

    /** What is over of an order that is called off, now or later. $data: form_key, back, keep (taka), account_id. @param array<string, mixed> $data @throws BakeOrderException amount, back_over */
    public static function settleLater(Business $b, BakeOrder $order, array $data, string $userId): void
    {
        BakeOrders::once($b, $order, BakeOrderMove::MONEY, (string) $data['form_key'], $userId, function (BakeOrder $row) use ($b, $data, $userId) {
            (float) ($data['back'] ?? 0) + (float) ($data['keep'] ?? 0) <= 0 && throw new BakeOrderException('amount', [], 'back');
            self::settle($b, $row, $data, $userId);

            return null;
        });
    }

    /** Inside a transaction that holds the order. @param array<string, mixed> $data @throws BakeOrderException back_over */
    public static function settle(Business $b, PartOrder $row, array $data, string $userId): void
    {
        $back = filled($data['back'] ?? null) ? Money::toPaisa((string) $data['back']) : 0;
        $keep = filled($data['keep'] ?? null) ? Money::toPaisa((string) $data['keep']) : 0;

        if ($back + $keep <= 0) {
            return;
        }

        $row->load('quotation');
        self::loosen($b, $row);
        QuotationInvoicer::applyAdvances($row->quotation);
        $over = OrderBook::figures($b, collect([$row]))[(string) $row->getKey()]['over'];
        $back + $keep > $over && throw new BakeOrderException('back_over', ['sum' => Money::show($over)], 'back');
        [$today, $party, $number] = [OrderSettings::today(), (string) $row->quotation->party_id, $row->number()];

        // Money goes back: what stood ahead on the account of the customer is less.
        $back > 0 && self::spend($b, $row, $back, 'back', fn () => Vouchers::create($b, 'advance_back', ['voucher_date' => $today, 'party_id' => $party, 'notes' => __($row->words().'.papers.back', ['number' => $number], 'bn'), 'meta' => [$row->auditType().'_id' => (string) $row->getKey()]],
            [['line_kind' => 'account', 'account_id' => SalesBook::accountId((string) $b->getKey(), AdvanceBackType::DUE), 'amount_paisa' => $back], ...SaleBuilder::moneyLines($b, [self::to($b, $data['account_id'] ?? null, $back)], 'account_id')], $userId));
        // An income the customer "owes": it takes the advance on the account, no money moves.
        $keep > 0 && self::spend($b, $row, $keep, 'kept', fn () => CategoryVouchers::record($b, 'income', ['voucher_date' => $today, 'party_id' => $party, 'notes' => __($row->words().'.papers.kept', ['number' => $number], 'bn'),
            'lines' => [['account_id' => SalesBook::accountId((string) $b->getKey(), self::KEPT), 'amount_paisa' => $keep, 'description' => __($row->words().'.papers.kept_line', [], 'bn')]]], $userId));
    }

    /** Goods came back of a bill that was paid out of the advance: what is set against it beyond its worth is free for the rest of the order, or to be given back. Inside a transaction that holds the order. */
    public static function loosen(Business $b, PartOrder $row): void
    {
        $over = self::overOf($b, $row);

        foreach ($over === [] ? [] : self::advances($row) as $paid) {
            $meta = (array) $paid->meta;
            $rows = [];

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $off = empty($a['bake_done']) ? min((int) ($a['amount_paisa'] ?? 0), $over[(string) ($a['voucher_id'] ?? '')] ?? 0) : 0;
                $off > 0 && $over[(string) $a['voucher_id']] -= $off;
                (int) ($a['amount_paisa'] ?? 0) - $off > 0 && $rows[] = ['amount_paisa' => (int) $a['amount_paisa'] - $off] + $a;
            }

            $rows == array_values((array) ($meta['allocations'] ?? [])) || $paid->forceFill(['meta' => ['allocations' => $rows] + $meta])->save();
        }
    }

    // ------------------------------------------------------------------ steps

    /** Money that was taken for the order and stands, the oldest first, locked. @return Collection<int, Voucher> */
    private static function advances(PartOrder $row): Collection
    {
        $ids = QuotationLink::query()->withoutGlobalScope('business')->where('quotation_id', $row->quotation_id)->where('kind', QuotationLink::ADVANCE)->pluck('voucher_id');

        return Voucher::query()->withoutGlobalScope('business')->whereIn('id', $ids)->where('status', Voucher::POSTED)->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();
    }

    /** @param Closure(): Voucher $paper */
    private static function spend(Business $b, PartOrder $row, int $paisa, string $how, Closure $paper): void
    {
        $voucher = $paper();
        $left = $paisa;

        $advances = self::advances($row);
        // What was set against a bill that was taken back since is free again, also when no new bill was made (batch 42).
        $gone = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $advances->flatMap(fn (Voucher $v) => array_column((array) data_get($v->meta, 'allocations', []), 'voucher_id'))->unique()->values())->where('status', '<>', Voucher::POSTED)->pluck('id')->map(strval(...))->all();

        foreach ($advances as $paid) {
            $meta = (array) $paid->meta;
            $set = array_values(array_filter((array) ($meta['allocations'] ?? []), fn ($a) => ! in_array((string) ($a['voucher_id'] ?? ''), $gone, true)));
            $take = min($left, (int) $paid->total_paisa - (int) array_sum(array_column($set, 'amount_paisa')));

            if ($take > 0) {
                $meta['allocations'] = [...$set, ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $take, 'bake_done' => $how]];
                $paid->forceFill(['meta' => $meta])->save();
                $left -= $take;
            }
        }

        $left > 0 && $left = self::spendOther($b, $row, $left, $how, $voucher);
        $left > 0 && throw new BakeOrderException('back_over', ['sum' => Money::show($paisa - $left)], 'back');
        Audit::record($row->auditKey().'.'.$how, $row, summary: (string) __($row->words().'.audit.'.$how, ['number' => $row->number(), 'sum' => Money::toTaka($paisa)], 'bn'), business: $b);
    }

    /** Goods came back of a bill that was paid by an ordinary collection (after all was billed, or on the common page): what is set against the bill beyond its worth goes to the paper instead. @return int what could not be found (batch 42) */
    private static function spendOther(Business $b, PartOrder $row, int $left, string $how, Voucher $voucher): int
    {
        $bills = QuotationLink::query()->withoutGlobalScope('business')->where('quotation_id', $row->quotation_id)->where('kind', QuotationLink::INVOICE)->pluck('voucher_id')->map(strval(...))->flip()->all();
        $over = array_intersect_key(self::overOf($b, $row), $bills);

        if ($over === []) {
            return $left;
        }

        $paid = Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $row->quotation->party_id)->where('voucher_type', 'collection')->where('status', Voucher::POSTED)
            ->where(function ($q) use ($over) {
                foreach (array_keys($over) as $id) {
                    $q->orWhereRaw("meta->'allocations' @> ?::jsonb", [json_encode([['voucher_id' => $id]])]);
                }
            })->orderByDesc('created_at')->orderByDesc('id')->lockForUpdate()->get();

        foreach ($paid as $one) {
            [$meta, $rows, $took] = [(array) $one->meta, [], 0];

            foreach ((array) ($meta['allocations'] ?? []) as $a) {
                $off = empty($a['bake_done']) ? min($left, (int) ($a['amount_paisa'] ?? 0), $over[(string) ($a['voucher_id'] ?? '')] ?? 0) : 0;
                $off > 0 && $over[(string) $a['voucher_id']] -= $off;
                $left -= $off;
                $took += $off;
                (int) ($a['amount_paisa'] ?? 0) - $off > 0 && $rows[] = ['amount_paisa' => (int) $a['amount_paisa'] - $off] + $a;
            }

            $took > 0 && $one->forceFill(['meta' => ['allocations' => [...$rows, ['voucher_id' => (string) $voucher->getKey(), 'number' => (string) $voucher->number, 'amount_paisa' => $took, 'bake_done' => $how]]] + $meta])->save();
        }

        return $left;
    }

    /** Bills of the buyer with more set against them than they are worth now. @return array<string, int> bill id => paisa */
    private static function overOf(Business $b, PartOrder $row): array
    {
        $over = [];

        foreach (SchoolDues::open($b, [(string) $row->quotation->party_id], true)[(string) $row->quotation->party_id] as $bill) {
            $bill['open'] < 0 && $over[(string) $bill['voucher_id']] = -$bill['open'];
        }

        return $over;
    }
}
