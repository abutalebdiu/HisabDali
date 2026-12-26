<?php

namespace App\Modules\Sales\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;

/**
 * Turns the sale form (M12.01, M12.05) into the header and lines that
 * App\Modules\Vouchers\Support\Vouchers::create takes. Every amount is
 * worked out here on the server from quantities, rates, discounts and the
 * money lines; the form never sends an amount (FR-M12.01-02).
 *
 *  - qty_base = round₃(qty × factor); a মণ line may say "প্রতি মণে কেজি"
 *    (40–45, OI-114), stored as the line's factor (BR-M12.01-03).
 *  - amount = round₂(qty × rate); the rate is per entered unit, in paisa
 *    (voucher_lines.rate_paisa), so it is taken with 2 decimals.
 *  - M12.05 discount: each line may have its own discount (taka or %), and
 *    the whole bill may have one (taka or % of the bill after line
 *    discounts). The bill discount is spread over the item lines in
 *    proportion to their amount after their own discount (the discount
 *    rule of M13.12), the last line taking what rounding leaves. A line's
 *    discount_paisa is its own discount plus its share, so its income is
 *    amount − discount_paisa (the owner's rule: post the net, never a
 *    discount expense). The header discount_paisa is Σ line discount_paisa,
 *    so total = subtotal − discount.
 *  - paid = Σ money lines ≤ total (MSG-M12.01-03); due = total − paid; a
 *    due needs a buyer (MSG-M12.01-02): a walk-in cash buyer only when
 *    fully paid.
 *  - M13.18 VAT (batch 9, added by hand): when the business has VAT on
 *    (Vat\Support\VatBook::enabled), VatLines::apply puts each line's VAT
 *    on it after the discounts and, for VAT-exclusive prices, adds one VAT
 *    line (account 2050) so total = subtotal − discount + VAT.
 */
