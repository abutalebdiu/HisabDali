<?php

namespace App\Modules\RestBills\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Support\PosOutlets;
use App\Modules\Pos\Support\PosSale;
use App\Modules\RestBills\Models\RestBill;
use App\Modules\RestBills\Models\RestBillLine;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Models\RestOrderLine;
use App\Modules\RestOrders\Support\Orders;
use App\Modules\RestSettings\Support\RestSettings;
use App\Modules\RestTables\Models\RestTable;
use App\Modules\Sales\Support\DiscountLimits;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vat\Support\VatLines;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M82.05 The bill of an order: the only writer of rest_bills and their lines.
 *
 * The money is ONE ordinary sale of the counter (PosSale: outlet, shift,
 * change, stock of bought things, discount and credit limits, VAT; the raw
 * material of the food goes out through DishUses, which hears of every sale).
 * What this class adds:
 *
 *  - The food at the prices of the order. The same dish at the same price is
 *    one line of the bill, however often it was ordered.
 *  - The discount is worked out on the food alone and put on the lines of the
 *    food (SaleBuilder::spread), so it can never eat the service charge. The
 *    limit of the person's role is held against the food alone too.
 *  - The service charge is one line of its own (ServiceCharge, BillMath): the
 *    owner's rule of the moment the first bill of the order was made. The
 *    next bills of the same order keep it. When the last plates are called off
 *    after a part was billed, what was still to come of a fixed charge is let go.
 *  - Several bills of one order: each takes some plates, whole ones.
 *  - quote() works with the same plan as make(): there is no second way of
 *    working it out.
 *
 * A bill stands or falls with its sale, from whatever page that is taken back
 * (RestBillKeeper). A sale return leaves the bill and the order as they are:
 * the food was ordered and cooked, only the money and bought things go back;
 * the day sheet shows it on a line of its own. Locks: the order row, then the
 * business (Orders::beforeBooks), then what the sale needs; so too when a bill
 * is taken back from another page (RestBillKeeper::asked).
 * Added by hand (batch 46).
 */
final class Bills
{
    /**
     * What the bill would come to; nothing is written.
     *
     * @param  array<string, mixed>  $data  lines [order line id => plates] (left out: all that is open), less_type amount|percent, less_value, outlet_id
     * @return array{lines: list<array{name: string, qty: int, price: int, amount: int}>, food: int, less: int, service: int, service_text: ?string, vat: int, inside: bool, total: int, all: bool}
     *
     * @throws BillException|\App\Modules\Sales\Support\SalesException|\App\Modules\Pos\Support\PosException
     */
    public static function quote(Business $business, RestOrder $order, array $data, string $userId): array
    {
        $plan = self::plan($business, $order->loadMissing('lines'), $data, $userId);
        $sum = PosSale::quote($business, self::outlet($business, $data['outlet_id'] ?? null, $userId), ['items' => $plan['items']]);
        $inside = $sum['vat'] > 0 && $sum['total'] === $plan['food'] - $plan['less'] + $plan['service'];

        return [
            'lines' => array_map(fn (array $r) => ['name' => $r['name'], 'qty' => $r['qty'], 'price' => $r['price'], 'amount' => $r['qty'] * $r['price']], $plan['rows']),
            'food' => $plan['food'], 'less' => $plan['less'], 'service' => $plan['service'], 'service_text' => $plan['service'] > 0 ? RestSettings::serviceText($plan['kind'], $plan['figure']) : null,
            'vat' => $sum['vat'], 'inside' => $inside, 'total' => $sum['total'], 'all' => $plan['last'],
        ];
    }

