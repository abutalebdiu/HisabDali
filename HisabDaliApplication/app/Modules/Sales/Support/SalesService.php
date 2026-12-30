<?php

namespace App\Modules\Sales\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\CreditLimit;
use App\Modules\Parties\Support\PartySms;
use App\Modules\Sales\Support\Types\SaleReturnType;
use App\Modules\SalonBills\Support\PackageReturns;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M12 the steps around the voucher engine: the buyer (picked, added on the
 * spot, or none for a fully paid cash sale), the customer role
 * (FR-M12.01-04), the crop cycle of each line (SaleCycles stand-in), the
 * allocation of a collection to open sales, the lines of a return, and the
 * "has returns" rule before reversing a sale (FR-M12.01-14). Everything
 * else (numbers, saving, posting, stock, audit) is Vouchers::create and
 * Vouchers::reverse of M13.12.
 */
final class SalesService
{
    /**
     * Record a sale (M12.01). Returns the voucher and whether the buyer got
     * the customer role now.
     *
     * Added by hand (batch 10, M14.06): $channel Posting::SYNC for a bill
     * already made without internet: a due over the credit limit and a
     * shortage of stock are flagged instead of refused. Services may also
     * give client_uuid (the id the bill got on the device) and extra_flags
     * in $input; SaleRequest never passes them on.
     *
     * @return array{0: Voucher, 1: bool}
     *
     * @throws SalesException
     */
    public static function createSale(Business $business, array $input, ?string $userId = null, string $origin = 'web', ?string $channel = null): array
    {
        return DB::transaction(function () use ($business, $input, $userId, $origin, $channel) {
            [$partyId, $roleAdded] = self::buyer($business, $input);
            $input['party_id'] = $partyId;

            // Batch 38 (M63.01): numbers typed on a phone or by a service; those that are not there stay open. The pages ask first (PageSale::ready).
            if (array_filter((array) ($input['items'] ?? []), fn ($r) => is_array($r) && filled($r['numbers'] ?? null)) !== []) {
                $input['items'] = \App\Modules\Serials\Support\PageSale::loose($business, array_values($input['items']));
            }

            $built = SaleBuilder::build($business, $input);
            // Batch 27 (M43.05): a discount agreed when an order was taken counts against who agreed to it; SaleRequest never passes discount_by on.
            // Batch 38 (M62.05): the season's own discount was agreed to when it was set: only what is given on top of it counts.
            DiscountLimits::check($business, $input['discount_by'] ?? $userId, ...\App\Modules\EidSeasons\Support\SeasonPrices::aside($business, (string) $input['voucher_date'], $built['lines'], $built['totals']['subtotal'], $built['totals']['discount'], $built['discounts']));

            $lines = [];
            foreach ($built['lines'] as $line) {
                if ($line['line_kind'] === 'item' && $line['stock_location_id']) {
                    $cycle = SaleCycles::for((string) $business->getKey(), $line['item_id'], $line['stock_location_id']);
                    $line['operation_id'] = $cycle['operation_id'];
                    $line['asset_id'] = $cycle['asset_id'];
                    if ($cycle['harvest']) {
                        $line['meta']['cycle_from_harvest'] = $cycle['harvest'];
                    }
                }
                // Added by hand (batch 23, M81.11): the job card a calling service writes for; SaleRequest never passes it on.
                if ($line['line_kind'] === 'item' && ! empty($input['job_operation_id'])) {
                    $line['operation_id'] = (string) $input['job_operation_id'];
                    $line['asset_id'] = null;
                }
                $lines[] = $line;
            }

            $header = $built['header'];
            if (! empty($input['job_operation_id'])) {
                $header['operation_id'] = (string) $input['job_operation_id'];
            }
            if ($roleAdded) {
                $header['meta']['customer_role_added'] = true;
            }
            // Added by hand (batch 9, M14.01 POS, contract 4): header meta a calling service adds, such as
            // the POS bill's outlet_id. Only services set extra_meta; SaleRequest never passes it on.
            if (! empty($input['extra_meta']) && is_array($input['extra_meta'])) {
                $header['meta'] = [...(array) ($header['meta'] ?? []), ...$input['extra_meta']];
            }
            // Batch 27 (M43.05): kept on the sale, where SaleType checks the same limit once more.
            if (! empty($input['discount_by']) && $built['totals']['discount'] > 0) {
                $header['meta']['discount_by'] = (string) $input['discount_by'];
            }
            // Added by hand (batch 10, M14.06): the device's id of a POS bill, so the same bill is never saved twice.
            // Only for origin "pos": the phone's sale (origin "app") hands its data on as it came.
            // Batch 23 (M81.11): the same for the bill of a service, written by the system.
            if (in_array($origin, ['pos', 'system'], true) && ! empty($input['client_uuid'])) {
                $header['client_uuid'] = (string) $input['client_uuid'];
            }
            if ($origin === 'pos' && ! empty($input['extra_flags']) && is_array($input['extra_flags'])) {
                $header['flags'] = [...(array) ($header['flags'] ?? []), ...array_values($input['extra_flags'])];
            }

            // M10.06 credit limit (Parties module): on the web form a due over the limit is
            // refused or needs the override key and a reason; other channels only get the flag.
            // Added by hand (batch 9): the POS counter (origin "pos") is a web page too, so it is strict as well.
            // Batch 38 (M63.04): settled_paisa = what an old phone given in exchange pays in the same moment; SaleRequest never passes it on.
            $credit = CreditLimit::check($business, $partyId, max(0, CreditLimit::dueOfLines($lines) - (int) ($input['settled_paisa'] ?? 0)), $userId, $input['override_reason'] ?? null, in_array($origin, ['web', 'pos'], true) && $channel !== \App\Modules\Ledger\Support\Posting::SYNC);
            if ($credit !== null) {
                $header['flags'] = [...($header['flags'] ?? []), CreditLimit::FLAG];
                $header['meta'][CreditLimit::FLAG] = $credit;
            }

            $voucher = Vouchers::create($business, 'sale', $header, $lines, $userId, $origin, $channel);
            // M12.05 discount type and value columns (Discounts module, batch 6).
            \App\Modules\Discounts\Support\DiscountColumns::store($voucher);
            // M10.05 statement SMS to the buyer, after the commit (Parties module).
            PartySms::afterPost($voucher, $userId);

            return [$voucher, $roleAdded];
        }, BooksLock::ATTEMPTS);
    }