final class SaleBuilder
{
    /**
     * @param  array<string, mixed>  $input  validated form data
     * @return array{header: array<string, mixed>, lines: list<array<string, mixed>>, totals: array<string, int>, discounts: list<array{amount: int, discount: int, name: string}>}
     *
     * @throws SalesException
     */
    public static function build(Business $business, array $input): array
    {
        $businessId = (string) $business->getKey();
        $date = (string) $input['voucher_date'];
        $rows = array_values((array) ($input['items'] ?? []));
        $max = (int) SalesSettings::get('max_item_lines');

        if ($rows === []) {
            throw new SalesException('no_lines', [], 'items');
        }
        if (count($rows) > $max) {
            throw new SalesException('too_many_lines', ['max' => $max], 'items');
        }

        $maundKey = (string) SalesSettings::get('maund_unit_key');
        [$kgMin, $kgMax] = SalesSettings::range('kg_per_maund');
        $items = Item::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('id', array_column($rows, 'item_id'))->with(['baseUnit', 'packUnit'])->get()->keyBy('id');

        $lines = $gone = [];
        $ownDiscounts = [];

        foreach ($rows as $i => $row) {
            $n = $i + 1;
            /** @var Item|null $item */
            $item = $items->get($row['item_id']);

            if (! $item || ($item->status !== Item::ACTIVE)) {
                throw new SalesException('item_missing', ['n' => $n], "items.$i.item_id");
            }

            $stocked = $item->item_type !== 'service' && $item->track_stock;
            $store = null;

            if ($stocked) {
                $store = StockLocation::withoutGlobalScope('business')->where('business_id', $businessId)
                    ->where('id', $row['stock_location_id'] ?? null)->where('status', StockLocation::ACTIVE)->first();
                if (! $store) {
                    throw new SalesException('store_required', ['item' => $item->name], "items.$i.stock_location_id");
                }
            }

            $factor = ItemUnits::factor($item, $business, $row['unit_id'] ?? null, $date);

            if ($factor === null) {
                throw new SalesException('unit_not_for_item', ['item' => $item->name], "items.$i.unit_id");
            }

            $unit = Unit::find($row['unit_id']);
            $kgPerMaund = null;

            if ($unit?->key === $maundKey && $item->baseUnit?->key === 'kg' && filled($row['kg_per_maund'] ?? null)) {
                $kg = Num::parse((string) $row['kg_per_maund'], Num::QTY);
                if ($kg < $kgMin * 1000 || $kg > $kgMax * 1000) {
                    throw new SalesException('kg_per_maund_range', ['min' => $kgMin, 'max' => $kgMax], "items.$i.kg_per_maund");
                }
                $factor = $kg * 1000; // thousandths of a kg → millionths
                $kgPerMaund = Num::format($kg, 3);
            }

            $qty = Num::parse((string) $row['qty'], Num::QTY);
            if ($qty <= 0) {
                throw new SalesException('qty_required', ['n' => $n], "items.$i.qty");
            }

            $qtyBase = Num::toBase($qty, $factor);
            // Batch 38 (M64.01): the last foot of a rod: what rounding left goes with it.
            if ($store !== null) {
                $qtyBase = ItemUnits::lastBit($qtyBase, $factor, (string) $item->id, (string) $store->id, $gone[$item->id.'|'.$store->id] ?? 0);
                $gone[$item->id.'|'.$store->id] = ($gone[$item->id.'|'.$store->id] ?? 0) + $qtyBase;
            }
            $rate = Money::toPaisa(self::taka($row['rate'] ?? '0'));
            $amount = Num::mulDiv($qty, $rate, 1000);

            if ($amount > (int) config('hisabdali.ledger.max_amount_paisa', 99999999999999)) {
                throw new SalesException('amount_too_large', ['n' => $n], "items.$i.qty");
            }

            $own = self::discount((string) ($row['discount_type'] ?? 'amount'), $row['discount_value'] ?? null, $amount);

            if ($own > $amount) {
                throw new SalesException('line_discount_over', ['item' => $item->name], "items.$i.discount_value");
            }

            $lines[] = [
                'line_kind' => 'item',
                'item_id' => (string) $item->id,
                'stock_location_id' => $store?->id,
                // line_name (batch 23, M81.11): what a line of a service bill is called; SaleRequest never passes it on.
                'description' => mb_substr((string) ($row['line_name'] ?? $item->name), 0, 200),
                'qty' => Num::format($qty, 3),
                'unit_id' => (string) $row['unit_id'],
                'factor' => Num::format($factor, 6),
                'qty_base' => Num::format($qtyBase, 3),
                'rate_paisa' => $rate,
                'amount_paisa' => $amount,
                'discount_paisa' => $own,
                'meta' => array_filter([
                    'line_discount_paisa' => $own,
                    'discount_input' => filled($row['discount_value'] ?? null) ? ['type' => $row['discount_type'] ?? 'amount', 'value' => (string) $row['discount_value']] : null,
                    'kg_per_maund' => $kgPerMaund,
                    'item_kind' => $stocked ? null : 'no_stock',
                    // M09.03 (batch 7, added by hand): a lot the form or the app named; empty = the pick order.
                    'lot_id' => $stocked && filled($row['lot_id'] ?? null) ? (string) $row['lot_id'] : null,
                    // expired_note (batch 37, M60.04): why feed that is out of date is sold knowingly; for the whole sale.
                    'confirm_expired' => $stocked && (! empty($row['confirm_expired']) || filled($input['expired_note'] ?? null)) ? true : null,
                    'expired_note' => $stocked && filled($input['expired_note'] ?? null) ? mb_substr((string) $input['expired_note'], 0, 200) : null,
                    // Batch 38 (M63.01): the pieces by IMEI or serial (ids of serial_units); SerialWatcher ties them.
                    'serials' => $stocked && ! empty($row['serials']) && is_array($row['serials']) ? array_values(array_filter($row['serials'], is_string(...))) : null,
                    // Batch 26 (M42.03): the VAT is inside this one price; no request passes it on.
                    'vat_inside' => ! empty($row['vat_inside']) ? true : null,
                ], fn ($v) => $v !== null),
            ];

            $ownDiscounts[] = ['amount' => $amount, 'discount' => $own, 'name' => (string) $item->name];
        }

        // Batch 38 (M62.05): how much of a line's own discount is that of the season; only the counter and the common sale form ask.
        if (! empty($input['season_prices'])) {
            $lines = \App\Modules\EidSeasons\Support\SeasonPrices::mark($business, $lines, $date);
        }

        // Bill discount (M12.05), spread over the lines after their own discount.
        $subtotal = array_sum(array_column($lines, 'amount_paisa'));
        $afterOwn = $subtotal - array_sum(array_column($lines, 'discount_paisa'));
        $bill = self::discount((string) ($input['bill_discount_type'] ?? 'amount'), $input['bill_discount_value'] ?? null, $afterOwn);

        if ($bill > $afterOwn) {
            throw new SalesException('bill_discount_over', [], 'bill_discount_value');
        }

        $shares = self::spread($bill, array_map(fn ($l) => $l['amount_paisa'] - $l['discount_paisa'], $lines));

        foreach ($lines as $i => &$line) {
            $line['discount_paisa'] += $shares[$i];
            if ($shares[$i] > 0) {
                $line['meta']['bill_discount_paisa'] = $shares[$i];
            }
        }
        unset($line);

        $discount = array_sum(array_column($lines, 'discount_paisa'));

        // M13.18 VAT (batch 9, added by hand): with VAT on, each item line gets its VAT on the amount
        // after discount (meta.vat) and VAT-exclusive VAT is carried by one account line on 2050, so the
        // bill total includes it. With VAT off nothing here changes the sale.
        $vat = ['vat' => 0, 'exclusive' => 0, 'carrier' => null];
        if (\App\Modules\Vat\Support\VatBook::enabled($business)) {
            $vat = \App\Modules\Vat\Support\VatLines::apply($business, $lines, 'output', empty($input['vat_inside']) ? null : true);
            $lines = $vat['lines'];
        }

        $total = $subtotal - $discount + $vat['exclusive'];

        // Money lines.
        $payments = self::moneyLines($business, (array) ($input['payments'] ?? []));
        $paid = array_sum(array_column($payments, 'amount_paisa'));

        if ($paid > $total) {
            throw new SalesException('paid_over_total', ['paid' => Money::show($paid), 'total' => Money::show($total)], 'payments');
        }

        $due = $total - $paid;
        $partyId = filled($input['party_id'] ?? null) ? (string) $input['party_id'] : null;

        if ($due > 0 && $partyId === null) {
            throw new SalesException('buyer_needed', [], 'party_id');
        }

        $charges = self::chargeLines($business, (array) ($input['charges'] ?? []));

        $header = [
            'voucher_date' => $date,
            'party_id' => $partyId,
            // No header discount_paisa: the engine then takes Σ of the lines' own
            // discount_paisa (which already hold each line's share of the bill discount).
            'notes' => filled($input['notes'] ?? null) ? (string) $input['notes'] : null,
            'meta' => array_filter([
                'bill_discount' => $bill > 0 ? ['type' => $input['bill_discount_type'] ?? 'amount', 'value' => (string) $input['bill_discount_value'], 'paisa' => $bill] : null,
                'cash_buyer' => $partyId === null ? true : null,
                // M13.18 (batch 9, added by hand): Σ VAT of the lines, for the memo and lists.
                'vat_total_paisa' => $vat['vat'] > 0 ? $vat['vat'] : null,
            ], fn ($v) => $v !== null),
        ];

        return [
            'header' => $header,
            'lines' => [...$lines, ...($vat['carrier'] ? [$vat['carrier']] : []), ...$payments, ...$charges],
            // 'subtotal' stays the goods before discount; 'vat' (batch 9) is Σ VAT; 'total' includes VAT-exclusive VAT.
            'totals' => ['subtotal' => $subtotal, 'discount' => $discount, 'bill_discount' => $bill, 'total' => $total, 'paid' => $paid, 'due' => $due, 'vat' => $vat['vat']],
            'discounts' => $ownDiscounts,
        ];
    }

