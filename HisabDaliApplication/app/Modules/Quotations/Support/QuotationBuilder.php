<?php

namespace App\Modules\Quotations\Support;

use App\Models\Business;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;

/**
 * Turns the quotation form into lines and totals, worked out on the server
 * the same way a sale is (App\Modules\Sales\Support\SaleBuilder), so the
 * invoice made later shows the same figures:
 *
 *  - amount = round₂(qty × rate), the rate per entered unit in paisa;
 *  - a line's own discount (taka or %), then the bill discount (taka or %
 *    of the bill after line discounts) spread over the lines in proportion
 *    (SaleBuilder::spread), kept per line as bill_share_paisa;
 *  - total = subtotal − all discounts; the estimated VAT per line (M13.18
 *    VatBook::lineVat on the line after discount) only when VAT is on.
 *
 * Added by hand.
 */
final class QuotationBuilder
{
    /**
     * @param  array<string, mixed>  $input  validated form data: quote_date, items[], bill_discount_type, bill_discount_value
     * @return array{lines: list<array<string, mixed>>, totals: array{subtotal: int, discount: int, total: int, vat: int}, bill: array{type: string, value: ?string, paisa: int}}
     *
     * @throws QuotationException
     */
    public static function build(Business $business, array $input): array
    {
        $businessId = (string) $business->getKey();
        $date = (string) $input['quote_date'];
        $rows = array_values((array) ($input['items'] ?? []));
        $max = (int) QuotationSettings::get('max_item_lines');

        if ($rows === []) {
            throw new QuotationException('no_lines', [], 'items');
        }
        if (count($rows) > $max) {
            throw new QuotationException('too_many_lines', ['max' => $max], 'items');
        }

        $items = Item::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereIn('id', array_column($rows, 'item_id'))->with(['baseUnit', 'packUnit'])->get()->keyBy('id');

        $lines = [];

        foreach ($rows as $i => $row) {
            $n = $i + 1;
            /** @var Item|null $item */
            $item = $items->get($row['item_id'] ?? null);

            if (! $item || $item->status !== Item::ACTIVE) {
                throw new QuotationException('item_missing', ['n' => $n], "items.$i.item_id");
            }

            if (ItemUnits::factor($item, $business, $row['unit_id'] ?? null, $date) === null) {
                throw new QuotationException('unit_not_for_item', ['item' => $item->name], "items.$i.unit_id");
            }

            $qty = Num::parse((string) ($row['qty'] ?? '0'), Num::QTY);
            if ($qty <= 0) {
                throw new QuotationException('qty_required', ['n' => $n], "items.$i.qty");
            }

            $rate = Money::toPaisa(SaleBuilder::taka($row['rate'] ?? '0'));
            $amount = Num::mulDiv($qty, $rate, 1000);

            if ($amount > (int) config('hisabdali.ledger.max_amount_paisa', 99999999999999)) {
                throw new QuotationException('amount_too_large', ['n' => $n], "items.$i.qty");
            }

            $type = ($row['discount_type'] ?? 'amount') === 'percent' ? 'percent' : 'amount';
            $value = filled($row['discount_value'] ?? null) ? (string) $row['discount_value'] : null;
            $own = SaleBuilder::discount($type, $value, $amount);

            if ($own > $amount) {
                throw new QuotationException('line_discount_over', ['item' => $item->name], "items.$i.discount_value");
            }

            $description = trim((string) ($row['description'] ?? ''));

            $lines[] = [
                'line_no' => $n,
                'item_id' => (string) $item->id,
                'unit_id' => (string) $row['unit_id'],
                'description' => mb_substr($description !== '' ? $description : (string) $item->name, 0, 200),
                'qty' => Num::format($qty, 3),
                'rate_paisa' => $rate,
                'amount_paisa' => $amount,
                'discount_type' => $type,
                'discount_value' => $value,
                'discount_paisa' => $own,
                'bill_share_paisa' => 0,
                'vat_paisa' => 0,
                'vat_percent' => null,
                'price_source' => filled($row['price_source'] ?? null) ? mb_substr((string) $row['price_source'], 0, 100) : null,
            ];
        }

        $subtotal = array_sum(array_column($lines, 'amount_paisa'));
        $afterOwn = $subtotal - array_sum(array_column($lines, 'discount_paisa'));
        $billType = ($input['bill_discount_type'] ?? 'amount') === 'percent' ? 'percent' : 'amount';
        $bill = SaleBuilder::discount($billType, $input['bill_discount_value'] ?? null, $afterOwn);

        if ($bill > $afterOwn) {
            throw new QuotationException('bill_discount_over', [], 'bill_discount_value');
        }

        $shares = SaleBuilder::spread($bill, array_map(fn ($l) => $l['amount_paisa'] - $l['discount_paisa'], $lines));
        $showVat = (bool) QuotationSettings::get('show_vat_estimate') && Bridges::vatEnabled($business);

        foreach ($lines as $i => &$line) {
            $line['bill_share_paisa'] = $shares[$i];

            if ($showVat) {
                $vat = Bridges::lineVat($business, $line['item_id'], $line['amount_paisa'] - $line['discount_paisa'] - $shares[$i], $date);
                $line['vat_paisa'] = $vat['vat_paisa'];
                $line['vat_percent'] = $vat['kind'] === 'none' ? null : $vat['percent'];
            }
        }
        unset($line);

        $discount = array_sum(array_column($lines, 'discount_paisa')) + $bill;

        return [
            'lines' => $lines,
            'totals' => [
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $subtotal - $discount,
                'vat' => array_sum(array_column($lines, 'vat_paisa')),
            ],
            'bill' => ['type' => $billType, 'value' => filled($input['bill_discount_value'] ?? null) ? (string) $input['bill_discount_value'] : null, 'paisa' => $bill],
        ];
    }
}
