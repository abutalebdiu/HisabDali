<?php

namespace App\Modules\BakeOrders\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\BakeOrders\Models\BakeOrderMove;
use App\Modules\Ledger\Support\Money;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Support\QuotationInvoicer;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\SiteDeliveries\Support\HireItem;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M67.03 The only writer of orders for events. The order is an ordinary sales
 * order (Quotations::save and ::order) with its advance (QuotationInvoicer::
 * advance); what is handed over is the ordinary bill of the order, and the
 * advance is set against it there. Here the occasion, the day and the hour,
 * the place and the words on the cake hang on it. The row of the order is
 * locked first in every step; one form does its work once. Added by hand
 * (batch 40).
 */
final class BakeOrders
{
    /** @return Builder<BakeOrder> */
    public static function query(Business $b): Builder
    {
        return BakeOrder::query()->withoutGlobalScope('business')->where('bake_orders.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): BakeOrder
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with('quotation.party')->find($id) ?? abort(404);
    }

    /**
     * $data: form_key, party_id or party_name and party_mobile, occasion, needed_on, needed_at, given_how, place, cake_words, packing, note, carry (taka), discount_type (percent|amount), discount_value,
     * paid (taka), account_id, lines: item_id, qty, rate (taka).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BakeOrderException no_lines, goods, party, same_name, paid_over; QuotationException, SalesException
     */
    public static function make(Business $b, array $data, string $userId): BakeOrder
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if (($again = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $again->load('quotation.party');
            }

            $rows = array_values((array) ($data['lines'] ?? []));
            $rows === [] && throw new BakeOrderException('no_lines', [], 'lines');
            $items = Goods::items($b, array_column($rows, 'item_id'));
            $percent = ($data['discount_type'] ?? 'percent') !== 'amount' && (float) ($data['discount_value'] ?? 0) > 0 ? (string) $data['discount_value'] : null;
            $goods = [];

            foreach ($rows as $r) {
                $item = $items->get($r['item_id']) ?? throw new BakeOrderException('goods', [], 'lines');
                $goods[] = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $r['qty'], 'rate' => (string) $r['rate'], 'discount_type' => 'percent', 'discount_value' => $percent];
            }

            // What it costs to take it there is a line of the order; a discount in percent is for the goods.
            if (($data['given_how'] ?? null) === BakeOrder::TAKE && (float) ($data['carry'] ?? 0) > 0) {
                $hire = HireItem::of($b);
                $goods[] = ['item_id' => (string) $hire->getKey(), 'unit_id' => (string) $hire->base_unit_id, 'qty' => '1', 'rate' => (string) $data['carry']];
            }

            $party = Customers::pick($b, $data, 'bake_orders');
            $today = OrderSettings::today();
            $off = ($data['discount_type'] ?? null) === 'amount' && (float) ($data['discount_value'] ?? 0) > 0 ? (string) $data['discount_value'] : null;
            $quotation = Quotations::save($b, null, ['doc_kind' => 'quotation', 'party_id' => (string) $party->getKey(), 'quote_date' => $today, 'valid_until' => max($today, (string) $data['needed_on']), 'notes' => ($data['note'] ?? null) ?: null, 'terms' => null, 'items' => $goods, 'bill_discount_type' => 'amount', 'bill_discount_value' => $off], $userId);
            DiscountLimits::check($b, $userId, (int) $quotation->subtotal_paisa, (int) $quotation->discount_paisa, $quotation->lines()->get()->map(fn (QuotationLine $l) => ['amount' => (int) $l->amount_paisa, 'discount' => (int) $l->discount_paisa, 'name' => (string) $l->description])->all());
            Quotations::order($b, $quotation, $userId, $today);

            $order = new BakeOrder;
            $order->forceFill(['business_id' => $b->getKey(), 'quotation_id' => $quotation->getKey(), 'discount_by' => (int) $quotation->discount_paisa > 0 ? $userId : null, 'form_key' => $data['form_key'], 'created_by' => $userId] + self::words($data))->save();
            $order->setRelation('quotation', $quotation->refresh());
            $paid = filled($data['paid'] ?? null) ? Money::toPaisa((string) $data['paid']) : 0;
            $paid > $quotation->grandPaisa() && throw new BakeOrderException('paid_over', ['sum' => Money::show($quotation->grandPaisa())], 'paid');
            $paid > 0 && QuotationInvoicer::advance($b, $quotation, ['voucher_date' => $today, 'payments' => [OrderMoney::to($b, $data['account_id'] ?? null, $paid)]], $userId);
            Audit::record('commerce.bakery.order.created', $order, summary: (string) __('bake_orders.audit.created', ['number' => $order->number(), 'name' => $party->name], 'bn'), meta: ['needed_on' => $order->needed_on->toDateString(), 'occasion' => $order->occasion, 'total_paisa' => (int) $quotation->total_paisa], business: $b);

            return $order;
        });
    }

    /** Day, hour, place, words and packing; goods and prices stay as agreed. @param array<string, mixed> $data @throws BakeOrderException off, all_given */
    public static function change(Business $b, BakeOrder $order, array $data): void
    {
        DB::transaction(function () use ($b, $order, $data) {
            $row = self::lock($b, $order);
            self::going($row);
            $was = $row->needed_on->toDateString();
            // Encrypted anew each time: changed only when the words are.
            $words = array_filter(self::words($data), fn (mixed $v, string $k) => in_array($k, ['place', 'cake_words'], true) ? (string) $row->{$k} !== (string) $v : true, ARRAY_FILTER_USE_BOTH);
            isset($words['needed_at']) && $words['needed_at'] === $row->hour() && $words['needed_at'] = $row->needed_at;
            $row->forceFill($words);
            $fields = array_keys($row->getDirty());

            if ($fields !== []) {
                $row->save();
                Audit::record('commerce.bakery.order.updated', $row, summary: (string) __('bake_orders.audit.updated', ['number' => $row->number()], 'bn'), changes: $was === $row->needed_on->toDateString() ? [] : ['needed_on' => [$was, $row->needed_on->toDateString()]], meta: ['fields' => $fields], business: $b);
            }
        });
    }

    /**
     * Goods are handed over, all or a part: the ordinary bill of the order, with the carriage on the first one. Money he gives now is money for the order
     * first, so that the bill is set against all of it.
     *
     * $data: form_key, day, lines (order line => quantity), paid (taka), account_id, override_reason.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BakeOrderException off, all_given, none, paid_over; QuotationException, SalesException
     */
    public static function hand(Business $b, BakeOrder $order, array $data, string $userId): BakeOrderMove
    {
        return self::once($b, $order, BakeOrderMove::HAND, (string) $data['form_key'], $userId, function (BakeOrder $row) use ($b, $data, $userId) {
            self::going($row);
            $all = OrderBook::lines(collect([$row]))[(string) $row->getKey()];
            $lines = array_filter(array_intersect_key((array) $data['lines'], array_filter($all, fn (array $l) => ! $l['service'])), fn (mixed $n) => (float) $n > 0);
            $lines === [] && throw new BakeOrderException('none', [], 'lines');

            foreach ($all as $id => $l) {
                $l['service'] && $l['left'] > 0 && $lines[$id] = Num::format($l['left'], 3);
            }

            $paid = filled($data['paid'] ?? null) ? Money::toPaisa((string) $data['paid']) : 0;
            OrderMoney::loosen($b, $row);
            $paid > 0 && OrderMoney::collect($b, $row, $paid, $data['account_id'] ?? null, (string) $data['day'], $userId);
            $store = Goods::store($b);

            $rows = [];

            foreach ($lines as $id => $qty) {
                $rows[$id] = ['qty' => (string) $qty, 'stock_location_id' => $all[$id]['service'] ? null : $store];
            }

            return QuotationInvoicer::invoice($b, $row->quotation, ['voucher_date' => $data['day'], 'payments' => [], 'lines' => $rows, 'override_reason' => ($data['override_reason'] ?? null) ?: null, 'discount_by' => self::agreedBy($b, $row, $lines, $userId)], $userId);
        });
    }

    /**
     * Called off, with a word: the whole order, or the rest when a part was handed over. Money that is over goes back or is kept as agreed; what of it is said nothing about stays for the
     * customer and can be settled later.
     *
     * $data: form_key, word, back (taka), keep (taka), account_id.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BakeOrderException off, all_given, back_over; QuotationException
     */
    public static function callOff(Business $b, BakeOrder $order, array $data, string $userId): void
    {
        self::once($b, $order, BakeOrderMove::OFF, (string) $data['form_key'], $userId, function (BakeOrder $row) use ($b, $data, $userId) {
            self::going($row);
            $word = trim((string) $data['word']);

            if (Quotations::invoicedByLine($row->quotation) === []) {
                Quotations::cancel($row->quotation, $word, $userId);
            } else {
                $row->forceFill(['ended_on' => OrderSettings::today(), 'ended_word' => $word])->save();
            }

            Audit::record('commerce.bakery.order.cancelled', $row, summary: (string) __('bake_orders.audit.off', ['number' => $row->number()], 'bn'), business: $b);
            OrderMoney::settle($b, $row, $data, $userId);

            return null;
        });
    }

    /** The rest is wanted after all. */
    public static function resume(Business $b, BakeOrder $order): void
    {
        DB::transaction(function () use ($b, $order) {
            $row = self::lock($b, $order);

            if ($row->ended_on !== null && ! $row->isCancelled()) {
                $row->forceFill(['ended_on' => null, 'ended_word' => null])->save();
                Audit::record('commerce.bakery.order.resumed', $row, summary: (string) __('bake_orders.audit.resumed', ['number' => $row->number()], 'bn'), business: $b);
            }
        });
    }

    /** Places and words of businesses this owner had; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('bake_orders')->whereIn('business_id', $closed)->update(['place' => null, 'cake_words' => null, 'packing' => null, 'ended_word' => null]);
    }

    /** One press, once; the order is locked. @param callable(BakeOrder): ?Voucher $do */
    public static function once(Business $b, BakeOrder $order, string $kind, string $key, string $userId, callable $do): BakeOrderMove
    {
        return DB::transaction(function () use ($b, $order, $kind, $key, $userId, $do) {
            $row = self::lock($b, $order);
            $again = BakeOrderMove::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $key)->first();

            if ($again !== null) {
                return $again;
            }

            $move = new BakeOrderMove;
            $move->forceFill(['business_id' => $b->getKey(), 'bake_order_id' => $row->getKey(), 'kind' => $kind, 'form_key' => $key, 'created_by' => $userId, 'voucher_id' => $do($row)?->getKey()])->save();

            return $move;
        });
    }

    // ------------------------------------------------------------------ steps

    private static function lock(Business $b, BakeOrder $order): BakeOrder
    {
        return self::query($b)->lockForUpdate()->findOrFail($order->getKey())->load('quotation.party');
    }

    /** @throws BakeOrderException off, all_given */
    private static function going(BakeOrder $row): void
    {
        $row->isOff() && throw new BakeOrderException('off', ['number' => $row->number()]);
        OrderBook::state($row) === 'done' && throw new BakeOrderException('all_given', ['number' => $row->number()]);
    }

    /** Whoever agreed to the discount, while their limit still covers it on these goods; else who writes the bill. @param array<string, mixed> $lines order line => quantity */
    private static function agreedBy(Business $b, BakeOrder $order, array $lines, string $userId): string
    {
        $by = (string) $order->discount_by;

        if ($by === '') {
            return $userId;
        }

        $sum = $off = 0;

        foreach ($order->quotation->lines()->whereIn('id', array_keys($lines))->get() as $l) {
            $qty = Num::parse((string) $lines[(string) $l->id], Num::QTY);
            $sum += Num::mulDiv($qty, (int) $l->rate_paisa, 1000);
            $off += Num::mulDiv($l->allDiscountPaisa(), $qty, max(1, $l->qtyMilli()));
        }

        $limit = DiscountLimits::limitFor($b, $by);

        return $limit === null || DiscountLimits::within($off, $sum, $limit) ? $by : $userId;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $take = $data['given_how'] === BakeOrder::TAKE;

        return ['occasion' => $data['occasion'], 'needed_on' => $data['needed_on'], 'needed_at' => ($data['needed_at'] ?? null) ?: null, 'given_how' => $data['given_how'],
            'place' => $take ? (($data['place'] ?? null) ?: null) : null, 'cake_words' => ($data['cake_words'] ?? null) ?: null, 'packing' => ($data['packing'] ?? null) ?: null];
    }
}
