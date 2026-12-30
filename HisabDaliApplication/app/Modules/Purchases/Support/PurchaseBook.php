<?php

namespace App\Modules\Purchases\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Funds\Support\Funds;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\ItemUnits;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turns the purchase pages' input into vouchers of the voucher engine
 * (M13.12) and keeps the rules around them that are not the voucher's own
 * (M11.01–M11.04):
 *
 *  - purchase(): item lines (qty × rate, unit factor, store), fixed-asset
 *    lines, charges, discount shares and payment lines; a quick-added
 *    supplier; the supplier role (FR-M11.01-15)
 *  - correct(): "ঠিক করুন": the new purchase first, then the old one
 *    reversed, in one transaction (FR-M11.01-13)
 *  - purchaseReturn(): return lines against a purchase, settle against the
 *    balance owed and/or money back (M11.03)
 *  - payment(): a supplier payment with an optional set-off, and the
 *    allocation note over open purchases (M11.02)
 *  - reverse(): with the purchase rules checked first (FR-M11.01-11)
 *
 * Every amount is worked out here on the server from quantities and rates
 * (FR-M11.01-02: never taken from the client). Money comes in as typed
 * taka ("1400.5"), quantities and rates as decimals.
 */
final class PurchaseBook
{
    // ------------------------------------------------------------------ purchase