    /**
     * Payment lines: an active money account of the business and an amount
     * above zero each; one line per account (amounts on the same account are added).
     *
     * @return list<array<string, mixed>>
     */
    public static function moneyLines(Business $business, array $rows, string $field = 'payments'): array
    {
        $byAccount = [];

        foreach (array_values($rows) as $i => $row) {
            if (blank($row['amount'] ?? null) && blank($row['account_id'] ?? null)) {
                continue;
            }

            $amount = Money::toPaisa(self::taka($row['amount'] ?? '0'));

            if ($amount <= 0) {
                continue;
            }

            $ok = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
                ->where('id', $row['account_id'] ?? null)->where('is_payment_account', true)->where('status', Account::ACTIVE)->exists();

            if (! $ok) {
                throw new SalesException('payment_account', [], "$field.$i.account_id");
            }

            $byAccount[(string) $row['account_id']] = ($byAccount[(string) $row['account_id']] ?? 0) + $amount;
        }

        $out = [];
        foreach ($byAccount as $accountId => $amount) {
            $out[] = ['line_kind' => 'payment', 'account_id' => $accountId, 'amount_paisa' => $amount];
        }

        return $out;
    }

    /**
     * Selling costs the business paid itself (transport, toll): Dr the expense
     * heading / Cr the money account, outside the bill (FR-M12.01-11).
     *
     * @return list<array<string, mixed>>
     */
    public static function chargeLines(Business $business, array $rows): array
    {
        $out = [];

        foreach (array_values($rows) as $i => $row) {
            if (blank($row['amount'] ?? null)) {
                continue;
            }

            $amount = Money::toPaisa(self::taka($row['amount']));

            if ($amount <= 0) {
                continue;
            }

            $base = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Account::ACTIVE);
            $heading = (clone $base)->where('id', $row['account_id'] ?? null)->where('is_category', true)->where('account_type', 'expense')->exists();
            $from = (clone $base)->where('id', $row['paid_from_account_id'] ?? null)->where('is_payment_account', true)->exists();

            if (! $heading) {
                throw new SalesException('charge_account', [], "charges.$i.account_id");
            }
            if (! $from) {
                throw new SalesException('payment_account', [], "charges.$i.paid_from_account_id");
            }

            $out[] = [
                'line_kind' => 'charge',
                'account_id' => (string) $row['account_id'],
                'paid_from_account_id' => (string) $row['paid_from_account_id'],
                'amount_paisa' => $amount,
                'description' => filled($row['description'] ?? null) ? mb_substr((string) $row['description'], 0, 200) : null,
            ];
        }

