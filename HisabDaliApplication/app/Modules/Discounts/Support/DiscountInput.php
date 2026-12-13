<?php

namespace App\Modules\Discounts\Support;

use App\Modules\Stock\Support\Num;
use Illuminate\Validation\Validator;

/**
 * M12.05 form checks of the sale form's discount fields (SRS §7.3 input
 * fields and edge cases), run from SaleRequest::withValidator after the
 * field rules. Added by hand.
 *
 *  - percent: 0 to 100 (120 → core.validation.max); the 2-decimal and
 *    Bangla-digit rules are the field rules (moneyOrZero) already;
 *  - amount: not above the line amount (qty × rate), and the bill discount
 *    not above the subtotal after line discounts (MSG-M12.05-02);
 *  - discount_total is worked out on the server only: a sent value is
 *    refused (VALIDATION_FAILED, rule server_computed, BR-M12.05-01).
 *
 * SaleBuilder works every amount out again from the same input, so these
 * checks only give the message early and on the right field.
 */
final class DiscountInput
{
    public static function check(Validator $v, array $data): void
    {
        if (array_key_exists('discount_total', $data)) {
            $v->errors()->add('discount_total', __('discounts.msg.server_computed'));
        }

        $max = (int) DiscountSettings::get('max_percent');
        $subtotal = 0;
        $own = 0;
        $known = true;

        foreach (array_values((array) ($data['items'] ?? [])) as $i => $row) {
            if (! is_array($row)) {
                continue;
            }

            $line = self::lineAmount($row);
            if ($line === null) {
                $known = false;
            } else {
                $subtotal += $line;
            }

            $value = $row['discount_value'] ?? null;
            if ($value === null || $value === '' || ! is_numeric($value) || $v->errors()->has("items.$i.discount_value")) {
                continue;
            }

            $type = (string) ($row['discount_type'] ?? 'amount');

            if ($type === 'percent') {
                if ((float) $value > $max) {
                    $v->errors()->add("items.$i.discount_value", __('validation.max.numeric', ['attribute' => __('sales.fields.discount_value'), 'max' => $max]));

                    continue;
                }
                $own += $line === null ? 0 : Num::mulDiv($line, Num::parse((string) $value, 2), 10000);
            } else {
                $paisa = Num::parse((string) $value, 2);
                if ($line !== null && $paisa > $line) {
                    $v->errors()->add("items.$i.discount_value", __('discounts.msg.over_amount'));

                    continue;
                }
                $own += $paisa;
            }
        }

        $bill = $data['bill_discount_value'] ?? null;
        if ($bill === null || $bill === '' || ! is_numeric($bill) || $v->errors()->has('bill_discount_value')) {
            return;
        }

        if ((string) ($data['bill_discount_type'] ?? 'amount') === 'percent') {
            if ((float) $bill > $max) {
                $v->errors()->add('bill_discount_value', __('validation.max.numeric', ['attribute' => __('sales.fields.bill_discount_value'), 'max' => $max]));
            }

            return;
        }

        if ($known && Num::parse((string) $bill, 2) > max(0, $subtotal - $own)) {
            $v->errors()->add('bill_discount_value', __('discounts.msg.over_amount'));
        }
    }

    /** round₂(qty × rate) in paisa, as SaleBuilder works it out; null when the row's numbers are not readable yet. */
    public static function lineAmount(array $row): ?int
    {
        $qty = $row['qty'] ?? null;
        $rate = $row['rate'] ?? null;

        if (! is_numeric($qty) || ! is_numeric($rate)) {
            return null;
        }

        return Num::mulDiv(Num::parse((string) $qty, Num::QTY), Num::parse((string) $rate, 2), 1000);
    }

    /**
     * BR-M12.05-01 line discount in paisa: round₂ of the amount, or of
     * line amount × percent ÷ 100.
     */
    public static function lineDiscount(int $lineAmount, string $type, mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return $type === 'percent'
            ? Num::mulDiv($lineAmount, Num::parse((string) $value, 2), 10000)
            : Num::parse((string) $value, 2);
    }

    /** BR-M12.05-02 discount percent of a voucher in hundredths: discount_total ÷ subtotal × 100. */
    public static function percentHundredths(int $discount, int $subtotal): int
    {
        return $subtotal > 0 ? Num::mulDiv($discount, 10000, $subtotal) : 0;
    }
}