    /**
     * The bill, or the one this form has made already. Without an order: a
     * parcel in one go, $data['order'] is what Orders::open takes; the order
     * is written, its slip goes to the kitchen, and all of it is billed.
     *
     * @param  array<string, mixed>  $data  as quote(), and form_key; party_id, or customer_name and customer_mobile; payments [[account_id, amount]], auto_pay, notes, override_reason
     *
     * @throws BillException|\App\Modules\RestOrders\Support\OrderException|\App\Modules\Sales\Support\SalesException|\App\Modules\Pos\Support\PosException|\Throwable
     */
    public static function make(Business $business, ?RestOrder $order, array $data, string $userId): RestBill
    {
        return DB::transaction(function () use ($business, $order, $data, $userId) {
            $key = strtolower((string) $data['form_key']);
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['rest.bill:'.$key]);

            if (($have = self::query($business)->where('form_key', $key)->first()) !== null) {
                // An old page of a bill that was taken back since, or of another order, is no bill of this one.
                return $have->stands && ($order === null || (string) $have->order_id === (string) $order->getKey()) ? $have : throw new BillException('old_form');
            }

            $given = $order;
            $order === null && Orders::beforeBooks($business, 'order', 'customer', 'slip');
            $order ??= self::parcel($business, (array) $data['order'], $key, $userId);
            $row = RestOrder::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->lockForUpdate()->findOrFail($order->getKey());
            $row->isOpen() || throw new BillException('not_open', ['order' => $row->label()]);
            $row->load(['lines', 'restTable']);
            $given === null || Orders::beforeBooks($business, 'customer');

            $plan = self::plan($business, $row, $data, $userId);
            $party = Orders::customer($business, $data + ['party_id' => $given === null ? $row->party_id : null]);
            $outlet = self::outlet($business, $data['outlet_id'] ?? null, $userId);
            $done = PosSale::create($business, $outlet, [
                'client_uuid' => $key, 'party_id' => $party?->getKey(), 'items' => $plan['items'], 'payments' => (array) ($data['payments'] ?? []), 'auto_pay' => ! empty($data['auto_pay']),
                'notes' => $data['notes'] ?? null, 'override_reason' => $data['override_reason'] ?? null,
            ], $userId);
            $voucher = $done['voucher'];
            $done['repeat'] && throw new BillException('old_form');
            $vat = VatLines::summary($voucher);

            $bill = new RestBill;
            $bill->forceFill([
                'business_id' => $business->getKey(), 'order_id' => $row->getKey(), 'voucher_id' => $voucher->getKey(), 'waiter_id' => $row->waiter_id, 'day' => SalesService::dateOf($voucher),
                'order_kind' => $row->kind, 'table_name' => $row->restTable?->name, 'token' => $row->token, 'part' => 1 + (int) self::query($business)->where('order_id', $row->getKey())->where('stands', true)->max('part'),
                'food_paisa' => $plan['food'], 'less_paisa' => $plan['less'], 'service_paisa' => $plan['service'], 'vat_paisa' => $vat['vat'], 'vat_inside' => $vat['inclusive'],
                'service_kind' => $plan['kind'], 'service_figure' => $plan['figure'], 'form_key' => $key, 'created_by' => $userId,
            ])->save();

            foreach ($plan['take'] as $lineId => $qty) {
                (new RestBillLine)->forceFill(['business_id' => $business->getKey(), 'bill_id' => $bill->getKey(), 'order_line_id' => $lineId, 'qty' => $qty])->save();
            }

            Orders::billed($row, $plan['take'], (string) $voucher->getKey());

            return $bill->setRelation('voucher', $voucher);
        });
    }

    /** Take a bill back: the sale is reversed, and with it everything that hangs on it (RestBillKeeper, DishUses). @throws BillException undone|\App\Modules\Sales\Support\SalesException|\Throwable */
    public static function undo(RestBill $bill, string $reason, string $userId): RestBill
    {
        return DB::transaction(function () use ($bill, $reason, $userId) {
            $bill->order_id === null || RestOrder::query()->withoutGlobalScope('business')->whereKey($bill->order_id)->lockForUpdate()->first();
            $row = RestBill::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($bill->getKey());
            $row->stands || throw new BillException('undone', ['number' => $row->number()], 'reason');
            SalesService::reverseSale($row->voucher, $reason, $userId);

            return $row->refresh();
        });
    }

    /** The sale does not stand any more (RestBillKeeper, inside its transaction): the plates of the order wait for a bill again. */
    public static function undone(RestBill $bill): void
    {
        $bill->forceFill(['stands' => false, 'undone_at' => now()])->save();
        Orders::unbilled((string) $bill->voucher_id);
        Audit::record('service.restaurant.bill.undone', $bill, summary: __('rest_bills.audit.undone', ['number' => $bill->number(), 'place' => $bill->place()], 'bn'), business: Business::query()->find($bill->business_id));
    }

    /** @return Builder<RestBill> */
    public static function query(Business $business): Builder
    {
        return RestBill::query()->withoutGlobalScope('business')->where('rest_bills.business_id', $business->getKey());
    }

    /** Name of a table as RestTables writes it: "টেবিল ৪", "ছাদ ২". */
    public static function tableTitle(string $name): string
    {
        return (new RestTable)->forceFill(['name' => $name])->title();
    }

    // ------------------------------------------------------------------ inside

    /**
     * Which plates, what they cost, what comes off and what goes on.
     *
     * @return array{take: array<string, int>, rows: list<array{item_id: string, unit_id: string, name: string, price: int, qty: int}>, items: list<array<string, mixed>>, food: int, less: int, service: int, kind: string, figure: int, last: bool}
     */
    private static function plan(Business $business, RestOrder $order, array $data, string $userId): array
    {
        $take = self::take($order, $data['lines'] ?? null);
        $order->lines->loadMissing('item');
        $rows = [];

        foreach ($order->lines as $line) {
            if (($qty = $take[(string) $line->getKey()] ?? 0) > 0) {
                $same = $line->item_id.'|'.$line->price_paisa.'|'.$line->name;
                $rows[$same] ??= ['item_id' => (string) $line->item_id, 'unit_id' => (string) $line->item?->base_unit_id, 'name' => (string) $line->name, 'price' => (int) $line->price_paisa, 'qty' => 0];
                $rows[$same]['qty'] += $qty;
            }
        }

        $rows = array_values($rows);
        $worth = array_map(fn (array $r) => $r['qty'] * $r['price'], $rows);
        $food = array_sum($worth);
        $less = SaleBuilder::discount(($data['less_type'] ?? null) === 'percent' ? 'percent' : 'amount', $data['less_value'] ?? null, $food);
        $less <= $food || throw new BillException('less_over', ['food' => Money::show($food)], 'less_value');
        DiscountLimits::check($business, $userId, $food, $less);

        $last = $order->lines->every(fn (RestOrderLine $l) => $l->open() === ($take[(string) $l->getKey()] ?? 0));
        $others = self::query($business)->where('order_id', $order->getKey())->where('stands', true)->orderBy('created_at')->get(['service_kind', 'service_figure', 'service_paisa']);
        [$kind, $figure] = $others->isNotEmpty() ? [$others[0]->service_kind, $others[0]->service_figure] : self::rule($business, (string) $order->kind);
        $service = BillMath::service($kind, $figure, $food - $less, $food, $order->foodPaisa(), (int) $others->sum('service_paisa'), $last);
        $off = SaleBuilder::spread($less, $worth);

        $items = array_map(fn (array $r, int $o) => ['item_id' => $r['item_id'], 'unit_id' => $r['unit_id'], 'qty' => (string) $r['qty'], 'rate' => Money::toTaka($r['price']), 'line_name' => $r['name'], 'discount_type' => 'amount', 'discount_value' => $o > 0 ? Money::toTaka($o) : null], $rows, $off);

        if ($service > 0) {
            RestSettings::open($business, (string) $order->kind) && throw new BillException('service_vat', [], 'form');
            $charge = ServiceCharge::settle($business, $userId);
            $items[] = ['item_id' => (string) $charge->getKey(), 'unit_id' => (string) $charge->base_unit_id, 'qty' => '1', 'rate' => Money::toTaka($service), 'line_name' => (string) $charge->name, 'discount_type' => 'amount', 'discount_value' => null];
        }

        return ['take' => $take, 'rows' => $rows, 'items' => $items, 'food' => $food, 'less' => $less, 'service' => $service, 'kind' => $kind, 'figure' => $figure, 'last' => $last];
    }

    /** The plates of this bill: those given, or all that are open. @return array<string, int> */
    private static function take(RestOrder $order, ?array $given): array
    {
        $take = [];

        foreach ($order->lines as $i => $line) {
            $id = (string) $line->getKey();
            $qty = $given === null ? $line->open() : (int) ($given[$id] ?? 0);

            if ($qty < 0 || $qty > $line->open()) {
                throw new BillException('too_many', ['name' => $line->name, 'n' => Display::number($line->open())], 'lines.'.$id);
            }

            $qty > 0 && $take[$id] = $qty;
        }

        $given === null || array_diff_key(array_filter($given), $order->lines->keyBy(fn ($l) => (string) $l->getKey())->all()) === [] || throw new BillException('old_form');

        return $take === [] ? throw new BillException('nothing') : $take;
    }

    /** What he set for this kind of order. @return array{0: string, 1: int} */
    private static function rule(Business $business, string $orderKind): array
    {
        $own = RestSettings::of($business);

        return $own['service_figure'] > 0 && in_array($orderKind, $own['service_on'], true) ? [$own['service_kind'], (int) $own['service_figure']] : ['none', 0];
    }

    /** A parcel or a delivery in one go: the order, and its slip in the kitchen. @param array<string, mixed> $order as Orders::open takes it @throws BillException old_form */
    private static function parcel(Business $business, array $order, string $key, string $userId): RestOrder
    {
        // The page was saved as an order before: that one has the food of then, not what this form says now.
        Orders::query($business)->where('form_key', $key)->exists() && throw new BillException('old_form');
        $row = Orders::open($business, $order + ['form_key' => $key, 'kind' => RestOrder::PARCEL], $userId);
        Orders::send($row, $userId);

        return $row;
    }

    /** @throws BillException outlet */
    private static function outlet(Business $business, ?string $id, string $userId): Outlet
    {
        if (filled($id)) {
            return Outlet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($id) ?? throw new BillException('outlet', [], 'outlet_id');
        }

        PosOutlets::ensureDefault($business, $userId);

        return PosOutlets::last($business, $userId) ?? PosOutlets::forUser($business, $userId)->first() ?? throw new BillException('outlet', [], 'outlet_id');
    }
}
