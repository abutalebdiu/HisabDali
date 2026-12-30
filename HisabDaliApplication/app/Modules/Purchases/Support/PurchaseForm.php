<?php

namespace App\Modules\Purchases\Support;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Items\Models\Item;
use App\Modules\Purchases\Support\Types\PurchaseType;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;

/**
 * What the purchase and payment forms need to draw: choices for every
 * picker (items with their units and last rate, stores, money accounts,
 * fixed-asset and expense accounts, assets, suppliers with their balance)
 * and the old values of a purchase being corrected.
 */
final class PurchaseForm
{
    /** id => "1010 নগদ টাকা" of the active money accounts (cash, bank, bKash, Nagad …). */
    public static function paymentAccounts(Business $business): array
    {
        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()
            ->where('is_payment_account', true)->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => $a->optionLabel()])->all();
    }

    /** id => label of the active expense accounts, for a charge not added to cost. */
    public static function expenseAccounts(Business $business): array
    {
        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()
            ->where('account_type', 'expense')->where('is_category', true)->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => $a->optionLabel()])->all();
    }

    /**
     * Items for the purchase form, with what its script needs:
     * id => [name, stocked, units [id => label], factors [id => millionths of the base unit], unit, rate].
     * The rate offered is the rate of the item's last purchase, else its buying price; it is that of `unit`, and the
     * script turns it into another unit with the factors (batch 47: a bag was offered at the price of a kilo).
     */
    public static function items(Business $business): array
    {
        $last = self::lastRates($business);
        // Batch 39 (M64.04): the company told a new price since the last purchase: the form starts from that one.
        foreach (\App\Modules\PriceChanges\Support\PriceNow::toBuyAt($business) as $id => $told) {
            if (! isset($last[$id]) || $told['day'] >= $last[$id]['day']) {
                $last[$id] = ['rate' => PurchaseText::plain($told['rate'])] + $told;
            }
        }
        $out = [];

        $items = Item::query()->where('status', Item::ACTIVE)->with(['baseUnit', 'packUnit'])->orderBy('name')->get();
        $many = ItemUnits::forMany($items, $business);

        foreach ($items as $item) {
            $stocked = (bool) $item->track_stock && $item->item_type !== 'service';
            $units = $many[(string) $item->id]['units'];
            $factors = array_map(fn (array $o) => $o['factor'], $many[(string) $item->id]['options']);
            // A unit the product no longer has says nothing about the price of another.
            $lastRow = isset($last[$item->id]) && isset($units[$last[$item->id]['unit_id']]) ? $last[$item->id] : null;
            $unit = $lastRow ? $lastRow['unit_id'] : $many[(string) $item->id]['unit'];

            $out[$item->id] = [
                'name' => $item->name.($stocked ? '' : ' · '.__('purchases.no_stock_mark')),
                'stocked' => $stocked,
                'units' => $units === [] && $item->base_unit_id ? [$item->base_unit_id => $item->unitSymbol()] : $units,
                'factors' => $factors,
                'unit' => $unit,
                'rate' => $lastRow ? $lastRow['rate'] : ($item->buy_price === null ? '' : PurchaseText::plain(Num::format(Num::mulDiv(Num::parse((string) $item->buy_price, Num::RATE), $factors[$unit] ?? 1000000, 1000000), Num::RATE))),
            ];
        }

        return $out;
    }

    /** Stores for a picker, main store first; those of a purchase that is there already stay. @param array<int, mixed> $keep ids */
    public static function stores(Business $business, array $keep = []): array
    {
        return Stores::options($business, keep: array_values(array_unique(array_filter($keep, fn ($id) => is_string($id) && \Illuminate\Support\Str::isUuid($id)))));
    }

    public static function defaultStore(Business $business): string
    {
        return (string) Stores::ensureDefault($business)->id;
    }

    /** $keep: account ids the purchase that is corrected already stands on. */
    public static function fixedAssetAccounts(Business $business, array $keep = []): array
    {
        return PurchaseType::fixedAssetAccounts($business->getKey(), $keep);
    }

    /** Own machines and buildings (M33.01) a fixed-asset line may name. */
    public static function assets(): array
    {
        return Asset::options(['machine', 'building', 'equipment', 'vehicle']);
    }

    /**
     * Form values of an old purchase, for "ঠিক করুন" (FR-M11.01-13): the
     * same keys the form posts.
     */
    public static function valuesOf(Voucher $purchase): array
    {
        $lines = $purchase->lines()->get();
        $paid = $lines->where('line_kind', VoucherLine::PAYMENT);

        return [
            'voucher_date' => $purchase->voucher_date?->toDateString(),
            'party_id' => $purchase->party_id,
            'supplier_memo_no' => data_get($purchase->meta, 'supplier_memo_no'),
            'discount' => $purchase->discount_paisa > 0 ? Num::taka($purchase->discount_paisa) : '',
            'notes' => $purchase->notes,
            'lines' => $lines->where('line_kind', VoucherLine::ITEM)->values()->map(fn (VoucherLine $l) => [
                'item_id' => $l->item_id,
                'qty' => PurchaseText::plain((string) $l->qty),
                'unit_id' => $l->unit_id,
                'rate' => PurchaseText::plain((string) data_get($l->meta, 'rate', Num::taka((int) $l->rate_paisa))),
                'store_id' => $l->stock_location_id,
                'batch_no' => data_get($l->meta, 'batch_no'),
                'expiry_date' => data_get($l->meta, 'expiry_date'),
            ])->all(),
            // M13.18 (batch 9, added by hand): the VAT line is worked out again, not a fixed-asset row.
            'assets' => $lines->where('line_kind', VoucherLine::ACCOUNT)->reject(fn (VoucherLine $l) => \App\Modules\Vat\Support\VatLines::isCarrier($l))->values()->map(fn (VoucherLine $l) => [
                'account_id' => $l->account_id, 'asset_id' => $l->asset_id, 'amount' => Num::taka((int) $l->amount_paisa), 'description' => $l->description,
            ])->all(),
            'charges' => $lines->where('line_kind', VoucherLine::CHARGE)->values()->map(fn (VoucherLine $l) => [
                'description' => $l->description, 'amount' => Num::taka((int) $l->amount_paisa), 'paid_from_account_id' => $l->paid_from_account_id,
                'add_to_cost' => $l->add_to_cost ? '1' : '', 'account_id' => $l->account_id,
            ])->all(),
            'pay_mode' => $paid->isEmpty() ? 'none' : ($purchase->paid_paisa >= $purchase->total_paisa ? 'full' : 'part'),
            'payments' => $paid->values()->map(fn (VoucherLine $l) => ['account_id' => $l->account_id, 'amount' => Num::taka((int) $l->amount_paisa)])->all(),
        ];
    }

    /** item id => ['rate' => "1400", 'unit_id' => …] of each item's newest posted purchase line. */
    private static function lastRates(Business $business): array
    {
        $out = [];

        VoucherLine::withoutGlobalScope('business')
            ->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')
            ->where('vouchers.business_id', $business->getKey())
            ->where('vouchers.voucher_type', 'purchase')
            ->where('vouchers.status', Voucher::POSTED)
            ->where('voucher_lines.line_kind', VoucherLine::ITEM)
            ->orderByDesc('vouchers.voucher_date')->orderByDesc('vouchers.created_at')
            ->limit(500)
            ->get(['voucher_lines.item_id', 'voucher_lines.unit_id', 'voucher_lines.rate_paisa', 'voucher_lines.meta', 'vouchers.voucher_date as day'])
            ->each(function ($row) use (&$out) {
                if (! isset($out[$row->item_id])) {
                    $out[$row->item_id] = [
                        'unit_id' => (string) $row->unit_id,
                        'day' => substr((string) $row->getAttribute('day'), 0, 10),
                        'rate' => PurchaseText::plain((string) (data_get($row->meta, 'rate') ?? Num::taka((int) $row->rate_paisa))),
                    ];
                }
            });

        return $out;
    }
}