        return $out;
    }

    /** A discount in paisa: "amount" in taka, or "percent" of $base (2 decimals, rounded half up). */
    public static function discount(string $type, mixed $value, int $base): int
    {
        if (blank($value)) {
            return 0;
        }

        if ($type === 'percent') {
            $hundredths = Num::parse((string) $value, 2);

            return Num::mulDiv($base, $hundredths, 10000);
        }

        return Money::toPaisa(self::taka($value));
    }

    /**
     * Spread $amount over $weights in proportion, whole paisa; the last line
     * with a weight takes what rounding leaves, so the shares add up exactly.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    public static function spread(int $amount, array $weights): array
    {
        $shares = array_fill(0, count($weights), 0);
        $sum = array_sum($weights);

        if ($amount <= 0 || $sum <= 0) {
            return $shares;
        }

        $last = null;
        foreach ($weights as $i => $w) {
            if ($w > 0) {
                $last = $i;
            }
        }

        $given = 0;
        foreach ($weights as $i => $w) {
            if ($i === $last) {
                $shares[$i] = $amount - $given;
                break;
            }
            $shares[$i] = Num::mulDiv($amount, $w, $sum);
            $given += $shares[$i];
        }

        return $shares;
    }

    /** "1,200.5" or 1200.5 → "1200.50" for Money::toPaisa (digits already English). */
    public static function taka(mixed $value): string
    {
        return Num::format(Num::parse((string) $value, 2), 2);
    }
}
