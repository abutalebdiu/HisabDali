<?php

namespace App\Modules\Discounts\Support;

use App\Models\Voucher;
use App\Models\VoucherLine;
use Illuminate\Support\Facades\Schema;

/**
 * M12.05 Copy what the person typed for each discount into the voucher's
 * own columns (vouchers.discount_type/discount_value, voucher_lines.
 * discount_type/discount_value/line_discount_paisa) right after a sale is
 * saved, inside the same transaction. The engine (Vouchers::create) takes
 * only its own header keys, so the sale form keeps the typed values in meta
 * and this copies them; no money changes here (amounts and posting are the
 * engine's). Added by hand; called from SalesService::createSale.
 */
final class DiscountColumns
{
    private static ?bool $ready = null;

    public static function store(Voucher $voucher): void
    {
        if (! self::ready()) {
            return;
        }

        $bill = (array) (((array) $voucher->meta)['bill_discount'] ?? []);
        if (in_array($bill['type'] ?? null, ['amount', 'percent'], true) && is_numeric($bill['value'] ?? null)) {
            Voucher::withoutGlobalScope('business')->whereKey($voucher->getKey())->update([
                'discount_type' => $bill['type'],
                'discount_value' => number_format((float) $bill['value'], 2, '.', ''),
            ]);
        }

        $lines = VoucherLine::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('line_kind', 'item')->get();

        foreach ($lines as $line) {
            $meta = (array) $line->meta;
            $input = (array) ($meta['discount_input'] ?? []);
            $own = min((int) ($meta['line_discount_paisa'] ?? 0), (int) $line->discount_paisa);
            $typed = in_array($input['type'] ?? null, ['amount', 'percent'], true) && is_numeric($input['value'] ?? null);

            if ($own === 0 && ! $typed) {
                continue;
            }

            VoucherLine::withoutGlobalScope('business')->whereKey($line->getKey())->update(array_filter([
                'discount_type' => $typed ? $input['type'] : null,
                'discount_value' => $typed ? number_format((float) $input['value'], 2, '.', '') : null,
                'line_discount_paisa' => $own,
            ], fn ($v) => $v !== null));
        }
    }

    /** The columns exist (the M12.05 migration has run). */
    private static function ready(): bool
    {
        return self::$ready ??= Schema::hasColumn('voucher_lines', 'line_discount_paisa') && Schema::hasColumn('vouchers', 'discount_type');
    }
}