    /**
     * Build the header and lines of a purchase without saving.
     *
     * @return array{header: array, lines: list<array>, total: int, warnings: list<string>}
     */
    public static function build(Business $business, array $data, ?string $partyId): array
    {
        $date = (string) $data['voucher_date'];
        $headerStore = $data['store_id'] ?? null;
        $lines = [];
        $warnings = [];

        foreach ((array) ($data['lines'] ?? []) as $row) {
            $item = Item::query()->findOrFail($row['item_id']);
            $stocked = (bool) $item->track_stock && $item->item_type !== 'service';
            $factor = ItemUnits::factor($item, $business, $row['unit_id'] ?? null, $date) ?? 1000000;
            $qty = Num::parse((string) $row['qty'], Num::QTY);
            $rate = Num::parse((string) $row['rate'], Num::RATE);
            $qtyBase = Num::toBase($qty, $factor);
            $store = $stocked ? ($row['store_id'] ?? null ?: $headerStore ?: Stores::ensureDefault($business)->id) : null;
            $expiry = $stocked ? ($row['expiry_date'] ?? null) : null;

            if ($rate === 0) {
                $warnings[] = __('purchases.messages.zero_rate', ['item' => $item->name]);
            }

            if ($expiry && CarbonImmutable::parse($expiry)->diffInDays(CarbonImmutable::parse($date), true) <= (int) PurchaseSettings::get('expiry_warn_days')) {
                $warnings[] = __('purchases.messages.expiry_soon', [
                    'item' => $item->name, 'days' => \App\Support\Display::number(PurchaseSettings::get('expiry_warn_days')),
                    'date' => \App\Support\Display::date(CarbonImmutable::parse($expiry)),
                ]);
            }

            $lines[] = [
                'line_kind' => VoucherLine::ITEM,
                'item_id' => $item->id,
                'stock_location_id' => $store,
                'description' => mb_substr($item->name, 0, 200),
                'qty' => Num::format($qty, 3),
                'unit_id' => $row['unit_id'] ?? $item->base_unit_id,
                'factor' => Num::format($factor, 6),
                'qty_base' => Num::format($qtyBase, 3),
                'rate_paisa' => intdiv($rate + 50, 100),
                // Batch 46 (M82.04): a market is paid by the sum of a row, kept to the paisa; only our own services send it.
                'amount_paisa' => isset($row['amount_paisa']) ? (int) $row['amount_paisa'] : PurchaseMath::amount($qty, $rate),
                'operation_id' => $stocked ? null : ($row['operation_id'] ?? null ?: null),
                'asset_id' => $stocked ? null : ($row['asset_id'] ?? null ?: null),
                'meta' => array_filter([
                    'rate' => Num::format($rate, 4),
                    'batch_no' => $stocked && filled($row['batch_no'] ?? null) ? strtoupper((string) $row['batch_no']) : null,
                    'expiry_date' => $expiry,
                    'non_stock' => $stocked ? null : true,
                ], fn ($v) => $v !== null),
            ];
        }

        foreach ((array) ($data['assets'] ?? []) as $row) {
            $lines[] = [
                'line_kind' => VoucherLine::ACCOUNT,
                'account_id' => $row['account_id'],
                'asset_id' => $row['asset_id'] ?? null ?: null,
                'description' => mb_substr((string) ($row['description'] ?? '') ?: __('purchases.asset_line', [], 'bn'), 0, 200),
                'amount_paisa' => self::paisa($row['amount']),
                'side' => 'debit',
            ];
        }

        // Discount shared over item and account lines by amount (FR-M11.01-03).
        $discount = self::paisa($data['discount'] ?? '0');
        $weights = [];
        foreach ($lines as $i => $l) {
            $weights[$i] = (int) $l['amount_paisa'];
        }
        $subtotal = array_sum($weights);

        if ($discount > $subtotal) {
            throw new VoucherException('discount_above_subtotal', __('purchases.messages.discount_too_much'), ['field' => 'discount']);
        }

        foreach (PurchaseMath::discountShares($discount, $weights) as $i => $share) {
            $lines[$i]['discount_paisa'] = $share;
        }

        // M13.18 VAT (batch 9, added by hand): with VAT on and purchase VAT kept (VatBook::onPurchases),
        // each item line gets its input VAT after its discount share (meta.vat) and VAT-exclusive VAT is
        // one account line on 1150, so the total owed to the supplier includes it. Fixed-asset lines take
        // no VAT [to confirm]. With VAT off nothing here changes the purchase. own_vat false (batch 13, M17.06): the total
        // was fixed elsewhere (an online order already paid), so the business's own VAT settings do not touch it.
        $vat = ['vat' => 0, 'exclusive' => 0, 'carrier' => null];
        if (($data['own_vat'] ?? true) && \App\Modules\Vat\Support\VatBook::onPurchases($business)) {
            $vat = \App\Modules\Vat\Support\VatLines::apply($business, $lines, 'input');
            $lines = $vat['lines'];
            if ($vat['carrier']) {
                $lines[] = $vat['carrier'];
            }
        }

        $total = $subtotal - $discount + $vat['exclusive'];

        $cash = Suppliers::accountId($business, PurchaseSettings::account('cash'));
        $chargeExpense = Suppliers::accountId($business, PurchaseSettings::chargeExpenseAccount($business));

        foreach ((array) ($data['charges'] ?? []) as $row) {
            $add = (bool) ($row['add_to_cost'] ?? false);
            $lines[] = [
                'line_kind' => VoucherLine::CHARGE,
                'description' => mb_substr((string) $row['description'], 0, 200),
                'amount_paisa' => self::paisa($row['amount']),
                'paid_from_account_id' => $row['paid_from_account_id'] ?? $cash,
                'add_to_cost' => $add,
                'account_id' => $add ? null : ($row['account_id'] ?? null ?: $chargeExpense),
            ];
        }

        // Charge shares on the stocked lines, kept on the line for the screen (the type works them out again).
        $stockedKeys = [];
        foreach ($lines as $i => $l) {
            $stockedKeys[$i] = $l['line_kind'] === VoucherLine::ITEM && $l['stock_location_id'] !== null;
        }
        foreach (PurchaseMath::costs($lines, $stockedKeys) as $i => $c) {
            if ($lines[$i]['line_kind'] === VoucherLine::ITEM && $c['charge'] > 0) {
                $lines[$i]['meta']['charge_share_paisa'] = $c['charge'];
            }
        }

        // What was paid now (pay_mode): full = one line for the total, none = nothing, part = the typed lines.
        $mode = (string) ($data['pay_mode'] ?? 'full');
        $payments = array_values(array_filter((array) ($data['payments'] ?? []), fn ($p) => filled($p['amount'] ?? null) || $mode === 'full'));

        if ($mode === 'full' && $total > 0) {
            $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $payments[0]['account_id'] ?? $cash, 'amount_paisa' => $total];
        } elseif ($mode === 'part') {
            foreach ($payments as $p) {
                if (filled($p['amount'] ?? null) && self::paisa($p['amount']) > 0) {
                    $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $p['account_id'] ?? $cash, 'amount_paisa' => self::paisa($p['amount'])];
                }
            }
        }

        $paid = array_sum(array_map(fn ($l) => $l['line_kind'] === VoucherLine::PAYMENT ? $l['amount_paisa'] : 0, $lines));

        // MSG-M11.01-14: an advance with this supplier is used up by what is left unpaid.
        if ($partyId && $total - $paid > 0) {
            $owed = Suppliers::owed($business, $partyId);
            if ($owed < 0) {
                $warnings[] = __('purchases.messages.supplier_advance_used', [
                    'supplier' => Party::query()->whereKey($partyId)->value('name'), 'advance' => PurchaseText::money(-$owed),
                ]);
            }
        }

        // FR-M11.01-12: the same memo number of the same supplier in the last 365 days.
        $memo = trim((string) ($data['supplier_memo_no'] ?? ''));
        if ($partyId && $memo !== '') {
            $since = CarbonImmutable::parse($date)->subDays((int) PurchaseSettings::get('memo_repeat_days'))->toDateString();
            $same = Voucher::query()->ofType('purchase')->posted()->where('party_id', $partyId)
                ->where('voucher_date', '>=', $since)->where('meta->supplier_memo_no', $memo)
                ->when($data['except_voucher_id'] ?? null, fn ($q, $id) => $q->whereKeyNot($id))->first();
            if ($same) {
                $warnings[] = __('purchases.messages.memo_no_exists', [
                    'supplier' => $same->party?->name, 'memo_no' => \App\Support\Display::number($memo),
                    'date' => \App\Support\Display::date($same->voucher_date), 'number' => $same->number,
                ]);
            }
        }

        $header = [
            'voucher_date' => $date,
            'party_id' => $partyId,
            // null: the engine takes Σ of the lines' own shares above (same rounding as the screen).
            'discount_paisa' => null,
            'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
            'meta' => array_filter(['supplier_memo_no' => $memo !== '' ? $memo : null], fn ($v) => $v !== null),
        ];

        return ['header' => $header, 'lines' => $lines, 'total' => $total, 'warnings' => $warnings];
    }

    /**
     * Save a purchase: quick-added supplier, the voucher, the supplier role, in one transaction.
     * $origin and $channel are for the sync push (App\Modules\Sync VoucherWriter), added 22 Dec 2026.
     */
    public static function purchase(Business $business, array $data, ?string $userId = null, array $extraMeta = [], string $origin = 'web', ?string $channel = null): Voucher
    {
        return DB::transaction(function () use ($business, $data, $userId, $extraMeta, $origin, $channel) {
            $party = self::partyFor($business, $data);
            $built = self::build($business, $data, $party?->id);
            $built['header']['meta'] += $extraMeta;
            // Batch 30 (M48.05): the fund of the purchase that is being corrected; else the engine reads the form.
            array_key_exists('fund_id', $data) && $built['header']['fund_id'] = $data['fund_id'];

            $voucher = Vouchers::create($business, 'purchase', $built['header'], $built['lines'], $userId, $origin, $channel);

            if ($party) {
                Suppliers::ensureRole($party, $voucher);
            }

            return $voucher;
        }, BooksLock::ATTEMPTS);
    }

    /**
     * "ঠিক করুন" (FR-M11.01-13): the corrected purchase is posted first and
     * the old one reversed second, so goods partly used can still be
     * corrected when the quantity stays. The new purchase notes the old one
     * in meta.corrects (ref_voucher_id stays empty: the engine refuses to
     * reverse a voucher that others point to).
     *
     * @return array{0: Voucher, 1: Voucher} [old, new]
     */
    public static function correct(Business $business, Voucher $old, array $data, string $reason, ?string $userId = null): array
    {
        self::assertReversible($old);

        // Batch 30 (M48.05): it keeps its fund, which is asked when both halves are done.
        return DB::transaction(fn () => Funds::correcting((string) $old->business_id, function () use ($business, $old, $data, $reason, $userId) {
            $new = self::purchase($business, $data + Funds::keep($old), $userId, ['corrects_voucher_id' => $old->id, 'corrects_number' => $old->number]);
            $old = Vouchers::reverse($old, $reason, $userId);

            Audit::record('core.purchase.purchase.corrected', $new,
                summary: __('purchases.messages.corrected', ['old' => $old->number, 'new' => $new->number], 'bn'),
                meta: ['old_id' => $old->id, 'new_id' => $new->id, 'reason' => $reason]);

            return [$old, $new];
        }), BooksLock::ATTEMPTS);
    }

    /** A purchase may be reversed: posted and no unreversed return of it (FR-M11.01-11, MSG-M11.01-08). */
    public static function assertReversible(Voucher $purchase): void
    {
        if (! $purchase->isPosted()) {
            throw new VoucherException('already_reversed', __('purchases.messages.already_reversed'));
        }

        $return = Voucher::query()->ofType('purchase_return')->posted()->where('ref_voucher_id', $purchase->id)->first();

        if ($return) {
            throw new VoucherException('has_return', __('purchases.messages.has_return', ['return_number' => $return->number]));
        }
    }

    /** Reverse any of the three types (the engine reverses entry and stock). */
    public static function reverse(Voucher $voucher, string $reason, ?string $userId = null): Voucher
    {
        if ($voucher->voucher_type === 'purchase') {
            self::assertReversible($voucher);
        } elseif (! $voucher->isPosted()) {
            throw new VoucherException('already_reversed', __('purchases.messages.already_reversed'));
        }

        return Vouchers::reverse($voucher, $reason, $userId);
    }

    // ------------------------------------------------------------------ return

    /**
     * Save a return against a purchase (M11.03). $data: voucher_date,
     * lines (ref_line_id => [qty, store_id]), settle_due (taka or empty =
     * as much as is owed), refund_account_id, reason. Batch 40: a line may give
     * qty_base instead of qty, and settle_all leaves the whole value with him.
     */
    public static function purchaseReturn(Business $business, Voucher $purchase, array $data, ?string $userId = null): Voucher
    {
        if (! $purchase->isPosted()) {
            throw new VoucherException('original_reversed', __('purchase_returns.messages.original_reversed', ['number' => $purchase->number]));
        }

        $original = $purchase->lines()->get()->keyBy('id');
        $lines = [];
        $total = 0;
        // M13.18 (batch 9, added by hand): input VAT already taken back on each purchase line.
        $vatBefore = \App\Modules\Vat\Support\VatLines::returnedVat($original->keys()->map(fn ($id) => (string) $id)->all(), 'purchase_return');
        $left = PurchaseDues::returnable($purchase->setRelation('lines', $original->values()));
        $vatBack = 0;
        // Batch 40: what went back of each line in paisa, so that the return that empties a line takes the rest (as a return of a sale does) and never more than was paid for it.
        $sentBack = VoucherLine::withoutGlobalScope('business')->join('vouchers', 'vouchers.id', '=', 'voucher_lines.voucher_id')->whereIn('voucher_lines.ref_line_id', $original->keys()->all())
            ->where('vouchers.voucher_type', 'purchase_return')->where('vouchers.status', Voucher::POSTED)->groupBy('voucher_lines.ref_line_id')->selectRaw('voucher_lines.ref_line_id, sum(voucher_lines.amount_paisa) as paisa')->pluck('paisa', 'ref_line_id');

        foreach ((array) ($data['lines'] ?? []) as $refId => $row) {
            $ref = $original[$refId] ?? null;
            // Batch 40 (M66.04): qty_base = in the smallest unit of the good, for three books out of a dozen; only our own services send it.
            $small = $ref && filled($row['qty_base'] ?? null);
            $qty = Num::parse((string) ($row[$small ? 'qty_base' : 'qty'] ?? '0'), Num::QTY);

            if (! $ref || $qty <= 0) {
                continue;
            }

            $factor = $small ? 1000000 : (Num::parse((string) ($ref->factor ?? '1'), Num::FACTOR) ?: 1000000);
            $qtyBase = ItemUnits::wholePieces(Num::toBase($qty, $factor), $factor, $ref->item); // batch 46 (M83.03)
            $rest = max(0, $ref->netPaisa() - (int) ($sentBack[$ref->id] ?? 0));
            $value = isset($left[$ref->id]) && $qtyBase >= $left[$ref->id]['left'] ? $rest : min($rest, PurchaseMath::returnValue($ref->netPaisa(), $qtyBase, Num::parse((string) $ref->qty_base, Num::QTY)));
            $total += $value;

            $lines[] = [
                'line_kind' => VoucherLine::ITEM,
                'item_id' => $ref->item_id,
                'stock_location_id' => $row['store_id'] ?? null ?: $ref->stock_location_id,
                'description' => $ref->description,
                'qty' => Num::format($qty, 3),
                'unit_id' => $small ? $ref->item->base_unit_id : $ref->unit_id,
                'factor' => $small ? Num::format($factor, 6) : (string) $ref->factor,
                'qty_base' => Num::format($qtyBase, 3),
                'rate_paisa' => $small ? Num::mulDiv((int) $ref->rate_paisa, 1000000, Num::parse((string) ($ref->factor ?? '1'), Num::FACTOR) ?: 1000000) : $ref->rate_paisa,
                'amount_paisa' => $value,
                'ref_line_id' => $ref->id,
                'meta' => array_filter(['batch_no' => data_get($ref->meta, 'batch_no'), 'expiry_date' => data_get($ref->meta, 'expiry_date'),
                    // Batch 37 (M60.04): the lot the page was opened for; LotTracker checks that it is this item's and holds so much. Out of date is why it goes back.
                    'lot_id' => $row['lot_id'] ?? null, 'confirm_expired' => filled($row['lot_id'] ?? null) ? true : null,
                    // Batch 38 (M63.01): which pieces go back (ids of serial_units).
                    'serials' => array_values(array_filter((array) ($row['serials'] ?? []), is_string(...)))]),
            ];

            // M13.18 (batch 9, added by hand): the line's input VAT goes back in proportion to the
            // quantity returned; the return that empties the line takes the rest.
            $vatShare = \App\Modules\Vat\Support\VatLines::returnShare($ref, $qtyBase, Num::parse((string) $ref->qty_base, Num::QTY),
                isset($left[$ref->id]) && $qtyBase >= $left[$ref->id]['left'], (int) ($vatBefore[(string) $ref->id] ?? 0));
            if ($vatShare !== null && $vatShare['vat_paisa'] > 0) {
                $lines[array_key_last($lines)]['meta']['vat'] = $vatShare;
                $vatBack += $vatShare['inclusive'] ? 0 : $vatShare['vat_paisa'];
            }
        }

        // M13.18 (batch 9, added by hand): VAT-exclusive input VAT comes back off 1150 (one account line).
        if ($vatBack > 0) {
            $lines[] = \App\Modules\Vat\Support\VatLines::carrier($business, 'input', $vatBack, 'credit');
            $total += $vatBack;
        }

        if ($lines === []) {
            throw new VoucherException('no_lines', __('purchase_returns.messages.no_qty'), ['field' => 'lines']);
        }

        // How the supplier settles (FR-M11.03-02, -04): off the balance owed, the rest as money back.
        $owed = $purchase->party_id ? max(0, Suppliers::owed($business, $purchase->party_id)) : 0;
        $settle = ($data['settle_all'] ?? false) ? $total : (filled($data['settle_due'] ?? null) ? self::paisa($data['settle_due']) : min($total, $owed)); // batch 40: settle_all = all of it stays with him, off what is owed now or later

        if (! $purchase->party_id && $settle > 0) {
            throw new VoucherException('refund_only', __('purchase_returns.messages.refund_only'), ['field' => 'settle_due']);
        }

        if ($settle > $total) {
            throw new VoucherException('settle_above_value', __('purchase_returns.messages.settle_too_much', ['amount' => PurchaseText::money($total)]), ['field' => 'settle_due']);
        }

        if ($total - $settle > 0) {
            $lines[] = [
                'line_kind' => VoucherLine::PAYMENT,
                'account_id' => $data['refund_account_id'] ?? null ?: Suppliers::accountId($business, PurchaseSettings::account('cash')),
                'amount_paisa' => $total - $settle,
            ];
        }

        $header = [
            'voucher_date' => (string) $data['voucher_date'],
            'party_id' => $purchase->party_id,
            'ref_voucher_id' => $purchase->id,
            'discount_paisa' => 0,
            'notes' => (string) $data['reason'],
            'meta' => ['original_number' => $purchase->number],
        ];

        return DB::transaction(fn () => Vouchers::create($business, 'purchase_return', $header, $lines, $userId));
    }

    // ------------------------------------------------------------------ payment

    /**
     * Save a supplier payment (M11.02). $data: party_id, voucher_date,
     * payments [[account_id, amount]], setoff_amount, purchase_ids (the
     * purchases to note the money against, oldest first; empty = all open),
     * notes. $origin and $channel are for the sync push, as in purchase().
     */
    public static function payment(Business $business, array $data, ?string $userId = null, string $origin = 'web', ?string $channel = null): Voucher
    {
        $party = Party::query()->findOrFail($data['party_id']);
        $lines = [];
        $total = 0;

        foreach ((array) ($data['payments'] ?? []) as $p) {
            $amount = filled($p['amount'] ?? null) ? self::paisa($p['amount']) : 0;
            if ($amount > 0) {
                $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $p['account_id'], 'amount_paisa' => $amount];
                $total += $amount;
            }
        }

        $setOff = filled($data['setoff_amount'] ?? null) ? self::paisa($data['setoff_amount']) : 0;
        if ($setOff > 0) {
            $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => Suppliers::accountId($business, PurchaseSettings::account('receivable')),
                'party_id' => $party->id, 'amount_paisa' => $setOff, 'description' => mb_substr(__('supplier_payments.memo.setoff_line', [], 'bn'), 0, 200)];
            $total += $setOff;
        }

        if ($total <= 0) {
            throw new VoucherException('amount_required', __('supplier_payments.messages.amount_required'), ['field' => 'payments']);
        }

        array_unshift($lines, [
            'line_kind' => VoucherLine::ACCOUNT,
            'account_id' => Suppliers::accountId($business, PurchaseSettings::account('payable')),
            'party_id' => $party->id,
            'side' => 'debit',
            'amount_paisa' => $total,
            'description' => mb_substr(__('supplier_payments.memo.line', ['party' => $party->name], 'bn'), 0, 200),
        ]);

        return DB::transaction(function () use ($business, $party, $data, $lines, $total, $setOff, $userId, $origin, $channel) {
            // The business before the person, as every voucher does: it holds the business and then points to the person (batch 47).
            BooksLock::take((string) $business->getKey());
            // The balance is read inside the transaction, after the party row is locked (concurrency, M11.02 edge cases).
            DB::table('parties')->where('id', $party->id)->lockForUpdate()->first();

            $open = PurchaseDues::openPurchases($business->getKey(), $party->id);
            $chosen = array_filter((array) ($data['purchase_ids'] ?? []));
            if ($chosen !== []) {
                $open = $open->filter(fn (Voucher $p) => in_array($p->id, $chosen, true))->values();
            }
            $allocations = PurchaseDues::allocate($total, $open);
            $owedBefore = Suppliers::owed($business, $party->id);

            $voucher = Vouchers::create($business, 'supplier_payment', [
                'voucher_date' => (string) $data['voucher_date'],
                'party_id' => $party->id,
                'discount_paisa' => 0,
                'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                'meta' => array_filter([
                    'allocations' => $allocations ?: null,
                    'owed_before_paisa' => $owedBefore,
                    'advance_paisa' => max(0, $total - max(0, $owedBefore)) ?: null,
                    'setoff_paisa' => $setOff ?: null,
                    // Batch 41 (M69.05): which stays of an online agent the money is for.
                    'hotel_agent' => $data['hotel_agent'] ?? null,
                ], fn ($v) => $v !== null),
            ], $lines, $userId, $origin, $channel);

            Suppliers::ensureRole($party, $voucher);

            return $voucher;
        }, BooksLock::ATTEMPTS);
    }

    // ------------------------------------------------------------------ helpers

    /** Typed taka ("1400", "1400.5") to paisa. */
    public static function paisa(mixed $taka): int
    {
        return Num::parse((string) $taka, 2);
    }

    /** The chosen supplier, or a quick-added one (FR-M11.01-15), or none (a cash purchase). */
    private static function partyFor(Business $business, array $data): ?Party
    {
        if (filled($data['new_party_name'] ?? null)) {
            return Suppliers::quickAdd($business, (string) $data['new_party_name'], $data['new_party_mobile'] ?? null);
        }

        return filled($data['party_id'] ?? null) ? Party::query()->findOrFail($data['party_id']) : null;
    }
}
