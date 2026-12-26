<?php

namespace App\Modules\Pos\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * M14.01 Save a POS bill (batch 9 contract 4). Written by hand.
 *
 * A POS bill is an ordinary sale: SalesService::createSale with origin
 * "pos", so the voucher engine posts it, moves the stock out of the
 * outlet's store, checks the role's discount limit (M12.05) and the
 * buyer's credit limit (M10.06), and package D's VAT is added by the sale
 * builder. This class only:
 *
 *  - checks the person may sell at the outlet (M14.04);
 *  - dates the bill today (Asia/Dhaka) and sends every line from the
 *    outlet's store;
 *  - takes the bill total for a money line the page filled by itself
 *    (auto_pay), so a VAT the page could not see is still paid in full;
 *  - works out the change: when the money typed is more than the bill
 *    total, the extra is the change given back; it comes off the outlet's
 *    own money account first (cash in the drawer), then the other lines;
 *  - stores outlet_id (and the outlet name, price kind, money handed over
 *    and change) in the voucher's meta.
 *
 * The total is read from SaleBuilder::build (the same figures the engine
 * posts); a walk-in buyer's preview uses a stand-in party id only so a
 * due does not stop the preview — the real save has no party, so a
 * walk-in bill must be paid in full (MSG-M12.01-02).
 *
 * Added by hand (batch 10): a bill made while a shift is open is marked
 * with it (meta pos.shift_id, M14.05), and refused with none open when the
 * owner asks for a shift; the page gives every bill its own id
 * (client_uuid), so a bill sent again after a lost answer is not saved
 * twice (M14.06). Bills made without internet go through PosOfflineBill.
 */
final class PosSale
{
    /** Stand-in party id for the preview of a walk-in bill (never saved). */
    private const PREVIEW_PARTY = '00000000-0000-4000-8000-000000000000';

    /**
     * @param  array<string, mixed>  $data  PosSaleRequest::serviceData()
     * @return array{voucher: Voucher, tendered_paisa: int, change_paisa: int, repeat: bool}
     *
     * @throws PosException|\App\Modules\Sales\Support\SalesException|\Throwable
     */
    public static function create(Business $business, Outlet $outlet, array $data, ?string $userId): array
    {
        if (! PosOutlets::maySell($business, $outlet, $userId)) {
            throw new PosException($outlet->isActive() ? 'not_your_outlet' : 'outlet_closed', ['name' => $outlet->name], 'items');
        }

        // Added by hand (batch 10, M14.06): the same bill sent again (its answer was lost on the way).
        $clientId = filled($data['client_uuid'] ?? null) ? strtolower((string) $data['client_uuid']) : null;
        if (($saved = self::saved($business, $clientId)) !== null) {
            return self::again($saved);
        }

        // Added by hand (batch 10, M14.05): the open shift of the outlet.
        $shift = PosShifts::openAt($outlet);
        if ($shift === null && PosShifts::required($business)) {
            throw new PosException('shift_needed', ['name' => $outlet->name], 'items');
        }

        $kind = self::kind($outlet, $data);
        $data['items'] = \App\Modules\Serials\Support\PageSale::ready($business, array_values((array) ($data['items'] ?? []))); // batch 38 (M63.01): IMEI and serial numbers
        $input = self::input($outlet, $data);
        $total = self::total($business, $input);

        $rows = (array) ($data['payments'] ?? []);
        // The first money line was filled by the page itself ("pay all"), not typed: it is the bill total.
        if (! empty($data['auto_pay']) && count($rows) === 1) {
            $rows[0]['amount'] = Money::toTaka($total);
        }

        [$payments, $tendered, $change] = self::payments($rows, $total, (string) $outlet->payment_account_id);

        $input['payments'] = $payments;
        // Read by SalesService::createSale (hand edit, batch 9): merged into the sale voucher's meta.
        $input['extra_meta'] = [
            'outlet_id' => (string) $outlet->getKey(),
            'pos' => [
                'outlet_name' => (string) $outlet->name,
                'kind' => $kind,
                'tendered_paisa' => $tendered,
                'change_paisa' => $change,
                ...($shift ? ['shift_id' => (string) $shift->getKey()] : []),
            ],
        ];
        $input['client_uuid'] = $clientId;

        try {
            [$voucher] = SalesService::createSale($business, $input, $userId, 'pos');
        } catch (UniqueConstraintViolationException $e) {
            // Two copies of one bill arrived at the same moment: the first one is the bill.
            if (($saved = self::saved($business, $clientId)) !== null) {
                return self::again($saved);
            }

            throw $e;
        }

        PosOutlets::remember($business, $userId, $outlet, $kind);

        return ['voucher' => $voucher, 'tendered_paisa' => $tendered, 'change_paisa' => $change, 'repeat' => false];
    }

    /** The voucher already saved for this client id, or null (Added by hand, batch 10). */
    public static function saved(Business $business, ?string $clientId): ?Voucher
    {
        return $clientId === null ? null : Voucher::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('client_uuid', $clientId)->first();
    }