    /**
     * Reverse a sale with a reason (FR-M12.01-14). A sale with a posted
     * return is refused (MSG-M12.01-11).
     *
     * @throws SalesException
     */
    public static function reverseSale(Voucher $sale, string $reason, ?string $userId = null): Voucher
    {
        return DB::transaction(function () use ($sale, $reason, $userId) {
            \App\Modules\HotelBills\Support\StayKeeper::asked($sale); // batch 41 (M69.04): a bill of a guest locks his stay first
            \App\Modules\RestBills\Support\RestBillKeeper::asked($sale); // batch 46 (M82.05): a bill of a table locks its order first
            \App\Modules\GarageBills\Support\GarageKeeper::asked($sale); // batch 47 (M84.03): a bill of a garage locks its job first
            $locked = Voucher::withoutGlobalScope('business')->lockForUpdate()->findOrFail($sale->getKey());

            if ($locked->status !== SalesBook::POSTED) {
                throw new SalesException('already_reversed', ['number' => $locked->number], 'reason');
            }

            $returns = SalesBook::returnsOf($locked);
            if ($returns->isNotEmpty()) {
                throw new SalesException('has_returns', ['returns' => $returns->pluck('number')->implode(', ')], 'reason');
            }

            return Vouchers::reverse($locked, $reason, $userId);
        }, BooksLock::ATTEMPTS);
    }

