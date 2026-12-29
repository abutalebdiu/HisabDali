<?php

namespace App\Modules\FactoryBuyers\Support;

use App\Models\Business;
use App\Modules\BakeOrders\Support\BakeOrders;
use App\Modules\BakeOrders\Support\Customers;
use App\Modules\BakeOrders\Support\OrderBook;
use App\Modules\BakeOrders\Support\OrderMoney;
use App\Modules\FactoryBuyers\Models\FactoryBuyerMove;
use App\Modules\FactoryBuyers\Models\FactoryBuyerOrder;
use App\Modules\FactoryOrders\Support\Orders;
use App\Modules\Ledger\Support\Money;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Support\QuotationInvoicer;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\SchoolOrders\Support\Goods;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * M70.05 The only writer of orders of buyers and of their moves, the way of
 * BakeOrders: the order is an ordinary sales order (Quotations::save and
 * ::order) with its advance; a delivery is the ordinary bill of what was given,
 * with the advance set against it. Here the buyer's own number, the day, the
 * place, the packing and who took the goods hang on it. The row of the order is
 * locked first in every step; one form does its work once. Added by hand
 * (batch 42).
 */
final class BuyerOrders
{
    /** @return Builder<FactoryBuyerOrder> */
    public static function query(Business $b): Builder
    {
        return FactoryBuyerOrder::query()->withoutGlobalScope('business')->where('factory_buyer_orders.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): FactoryBuyerOrder
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with('quotation.party')->find($id) ?? abort(404);
    }

    /**
     * $data: form_key, party_id or party_name and party_mobile, buyer_number, needed_on, place, packing, note, discount_type (percent|amount), discount_value,
     * paid (taka), account_id, lines: item_id, qty, rate (taka).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BuyerException no_lines, goods, whole, paid_over; BakeOrderException (the buyer), QuotationException, SalesException
     */
    public static function make(Business $b, array $data, string $userId): FactoryBuyerOrder
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if (($again = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $again->load('quotation.party');
            }

            $rows = array_values((array) ($data['lines'] ?? []));
            $rows === [] && throw new BuyerException('no_lines', [], 'lines');
            $items = Goods::items($b, array_column($rows, 'item_id'));
            $percent = ($data['discount_type'] ?? 'percent') !== 'amount' && (float) ($data['discount_value'] ?? 0) > 0 ? (string) $data['discount_value'] : null;
            $goods = [];

            foreach ($rows as $r) {
                $item = $items->get($r['item_id']) ?? throw new BuyerException('goods', [], 'lines');
                $item->baseUnit?->key === 'piece' && Num::parse((string) $r['qty'], Num::QTY) % 1000 !== 0 && throw new BuyerException('whole', ['name' => $item->name], 'lines');
                $goods[] = ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => (string) $r['qty'], 'rate' => (string) $r['rate'], 'discount_type' => 'percent', 'discount_value' => $percent];
            }

            $party = Customers::pick($b, $data, 'factory_buyers');
            $today = BuyerSettings::today();
            $off = ($data['discount_type'] ?? null) === 'amount' && (float) ($data['discount_value'] ?? 0) > 0 ? (string) $data['discount_value'] : null;
            $quotation = Quotations::save($b, null, ['doc_kind' => 'quotation', 'party_id' => (string) $party->getKey(), 'quote_date' => $today, 'valid_until' => max($today, (string) $data['needed_on']), 'notes' => ($data['note'] ?? null) ?: null, 'terms' => null, 'items' => $goods, 'bill_discount_type' => 'amount', 'bill_discount_value' => $off], $userId);
            DiscountLimits::check($b, $userId, (int) $quotation->subtotal_paisa, (int) $quotation->discount_paisa, $quotation->lines()->get()->map(fn (QuotationLine $l) => ['amount' => (int) $l->amount_paisa, 'discount' => (int) $l->discount_paisa, 'name' => (string) $l->description])->all());
            Quotations::order($b, $quotation, $userId, $today);

            $order = new FactoryBuyerOrder;
            $order->forceFill(['business_id' => $b->getKey(), 'quotation_id' => $quotation->getKey(), 'discount_by' => (int) $quotation->discount_paisa > 0 ? $userId : null, 'form_key' => $data['form_key'], 'created_by' => $userId] + self::words($data))->save();
            $order->setRelation('quotation', $quotation->refresh());
            $paid = filled($data['paid'] ?? null) ? Money::toPaisa((string) $data['paid']) : 0;
            $paid > $quotation->grandPaisa() && throw new BuyerException('paid_over', ['sum' => Money::show($quotation->grandPaisa())], 'paid');
            $paid > 0 && QuotationInvoicer::advance($b, $quotation, ['voucher_date' => $today, 'payments' => [OrderMoney::to($b, $data['account_id'] ?? null, $paid)]], $userId);
            Audit::record('commerce.factory.buyer.created', $order, summary: (string) __('factory_buyers.audit.created', ['number' => $order->number(), 'name' => $party->name], 'bn'), meta: ['needed_on' => $order->needed_on->toDateString(), 'total_paisa' => (int) $quotation->total_paisa], business: $b);

            return $order;
        });
    }

    /** Number, day, place and packing; goods and prices stay as agreed. @param array<string, mixed> $data @throws BuyerException off, all_given */
    public static function change(Business $b, FactoryBuyerOrder $order, array $data): void
    {
        DB::transaction(function () use ($b, $order, $data) {
            $row = self::lock($b, $order);
            self::going($row);
            OrderBook::state($row) === 'done' && throw new BuyerException('all_given', ['number' => $row->number()]);
            $was = $row->needed_on->toDateString();
            // Encrypted anew each time: changed only when the words are.
            $row->forceFill(array_filter(self::words($data), fn (mixed $v, string $k) => $k !== 'place' || (string) $row->place !== (string) $v, ARRAY_FILTER_USE_BOTH));
            $fields = array_keys($row->getDirty());

            if ($fields !== []) {
                $row->save();
                Audit::record('commerce.factory.buyer.updated', $row, summary: (string) __('factory_buyers.audit.updated', ['number' => $row->number()], 'bn'), changes: $was === $row->needed_on->toDateString() ? [] : ['needed_on' => [$was, $row->needed_on->toDateString()]], meta: ['fields' => $fields], business: $b);
            }
        });
    }

    /**
     * Goods go out, all or a part: the ordinary bill of what was given. Money he
     * gives now is money for the order first, so that the bill is set against all
     * of it. More than was ordered only with a word: then the order itself grows.
     *
     * $data: form_key, day, lines (order line => quantity), took_by, vehicle, more_word, paid (taka), account_id, override_reason.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BuyerException off, none, more; BakeOrderException (money), QuotationException, SalesException
     */
    public static function hand(Business $b, FactoryBuyerOrder $order, array $data, string $userId): FactoryBuyerMove
    {
        return self::once($b, $order, FactoryBuyerMove::HAND, (string) $data['form_key'], $userId, function (FactoryBuyerOrder $row) use ($b, $data, $userId) {
            self::going($row);
            $all = OrderBook::lines(collect([$row]))[(string) $row->getKey()];
            $lines = array_filter(array_intersect_key((array) $data['lines'], $all), fn (mixed $n) => (float) $n > 0);
            $lines === [] && throw new BuyerException('none', [], 'lines');
            [$word, $more, $said] = [mb_substr(trim((string) ($data['more_word'] ?? '')), 0, 200), [], []];

            foreach ($lines as $id => $qty) {
                $over = Num::parse((string) $qty, Num::QTY) - $all[$id]['left'];
                $over > 0 && [$more[$id], $said[]] = [$over, $all[$id]['name'].' '.Display::quantity(Num::format($over, 3))];
            }

            if ($more !== []) {
                mb_strlen($word) >= 3 || throw new BuyerException('more', ['list' => implode(', ', $said)], 'more_word');
                Quotations::more($b, $row->quotation, $more, $userId);
            }

            $paid = filled($data['paid'] ?? null) ? Money::toPaisa((string) $data['paid']) : 0;
            OrderMoney::loosen($b, $row);
            $paid > 0 && OrderMoney::collect($b, $row, $paid, $data['account_id'] ?? null, (string) $data['day'], $userId);
            $store = Goods::store($b);
            $bill = QuotationInvoicer::invoice($b, $row->quotation, ['voucher_date' => $data['day'], 'payments' => [], 'lines' => array_map(fn (mixed $qty) => ['qty' => (string) $qty, 'stock_location_id' => $store], $lines), 'override_reason' => ($data['override_reason'] ?? null) ?: null, 'discount_by' => BakeOrders::agreedBy($b, $row, $lines, $userId)], $userId);
            Audit::record('commerce.factory.buyer.delivered', $row, summary: (string) __('factory_buyers.audit.delivered', ['number' => $row->number(), 'bill' => $bill->number], 'bn'), meta: array_filter(['bill' => $bill->number, 'more' => $more === [] ? null : $word]), business: $b);

            return ['voucher_id' => $bill->getKey(), 'took_by' => ($data['took_by'] ?? null) ?: null, 'vehicle' => ($data['vehicle'] ?? null) ?: null, 'more_word' => $more === [] ? null : $word, 'more' => $more === [] ? null : $more];
        });
    }

    /** Money for the order, at any time. $data: form_key, day, paid (taka), account_id. @param array<string, mixed> $data */
    public static function take(Business $b, FactoryBuyerOrder $order, array $data, string $userId): FactoryBuyerMove
    {
        return self::once($b, $order, FactoryBuyerMove::MONEY, (string) $data['form_key'], $userId, fn (FactoryBuyerOrder $row) => ['voucher_id' => OrderMoney::collect($b, $row, Money::toPaisa((string) (($data['paid'] ?? null) ?: '0')), $data['account_id'] ?? null, (string) $data['day'], $userId)->getKey()]);
    }

    /**
     * Called off, with a word: the whole order, or the rest when a part went out.
     * Money that is over goes back or is kept as agreed; what of it is said
     * nothing about stays for the buyer and can be settled later. Production that
     * goes on is for the store then.
     *
     * $data: form_key, word, back (taka), keep (taka), account_id.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws BuyerException off, all_given; BakeOrderException back_over; QuotationException
     */
    public static function callOff(Business $b, FactoryBuyerOrder $order, array $data, string $userId): void
    {
        self::once($b, $order, FactoryBuyerMove::OFF, (string) $data['form_key'], $userId, function (FactoryBuyerOrder $row) use ($b, $data, $userId) {
            self::going($row);
            OrderBook::state($row) === 'done' && throw new BuyerException('all_given', ['number' => $row->number()]);
            $word = trim((string) $data['word']);

            if (Quotations::invoicedByLine($row->quotation) === []) {
                Quotations::cancel($row->quotation, $word, $userId);
            } else {
                $row->forceFill(['ended_on' => BuyerSettings::today(), 'ended_word' => $word])->save();
            }

            Audit::record('commerce.factory.buyer.cancelled', $row, summary: (string) __('factory_buyers.audit.off', ['number' => $row->number()], 'bn'), business: $b);
            OrderMoney::settle($b, $row, $data, $userId);

            return [];
        });
    }

    /** What is over: given back or kept, also after goods came back. $data: form_key, back, keep (taka), account_id. @param array<string, mixed> $data @throws BuyerException amount */
    public static function settle(Business $b, FactoryBuyerOrder $order, array $data, string $userId): void
    {
        self::once($b, $order, FactoryBuyerMove::MONEY, (string) $data['form_key'], $userId, function (FactoryBuyerOrder $row) use ($b, $data, $userId) {
            (float) ($data['back'] ?? 0) + (float) ($data['keep'] ?? 0) <= 0 && throw new BuyerException('amount', [], 'back');
            OrderMoney::settle($b, $row, $data, $userId);

            return [];
        });
    }

    /** The rest is wanted after all. */
    public static function resume(Business $b, FactoryBuyerOrder $order): void
    {
        DB::transaction(function () use ($b, $order) {
            $row = self::lock($b, $order);

            if ($row->ended_on !== null && ! $row->isCancelled()) {
                $row->forceFill(['ended_on' => null, 'ended_word' => null])->save();
                Audit::record('commerce.factory.buyer.resumed', $row, summary: (string) __('factory_buyers.audit.resumed', ['number' => $row->number()], 'bn'), business: $b);
            }
        });
    }

    /**
     * Production orders for what is missing, one for each line that has a
     * quantity, with the list of materials of the good when there is one. Sent
     * twice it does so once: each has a key made of the form and the line.
     *
     * $data: form_key, lines (order line => quantity), start_on, ready_on.
     *
     * @param  array<string, mixed>  $data
     * @return int how many
     *
     * @throws BuyerException off, none, not_own; FactoryException
     */
    public static function produce(Business $b, FactoryBuyerOrder $order, array $data, string $userId): int
    {
        return DB::transaction(function () use ($b, $order, $data, $userId) {
            $row = self::lock($b, $order);
            self::going($row);
            $all = OrderBook::lines(collect([$row]))[(string) $row->getKey()];
            $lines = array_filter(array_intersect_key((array) $data['lines'], $all), fn (mixed $n) => (float) $n > 0);
            $lines === [] && throw new BuyerException('none_make', [], 'make');
            $own = BuyerGoods::own($b, array_column($all, 'item_id'));

            foreach ($lines as $id => $qty) {
                isset($own[$all[$id]['item_id']]) || throw new BuyerException('not_own', ['name' => $all[$id]['name']], 'make');
                $made = Orders::create($b, ['form_key' => (string) Uuid::uuid5((string) $data['form_key'], (string) $id), 'item_id' => $all[$id]['item_id'], 'qty' => Num::parse((string) $qty, Num::QTY), 'start_on' => (string) $data['start_on'], 'ready_on' => $data['ready_on'] ?? null, 'for_whom' => null, 'note' => $row->packing], $userId);
                DB::table('factory_buyer_makes')->insertOrIgnore(['id' => (string) Str::uuid7(), 'business_id' => $b->getKey(), 'buyer_order_id' => $row->getKey(), 'line_id' => $id, 'order_id' => $made->getKey(), 'created_at' => now(), 'updated_at' => now()]);
            }

            return count($lines);
        });
    }

    /** Places and names of businesses this owner had; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = fn () => DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('factory_buyer_orders')->whereIn('business_id', $closed())->update(['place' => null, 'buyer_number' => null, 'packing' => null, 'ended_word' => null]);
        DB::table('factory_buyer_moves')->whereIn('business_id', $closed())->update(['took_by' => null, 'vehicle' => null, 'more_word' => null]);
    }

    // ------------------------------------------------------------------ steps

    /** One press, once; the order is locked. @param callable(FactoryBuyerOrder): array<string, mixed> $do what the move keeps */
    private static function once(Business $b, FactoryBuyerOrder $order, string $kind, string $key, string $userId, callable $do): FactoryBuyerMove
    {
        return DB::transaction(function () use ($b, $order, $kind, $key, $userId, $do) {
            $row = self::lock($b, $order);
            $again = FactoryBuyerMove::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('form_key', $key)->first();

            if ($again !== null) {
                return $again;
            }

            $move = new FactoryBuyerMove;
            $move->forceFill(['business_id' => $b->getKey(), 'buyer_order_id' => $row->getKey(), 'kind' => $kind, 'form_key' => $key, 'created_by' => $userId] + $do($row))->save();

            return $move;
        });
    }

    private static function lock(Business $b, FactoryBuyerOrder $order): FactoryBuyerOrder
    {
        return self::query($b)->lockForUpdate()->findOrFail($order->getKey())->load('quotation.party');
    }

    /** @throws BuyerException off */
    private static function going(FactoryBuyerOrder $row): void
    {
        $row->isOff() && throw new BuyerException('off', ['number' => $row->number()]);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        $word = fn (string $k) => ($data[$k] ?? null) ?: null;

        return ['buyer_number' => $word('buyer_number'), 'needed_on' => $data['needed_on'], 'place' => $word('place'), 'packing' => $word('packing')];
    }
}