    /** @return array{voucher: Voucher, tendered_paisa: int, change_paisa: int, repeat: bool} */
    private static function again(Voucher $voucher): array
    {
        return [
            'voucher' => $voucher,
            'tendered_paisa' => (int) data_get($voucher->meta, 'pos.tendered_paisa', 0),
            'change_paisa' => (int) data_get($voucher->meta, 'pos.change_paisa', 0),
            'repeat' => true,
        ];
    }

    /**
     * The bill's figures before saving, for the counter screen: the same
     * SaleBuilder figures the save posts (with VAT when it is on).
     *
     * @return array{subtotal: int, discount: int, vat: int, total: int}
     *
     * @throws \App\Modules\Sales\Support\SalesException
     */
    public static function quote(Business $business, Outlet $outlet, array $data): array
    {
        $built = SaleBuilder::build($business, [...self::input($outlet, $data), 'party_id' => filled($data['party_id'] ?? null) ? (string) $data['party_id'] : self::PREVIEW_PARTY]);
        $t = $built['totals'];

        return ['subtotal' => (int) $t['subtotal'], 'discount' => (int) $t['discount'], 'vat' => (int) ($t['vat'] ?? 0), 'total' => (int) $t['total']];
    }

    /** The price kind of the bill: the one sent, else the outlet's. */
    public static function kind(Outlet $outlet, array $data): string
    {
        return in_array($data['kind'] ?? null, PosSettings::kinds(), true) ? (string) $data['kind'] : (string) $outlet->price_kind;
    }

    /** The sale input (SalesService::createSale) of a POS bill, without money lines; dated today unless a day is given (M14.06). */
    public static function input(Outlet $outlet, array $data, ?string $date = null): array
    {
        return [
            'voucher_date' => $date ?? PosSettings::today(),
            'party_id' => filled($data['party_id'] ?? null) ? (string) $data['party_id'] : null,
            'items' => array_map(fn (array $row) => [
                'item_id' => (string) $row['item_id'],
                'stock_location_id' => (string) $outlet->stock_location_id,
                'qty' => (string) $row['qty'],
                'unit_id' => (string) $row['unit_id'],
                'rate' => (string) $row['rate'],
                'discount_type' => $row['discount_type'] ?? 'amount',
                'discount_value' => $row['discount_value'] ?? null,
                // Batch 38 (M63.01): the pieces by IMEI or serial, as PageSale::ready found them.
                ...(empty($row['serials']) ? [] : ['serials' => $row['serials']]),
                // Batch 26 (M42.03): only a calling service sets these (a use of a package); no request passes them on.
                ...(empty($row['vat_inside']) ? [] : ['vat_inside' => true]),
                // Batch 27 (M43.05): what a line of a laundry's bill is called; a calling service only, as above.
                ...(filled($row['line_name'] ?? null) ? ['line_name' => (string) $row['line_name']] : []),
            ], array_values((array) ($data['items'] ?? []))),
            'bill_discount_type' => $data['bill_discount_type'] ?? 'amount',
            'bill_discount_value' => $data['bill_discount_value'] ?? null,
            'payments' => [],
            'charges' => [],
            'notes' => $data['notes'] ?? null,
            'override_reason' => $data['override_reason'] ?? null,
            'season_prices' => true, // batch 38 (M62.05): the discount of an Eid season
            // Batch 27 (M43.05): who agreed to the discount when the order was taken; a calling service only.
            ...(filled($data['discount_by'] ?? null) ? ['discount_by' => (string) $data['discount_by']] : []),
        ];
    }

    /** The bill total in paisa (SaleBuilder; a walk-in previews with a stand-in party id). */
    public static function total(Business $business, array $input): int
    {
        $preview = SaleBuilder::build($business, [...$input, 'party_id' => $input['party_id'] ?? self::PREVIEW_PARTY]);

        return (int) $preview['totals']['total'];
    }

    /**
     * The money lines after the change is taken off, the money handed over
     * and the change, all in paisa.
     *
     * @param  list<array{account_id: string, amount: string}>  $rows  amounts in taka, English digits
     * @return array{0: list<array{account_id: string, amount: string}>, 1: int, 2: int}
     */
    public static function payments(array $rows, int $total, string $drawerAccountId): array
    {
        $lines = [];
        foreach (array_values($rows) as $row) {
            if (blank($row['amount'] ?? null)) {
                continue;
            }
            $lines[] = ['account_id' => (string) ($row['account_id'] ?? ''), 'paisa' => Money::toPaisa(SaleBuilder::taka($row['amount']))];
        }

        $tendered = array_sum(array_column($lines, 'paisa'));
        $change = max(0, $tendered - $total);
        $left = $change;

        // The drawer's own account gives the change first, then the other lines from the last.
        $order = array_keys($lines);
        usort($order, fn ($a, $b) => [($lines[$a]['account_id'] === $drawerAccountId) ? 0 : 1, -$a] <=> [($lines[$b]['account_id'] === $drawerAccountId) ? 0 : 1, -$b]);

        foreach ($order as $i) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, $lines[$i]['paisa']);
            $lines[$i]['paisa'] -= $take;
            $left -= $take;
        }

        $out = [];
        foreach ($lines as $line) {
            if ($line['paisa'] > 0) {
                $out[] = ['account_id' => $line['account_id'], 'amount' => Money::toTaka($line['paisa'])];
            }
        }

        return [$out, $tendered, $change];
    }
}