    /**
     * Record money received from a buyer (M12.02), set against the buyer's
     * open sales oldest first unless the user typed the split.
     *
     * @param  array<string, mixed>  $input  party_id, voucher_date, payments, notes, allocations (sale id => taka, optional)
     *
     * @throws SalesException
     */
    public static function createCollection(Business $business, array $input, ?string $userId = null, string $origin = 'web', ?string $channel = null): Voucher
    {
        return DB::transaction(function () use ($business, $input, $userId, $origin, $channel) {
            $businessId = (string) $business->getKey();
            $party = Party::withoutGlobalScope('business')->where('business_id', $businessId)->find($input['party_id'] ?? null);

            if (! $party) {
                throw new SalesException('party_required', [], 'party_id', 'collections');
            }

            $lines = SaleBuilder::moneyLines($business, (array) ($input['payments'] ?? []));
            $amount = array_sum(array_column($lines, 'amount_paisa'));

            if ($amount <= 0) {
                throw new SalesException('amount_required', [], 'payments', 'collections');
            }

            $typed = null;
            if (! empty($input['allocations']) && is_array($input['allocations'])) {
                $typed = [];
                foreach ($input['allocations'] as $saleId => $taka) {
                    if (filled($taka)) {
                        $typed[(string) $saleId] = Money::toPaisa(SaleBuilder::taka($taka));
                    }
                }
                if (array_sum($typed) > $amount) {
                    throw new SalesException('allocation_over', [], 'allocations', 'collections');
                }
            }

            $owed = SalesBook::receivable($businessId, (string) $party->id);

            $header = [
                'voucher_date' => (string) $input['voucher_date'],
                'party_id' => (string) $party->id,
                'notes' => filled($input['notes'] ?? null) ? (string) $input['notes'] : null,
                // Added by hand (batch 9, M12.07): a caller may add its own meta (an order advance
                // carries sales_order_id) and may keep the money unallocated ('allocate' => false),
                // so an advance on an order is not set against older sales; the order's invoice
                // takes it later (App\Modules\Quotations\Support\QuotationInvoicer).
                'meta' => [
                    ...array_diff_key((array) ($input['meta'] ?? []), ['allocations' => true, 'owed_before_paisa' => true]),
                    'allocations' => ($input['allocate'] ?? true) === false ? [] : SalesBook::allocate($businessId, (string) $party->id, $amount, $typed),
                    'owed_before_paisa' => $owed,
                ],
            ];
            // Batch 23 (M81.11): money of a service bill is written by the system once, whatever is tried again.
            if ($origin === 'system' && ! empty($input['client_uuid'])) {
                $header['client_uuid'] = (string) $input['client_uuid'];
            }

            $voucher = Vouchers::create($business, 'collection', $header, $lines, $userId, $origin, $channel);
            PartySms::afterPost($voucher, $userId); // M10.05 statement SMS (Parties module)

            return $voucher;
        }, BooksLock::ATTEMPTS);
    }

    /** Reverse a collection with a reason (FR-M12.02-06). */
    public static function reverseCollection(Voucher $collection, string $reason, ?string $userId = null): Voucher
    {
        if ($collection->status !== SalesBook::POSTED) {
            throw new SalesException('already_reversed', ['number' => $collection->number], 'reason', 'collections');
        }

        return Vouchers::reverse($collection, $reason, $userId);
    }

