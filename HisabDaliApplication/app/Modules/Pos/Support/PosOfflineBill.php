<?php

namespace App\Modules\Pos\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesService;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * M14.06 Save a bill that was made while the internet was down. Written by
 * hand (batch 10). The browser's queue and the phone app both come here,
 * through the sync push (entity pos_bill, PosBillWriter).
 *
 * The bill already happened, so what the counter would refuse is marked on
 * it instead (vouchers.flags, reasons in meta pos):
 *
 *  - stock: posted with Posting::SYNC, which lets the balance go below
 *    zero; what was short becomes rows of StockConflicts (pos_stock_short);
 *  - credit limit: only flagged (over_credit_limit, CreditLimit);
 *  - price: the rate on the bill stays; when the price list says something
 *    else for that day now, the line is listed (pos_price_differs);
 *  - total: when the server's total is not the one the device showed (VAT
 *    or a rounding changed), pos_total_differs;
 *  - shift: the one open at the device's time; closed since → pos_shift_closed;
 *    none though the owner asks for one → pos_no_shift;
 *  - an outlet closed meanwhile (pos_outlet_closed), a device clock that
 *    cannot be right (pos_clock_wrong: dated today);
 *  - a closed month: posted late by the ledger (posted_late).
 *
 * Still refused, and listed on the device to be put right: a person who may
 * not sell at the outlet, a discount above the role's limit, an item, unit,
 * customer or money account that is not there any more, a walk-in bill
 * that was not paid in full. The same client id is never saved twice.
 */
final class PosOfflineBill
{
    public const STOCK_SHORT = 'pos_stock_short';

    public const PRICE = 'pos_price_differs';

    public const TOTAL = 'pos_total_differs';

    public const SHIFT_CLOSED = 'pos_shift_closed';

    public const NO_SHIFT = 'pos_no_shift';

    public const OUTLET_CLOSED = 'pos_outlet_closed';

    public const CLOCK = 'pos_clock_wrong';

    /** Every mark an offline bill can get, with the sales and ledger ones, in the order the pages show them. */
    public const FLAGS = [
        self::STOCK_SHORT, self::PRICE, self::TOTAL, 'over_credit_limit', self::SHIFT_CLOSED, self::NO_SHIFT,
        self::OUTLET_CLOSED, self::CLOCK, 'posted_late', 'possible_duplicate',
    ];

    /**
     * @param  array<string, mixed>  $data  PosSaleRequest::serviceData()
     * @param  array{device_time: string, device_total?: ?string, slip_no?: ?string}  $device
     *
     * @throws PosException|\App\Modules\Sales\Support\SalesException|\Throwable
     */
    public static function create(Business $business, Outlet $outlet, array $data, array $device, string $clientId, ?string $userId): Voucher
    {
        $clientId = strtolower($clientId);

        if (($saved = PosSale::saved($business, $clientId)) !== null) {
            return $saved;
        }

        if (! PosOutlets::mayWorkAt($business, $outlet, $userId)) {
            throw new PosException('not_your_outlet', ['name' => $outlet->name], 'outlet_id');
        }

        [$when, $date, $clockWrong] = self::when((string) $device['device_time']);

        try {
            [$voucher, $short] = DB::transaction(function () use ($business, $outlet, $data, $device, $clientId, $userId, $when, $date, $clockWrong) {
                $flags = $clockWrong ? [self::CLOCK] : [];
                if (! $outlet->isActive()) {
                    $flags[] = self::OUTLET_CLOSED;
                }

                $shift = $clockWrong ? PosShifts::openAt($outlet) : PosShifts::at($outlet, $when);
                if ($shift?->isClosed()) {
                    $flags[] = self::SHIFT_CLOSED;
                } elseif ($shift === null && PosShifts::required($business)) {
                    $flags[] = self::NO_SHIFT;
                }

                $kind = PosSale::kind($outlet, $data);
                $data['items'] = \App\Modules\Serials\Support\PageSale::loose($business, array_values((array) ($data['items'] ?? []))); // batch 38 (M63.01): IMEI and serial numbers
                $input = PosSale::input($outlet, $data, $date);
                $total = PosSale::total($business, $input);
                $shown = filled($device['device_total'] ?? null) ? Money::toPaisa(SaleBuilder::taka($device['device_total'])) : null;
                if ($shown !== null && $shown !== $total) {
                    $flags[] = self::TOTAL;
                }

                $rows = self::money((array) ($data['payments'] ?? []), (bool) ($data['auto_pay'] ?? false), $input['party_id'] === null, $total, $shown);
                [$payments, $tendered, $change] = PosSale::payments($rows, $total, (string) $outlet->payment_account_id);

                $prices = self::priceDifferences($business, $outlet, $data, $kind, $date);
                if ($prices !== []) {
                    $flags[] = self::PRICE;
                }

                $input['payments'] = $payments;
                $input['client_uuid'] = $clientId;
                $input['extra_flags'] = $flags;
                $input['extra_meta'] = [
                    'outlet_id' => (string) $outlet->getKey(),
                    'pos' => array_filter([
                        'outlet_name' => (string) $outlet->name,
                        'kind' => $kind,
                        'tendered_paisa' => $tendered,
                        'change_paisa' => $change,
                        'shift_id' => $shift ? (string) $shift->getKey() : null,
                        'offline' => true,
                        'device_time' => $when->toIso8601String(),
                        'device_total_paisa' => $shown,
                        'slip_no' => filled($device['slip_no'] ?? null) ? (string) $device['slip_no'] : null,
                        'price_differs' => $prices ?: null,
                    ], fn ($v) => $v !== null),
                ];

                // Posting::SYNC: stock may go below zero, a closed month is posted late, credit is flagged.
                [$voucher] = SalesService::createSale($business, $input, $userId, 'pos', Posting::SYNC);

                $short = StockConflicts::fromBill($business, $voucher, $outlet, $when, $userId);
                if ($short->isNotEmpty()) {
                    $voucher->forceFill(['flags' => array_values(array_unique([...(array) $voucher->flags, self::STOCK_SHORT]))])->save();
                }

                return [$voucher, $short];
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two copies of one bill arrived at the same moment (two open tabs): the first one is the bill.
            if (($saved = PosSale::saved($business, $clientId)) !== null) {
                return $saved;
            }

            throw $e;
        }

        // The sync push wraps a change in its own transaction: tell only once it is really saved.
        DB::afterCommit(fn () => StockConflicts::tell($business, $voucher, $outlet, $short));

        return $voucher;
    }

    /**
     * The moment the bill was made, its day (Asia/Dhaka) and whether the
     * device's clock is out of range. A clock a few minutes ahead counts as
     * now; one that is far ahead or older than max_age_days gets today.
     *
     * @return array{0: Carbon, 1: string, 2: bool}
     */
    public static function when(string $deviceTime, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        // In the application's time zone, the way dates are kept in the database.
        $when = Carbon::parse($deviceTime)->setTimezone(date_default_timezone_get());

        $tooNew = $when->greaterThan($now->copy()->addMinutes((int) PosSettings::get('offline.clock_ahead_minutes')));
        $tooOld = $when->lessThan($now->copy()->subDays((int) PosSettings::get('offline.max_age_days')));

        if ($tooNew || $tooOld) {
            return [$now, $now->copy()->timezone('Asia/Dhaka')->toDateString(), true];
        }

        if ($when->greaterThan($now)) {
            $when = $now->copy();
        }

        return [$when, $when->copy()->timezone('Asia/Dhaka')->toDateString(), false];
    }

    /**
     * The money lines to post. "Pay all" follows the server's total, as at
     * the counter. A walk-in bill that was paid in full by the device's
     * total stays paid in full when the server's total is higher: the
     * missing part goes on the first line, and the closing of the drawer
     * shows it.
     *
     * @param  list<array{account_id: string, amount: string}>  $rows
     * @return list<array{account_id: string, amount: string}>
     */
    public static function money(array $rows, bool $autoPay, bool $walkIn, int $total, ?int $shown): array
    {
        $rows = array_values(array_filter($rows, fn ($r) => is_array($r) && filled($r['amount'] ?? null)));

        if ($autoPay && count($rows) === 1) {
            $rows[0]['amount'] = Money::toTaka($total);

            return $rows;
        }

        if ($walkIn && $rows !== [] && $shown !== null && $shown < $total) {
            $paid = array_sum(array_map(fn (array $r) => Money::toPaisa(SaleBuilder::taka($r['amount'])), $rows));

            if ($paid >= $shown && $paid < $total) {
                $rows[0]['amount'] = Money::toTaka(Money::toPaisa(SaleBuilder::taka($rows[0]['amount'])) + $total - $paid);
            }
        }

        return $rows;
    }

    /**
     * Lines whose price list rate is not the one the device had (list_rate),
     * or not the rate on the bill when the device sent none. A rate the
     * person typed on purpose is not a difference as long as the list still
     * says what the device had.
     *
     * @return list<array{item_id: string, name: string, sold: string, had: string, now: string}>
     */
    private static function priceDifferences(Business $business, Outlet $outlet, array $data, string $kind, string $date): array
    {
        $names = \App\Modules\Items\Models\Item::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('id', array_column((array) $data['items'], 'item_id'))->pluck('name', 'id');
        $out = [];

        foreach ((array) $data['items'] as $row) {
            $now = PosPrices::rate($business, $outlet, (string) $row['item_id'], (string) $row['unit_id'], filled($data['party_id'] ?? null) ? (string) $data['party_id'] : null, $kind, $date);

            if ($now === null) {
                continue;
            }

            $sold = Money::toPaisa(SaleBuilder::taka($row['rate']));
            $had = filled($row['list_rate'] ?? null) ? Money::toPaisa(SaleBuilder::taka($row['list_rate'])) : $sold;

            if ($had !== $now['rate_paisa']) {
                $out[] = [
                    'item_id' => (string) $row['item_id'],
                    'name' => (string) ($names[(string) $row['item_id']] ?? ''),
                    'sold' => Money::toTaka($sold),
                    'had' => Money::toTaka($had),
                    'now' => $now['rate'],
                ];
            }
        }

        return $out;
    }

    /** The marks of a bill the pages have words for, in their order. @return list<string> */
    public static function flagsOf(Voucher $voucher): array
    {
        return array_values(array_intersect(self::FLAGS, (array) $voucher->flags));
    }
}