    /**
     * Record a return against a sale (M12.03).
     *
     * @param  array<string, mixed>  $input  voucher_date, return_reason, notes, lines (sale line id => [qty, stock_location_id]), refunds
     *
     * @throws SalesException
     */
    public static function createReturn(Business $business, Voucher $sale, array $input, ?string $userId = null, string $origin = 'web', ?string $channel = null): Voucher
    {
        return DB::transaction(function () use ($business, $sale, $input, $userId, $origin, $channel) {
            \App\Modules\HotelBills\Support\StayKeeper::asked($sale); // batch 41 (M69.04): a bill of a guest locks his stay first
            $sale = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())
                ->where('voucher_type', 'sale')->lockForUpdate()->findOrFail($sale->getKey());

            if ($sale->status !== SalesBook::POSTED) {
                throw new SalesException('sale_reversed', ['number' => $sale->number], 'lines', 'sale_returns');
            }

            $date = (string) $input['voucher_date'];
            if ($date < self::dateOf($sale)) {
                throw new SalesException('before_sale', ['date' => self::dateOf($sale)], 'voucher_date', 'sale_returns');
            }

            [$lines, $total] = self::returnLines($business, $sale, (array) ($input['lines'] ?? []));

            $refunds = SaleBuilder::moneyLines($business, (array) ($input['refunds'] ?? []), 'refunds');
            $refund = array_sum(array_column($refunds, 'amount_paisa'));

            if ($refund > $total) {
                throw new SalesException('refund_over_total', ['refund' => Money::show($refund), 'total' => Money::show($total)], 'refunds', 'sale_returns');
            }
            if (! $sale->party_id && $refund !== $total) {
                throw new SalesException('cash_sale_full_refund', [], 'refunds', 'sale_returns');
            }

            // Batch 27: a service out of a salon package goes back into the package, not out as money.
            $uses = PackageReturns::before($sale, $lines, $total, $refund);

            $header = [
                'voucher_date' => $date,
                'party_id' => $sale->party_id,
                'ref_voucher_id' => (string) $sale->id,
                'notes' => filled($input['notes'] ?? null) ? (string) $input['notes'] : null,
                'meta' => ['return_reason' => trim((string) $input['return_reason'])] + ($uses->isEmpty() ? [] : [PackageReturns::META => (int) $uses->sum('paisa')]),
            ];

            $voucher = Vouchers::create($business, 'sale_return', $header, [...$lines, ...$refunds], $userId, $origin, $channel);
            PackageReturns::after($sale, $voucher, $uses, $userId);
            \App\Modules\GarageMechanics\Support\Commission::returned($sale, $userId); // batch 51 (M84.04): the commission of work that was given back
            PartySms::afterPost($voucher, $userId); // M10.05 statement SMS (Parties module)

            return $voucher;
        }, BooksLock::ATTEMPTS);
    }

    /**
     * What a return of these lines is worth, VAT on top included: the most that can be given back. Added by hand
     * (batch 13) for a return whose whole value goes back at once (M17.04).
     *
     * @param  array<string, array{qty: string, stock_location_id?: ?string}>  $typed  as createReturn()'s lines
     */
    public static function returnTotal(Business $business, Voucher $sale, array $typed): int
    {
        return self::returnLines($business, $sale, $typed)[1];
    }

    /**
     * The voucher lines of a return and their total; taken out of createReturn() in batch 13, unchanged.
     *
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private static function returnLines(Business $business, Voucher $sale, array $typed): array
    {
        $saleLines = SalesBook::lines($sale, 'item');
        $before = SalesBook::returned($saleLines->pluck('id')->map(fn ($id) => (string) $id)->all());
        $lines = [];
        $total = 0;
        // M13.18 (batch 9, added by hand): VAT already taken back on each sale line.
        $vatBefore = \App\Modules\Vat\Support\VatLines::returnedVat($saleLines->pluck('id')->map(fn ($id) => (string) $id)->all(), 'sale_return');
        $vatBack = 0;

        foreach ($saleLines as $saleLine) {
            $row = $typed[(string) $saleLine->id] ?? null;
            $q = $row ? Num::parse((string) ($row['qty'] ?? '0'), Num::QTY) : 0;

            if ($q <= 0) {
                continue;
            }

            $done = $before[(string) $saleLine->id] ?? ['qty' => 0, 'amount' => 0, 'base' => 0];
            $left = Num::parse((string) $saleLine->qty, Num::QTY) - $done['qty'];

            if ($q > $left) {
                throw new SalesException('over_returnable', [
                    'item' => $saleLine->description,
                    'qty' => \App\Support\Display::quantity(Num::format(max(0, $left), 3)),
                    'sold' => \App\Support\Display::quantity((string) $saleLine->qty),
                    'returned' => \App\Support\Display::quantity(Num::format($done['qty'], 3)),
                ], 'lines.'.$saleLine->id.'.qty', 'sale_returns');
            }

            $store = null;
            if ($saleLine->stock_location_id) {
                $store = StockLocation::withoutGlobalScope('business')->where('business_id', $business->getKey())
                    ->where('status', StockLocation::ACTIVE)->find($row['stock_location_id'] ?? $saleLine->stock_location_id);
                if (! $store) {
                    throw new SalesException('store_required', [], 'lines.'.$saleLine->id.'.stock_location_id', 'sale_returns');
                }
            }

            $factor = Num::parse((string) $saleLine->factor, Num::FACTOR);
            $amount = SaleReturnType::amountFor($saleLine, $q, $done);
            $total += $amount;

            $lines[] = [
                'line_kind' => 'item',
                'ref_line_id' => (string) $saleLine->id,
                'item_id' => (string) $saleLine->item_id,
                'stock_location_id' => $store?->id,
                'description' => $saleLine->description,
                'qty' => Num::format($q, 3),
                'unit_id' => (string) $saleLine->unit_id,
                'factor' => Num::format($factor, 6),
                'qty_base' => Num::format(SaleReturnType::baseFor($saleLine, $q, $done), 3),
                'rate_paisa' => (int) $saleLine->rate_paisa,
                'amount_paisa' => $amount,
                'discount_paisa' => 0,
                'operation_id' => $saleLine->operation_id,
                'asset_id' => $saleLine->asset_id,
                // Batch 38 (M63.01): which pieces came back (ids of serial_units), as the return page says.
                'meta' => empty($row['serials']) || ! is_array($row['serials']) ? [] : ['serials' => array_values(array_filter($row['serials'], is_string(...)))],
            ];

            // M13.18 (batch 9, added by hand): the sale line's VAT comes back in proportion to the
            // value returned; the return that closes the line takes the rest.
            $vatShare = \App\Modules\Vat\Support\VatLines::returnShare($saleLine, $amount, $saleLine->netPaisa(),
                $done['qty'] + $q >= Num::parse((string) $saleLine->qty, Num::QTY), (int) ($vatBefore[(string) $saleLine->id] ?? 0));
            if ($vatShare !== null) {
                $lines[array_key_last($lines)]['meta']['vat'] = $vatShare;
                $vatBack += $vatShare['inclusive'] ? 0 : $vatShare['vat_paisa'];
            }
        }

        if ($lines === []) {
            throw new SalesException('nothing_entered', [], 'lines', 'sale_returns');
        }

        // M13.18 (batch 9, added by hand): VAT-exclusive VAT goes back with the goods (one line on 2050).
        if ($vatBack > 0) {
            $lines[] = \App\Modules\Vat\Support\VatLines::carrier($business, 'output', $vatBack, 'debit');
            $total += $vatBack;
        }

        return [$lines, $total];
    }

    /** Reverse a return (FR-M12.03-09); the goods leave stock again. */
    public static function reverseReturn(Voucher $return, string $reason, ?string $userId = null): Voucher
    {
        if ($return->status !== SalesBook::POSTED) {
            throw new SalesException('already_reversed', ['number' => $return->number], 'reason', 'sale_returns');
        }

        return Vouchers::reverse($return, $reason, $userId);
    }

    /** The voucher's date as Y-m-d, whatever the model casts it to. */
    public static function dateOf(Voucher $voucher): string
    {
        $d = $voucher->voucher_date;

        return $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10);
    }

    /**
     * The buyer of a sale: a party picked (given the customer role if it
     * lacks it, FR-M12.01-04), a new one typed on the form (quick add, role
     * customer), or none (cash buyer).
     *
     * @return array{0: ?string, 1: bool} party id and whether the customer role was added now
     */
    private static function buyer(Business $business, array $input): array
    {
        $businessId = (string) $business->getKey();

        if (filled($input['new_party_name'] ?? null)) {
            $party = new Party([
                'name' => trim((string) $input['new_party_name']),
                'mobile' => filled($input['new_party_mobile'] ?? null) ? (string) $input['new_party_mobile'] : null,
                'village' => filled($input['new_party_village'] ?? null) ? (string) $input['new_party_village'] : null,
            ]);
            $party->business_id = $businessId;
            $party->save();
            $party->roles()->create(['role_key' => 'customer']);
            Audit::record('core.party.party.created', $party, summary: __('sales.audit.party_added', ['name' => $party->name]), business: $business);

            return [(string) $party->id, false];
        }

        if (blank($input['party_id'] ?? null)) {
            return [null, false];
        }

        $party = Party::withoutGlobalScope('business')->where('business_id', $businessId)->with('roles')->find($input['party_id']);

        if (! $party) {
            throw new SalesException('party_missing', [], 'party_id');
        }

        if (! in_array('customer', $party->roleKeys(), true)) {
            $party->roles()->create(['role_key' => 'customer']);

            return [(string) $party->id, true];
        }

        return [(string) $party->id, false];
    }
}
