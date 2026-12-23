<?php

namespace App\Modules\Rentals\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Models\RentalCharge;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M39.03 The money of a rental, each step one voucher with the rental as its
 * operation and the customer as its party:
 *
 *   receive      rental_receipt       Dr money / Cr 1100: advance or rent
 *   takeDeposit  rental_deposit       Dr money / Cr 2140: owed back, never income
 *   bill         rental_invoice       Dr 1100, Dr 4960 discount / Cr 4951 a line for the rent and each charge
 *   depositBack  rental_deposit_back  Dr 2140 / Cr 1100 what is taken for the rent, Cr money the rest
 *   refund       rental_refund        Dr 1100 / Cr money: too much was paid, or an advance after calling off
 *   keep         rental_invoice       the part of an advance kept after calling off
 *
 * Nothing is counted here: what is open is asked of the ledger under the
 * lock of the rental before each step (RentalMoney). A form sent twice gives
 * its first voucher back. Reversals go through Vouchers::reverse, watched by
 * RentalKeeper. Added by hand (batch 24).
 */
final class RentalBooks
{
    public const TYPES = ['rental_receipt', 'rental_deposit', 'rental_invoice', 'rental_deposit_back', 'rental_refund'];

    /** Advance or rent comes in, never more than is still to come. */
    public static function receive(Rental $rental, int $amount, string $accountId, string $day, string $key, ?string $userId, ?string $note = null): Voucher
    {
        return self::once($rental, 'rental_receipt', $key, function (Rental $row, Business $business) use ($amount, $accountId, $day, $key, $userId, $note) {
            self::state($row, Rental::PLANNED, Rental::ACTIVE, Rental::RETURNED);
            $due = RentalMoney::of($row)['due'];

            if ($amount <= 0 || $amount > $due) {
                throw new RentalException($due <= 0 ? 'nothing_due' : 'receive_more', ['amount' => Money::show(max(0, $due))], 'amount');
            }

            return self::write($business, $row, 'rental_receipt', $day, [self::payment($accountId, $amount)], $key, $userId, $note);
        });
    }

    /** The security deposit comes in, before or while the vehicle is out. */
    public static function takeDeposit(Rental $rental, int $amount, string $accountId, string $day, string $key, ?string $userId, ?string $note = null): Voucher
    {
        return self::once($rental, 'rental_deposit', $key, function (Rental $row, Business $business) use ($amount, $accountId, $day, $key, $userId, $note) {
            self::state($row, Rental::PLANNED, Rental::ACTIVE);
            self::above($amount, 'amount');
            SystemAccounts::ensure($business, RentalMoney::DEPOSIT);

            return self::write($business, $row, 'rental_deposit', $day, [self::payment($accountId, $amount)], $key, $userId, $note);
        });
    }

    /** The bill, once, when the vehicle is back: the rent and each charge a line, what is let off on its own. */
    public static function bill(Rental $rental, string $day, string $key, ?string $userId): Voucher
    {
        return self::once($rental, 'rental_invoice', $key, function (Rental $row, Business $business) use ($day, $key, $userId) {
            if ($row->isBilled()) {
                throw new RentalException('billed');
            }

            self::state($row, Rental::RETURNED);

            if ($day < Rentals::day($row->back_at)) {
                throw new RentalException('bill_before', ['day' => Display::date($row->back_at->setTimezone('Asia/Dhaka'))], 'day');
            }

            $charges = $row->charges()->get();
            $discount = (int) $charges->where('kind', RentalCharge::DISCOUNT)->sum('amount_paisa');
            $income = SystemAccounts::ensure($business, RentalMoney::INCOME)->getKey();
            $lines = [self::line($income, (int) $row->rent_paisa, __('rentals.bill.rent', [], 'bn').' ('.self::inBangla(fn () => RentalWords::units($row->unit, $row->units)).')')];

            foreach ($charges->where('kind', '!=', RentalCharge::DISCOUNT) as $charge) {
                $lines[] = self::line($income, $charge->amount_paisa, trim(__('rentals.kinds.'.$charge->kind, [], 'bn').($charge->label === null ? '' : ': '.$charge->label)));
            }

            if ($discount > collect($lines)->sum('amount_paisa')) {
                throw new RentalException('discount_whole', ['amount' => Money::show((int) collect($lines)->sum('amount_paisa'))], 'discount');
            }

            $discount > 0 && SystemAccounts::ensure($business, RentalMoney::DISCOUNT);
            $voucher = self::write($business, $row, 'rental_invoice', $day, $lines, $key, $userId, null, ['asset_id' => (string) $row->asset_id, 'discount_paisa' => $discount]);
            Rentals::write($row, ['invoice_voucher_id' => $voucher->getKey()]);

            return $voucher;
        });
    }

    /** What was kept of an advance after calling off (Bookings::cancel, which holds the lock). */
    public static function keep(Rental $row, int $amount, string $day, string $key, ?string $userId): Voucher
    {
        $business = Business::query()->findOrFail($row->business_id);
        $voucher = self::write($business, $row, 'rental_invoice', $day, [self::line(SystemAccounts::ensure($business, RentalMoney::INCOME)->getKey(), $amount, __('rentals.bill.kept', [], 'bn'))], $key, $userId, null, ['asset_id' => (string) $row->asset_id, 'meta' => ['kept' => true]]);
        Rentals::write($row, ['invoice_voucher_id' => $voucher->getKey()]);

        return $voucher;
    }

    /**
     * The deposit goes back once the bill is made, or after calling off.
     *
     * @param  int  $taken  of it, for what the customer still owes
     * @param  int  $cash  given back now
     */
    public static function depositBack(Rental $rental, int $taken, int $cash, string $accountId, string $day, string $key, ?string $userId, ?string $note = null): Voucher
    {
        return self::once($rental, 'rental_deposit_back', $key, function (Rental $row, Business $business) use ($taken, $cash, $accountId, $day, $key, $userId, $note) {
            self::state($row, Rental::RETURNED, Rental::CANCELLED);

            if ($row->state === Rental::RETURNED && ! $row->isBilled()) {
                throw new RentalException('bill_first', [], 'cash');
            }

            $money = RentalMoney::of($row);

            if ($money['deposit'] <= 0) {
                throw new RentalException('no_deposit', [], 'cash');
            }

            if ($taken < 0 || $taken > max(0, $money['owed'])) {
                throw new RentalException('take_more', ['amount' => Money::show(max(0, $money['owed']))], 'taken');
            }

            if ($cash < 0 || $taken + $cash > $money['deposit']) {
                throw new RentalException('back_more', ['amount' => Money::show($money['deposit'])], 'cash');
            }

            self::above($taken + $cash, 'cash');
            $lines = [self::line(SystemAccounts::ensure($business, RentalMoney::DEPOSIT)->getKey(), $taken + $cash, null)];
            $cash > 0 && $lines[] = self::payment($accountId, $cash);

            return self::write($business, $row, 'rental_deposit_back', $day, $lines, $key, $userId, $note);
        });
    }

    /** Money of the rent goes back: more than the bill came in, or the booking was called off. */
    public static function refund(Rental $rental, int $amount, string $accountId, string $day, string $key, ?string $userId, ?string $note = null): Voucher
    {
        return self::once($rental, 'rental_refund', $key, function (Rental $row, Business $business) use ($amount, $accountId, $day, $key, $userId, $note) {
            self::state($row, Rental::RETURNED, Rental::CANCELLED);

            if ($row->state === Rental::RETURNED && ! $row->isBilled()) {
                throw new RentalException('bill_first', [], 'amount');
            }

            $ahead = -RentalMoney::of($row)['owed'];

            if ($amount <= 0 || $amount > $ahead) {
                throw new RentalException('refund_more', ['amount' => Money::show(max(0, $ahead))], 'amount');
            }

            return self::write($business, $row, 'rental_refund', $day, [self::payment($accountId, $amount)], $key, $userId, $note);
        });
    }

    /** Vouchers of this rental that stand. @return Builder<Voucher> */
    public static function live(Rental $rental): Builder
    {
        return self::all($rental)->where('status', Voucher::POSTED);
    }

    /** Every voucher of this rental, reversed ones too. @return Builder<Voucher> */
    public static function all(Rental $rental): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $rental->business_id)->where('operation_id', $rental->getKey())->whereIn('voucher_type', self::TYPES);
    }

    /** A second key out of the one of the form, for a step that writes more than one voucher. */
    public static function keyFrom(string $key, string $part): string
    {
        return Uuid::uuid5($key, $part)->toString();
    }

    // ------------------------------------------------------------------ steps

    /** Under the lock of the rental: the voucher of this form when it is there, or a new one. @param \Closure(Rental, Business): Voucher $do */
    private static function once(Rental $rental, string $type, string $key, \Closure $do): Voucher
    {
        $key = Bookings::key($key);

        return DB::transaction(function () use ($rental, $type, $key, $do) {
            $row = Rentals::lock($rental);
            $before = self::all($row)->where('client_uuid', $key)->first();

            if ($before !== null) {
                return $before->voucher_type === $type ? $before : throw new RentalException('form');
            }

            $voucher = $do($row, Business::query()->findOrFail($row->business_id));
            Rentals::settle($row);

            return $voucher;
        });
    }

    /** @param list<array<string, mixed>> $lines @param array<string, mixed> $more */
    private static function write(Business $business, Rental $row, string $type, string $day, array $lines, string $key, ?string $userId, ?string $note, array $more = []): Voucher
    {
        return Vouchers::create($business, $type, $more + [
            'voucher_date' => $day, 'party_id' => (string) $row->party_id, 'operation_id' => (string) $row->getKey(), 'client_uuid' => $key,
            'notes' => mb_substr(implode(', ', array_filter([$row->code(), $row->party->name, trim((string) $note)])), 0, 200),
        ], $lines, $userId);
    }

    /** @return array<string, mixed> */
    private static function payment(string $accountId, int $amount): array
    {
        if ($accountId === '') {
            throw new RentalException('account', [], 'account_id');
        }

        return ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $amount];
    }

    /** @return array<string, mixed> */
    private static function line(string $accountId, int $amount, ?string $words): array
    {
        return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $accountId, 'amount_paisa' => $amount, 'description' => $words === null ? null : mb_substr($words, 0, 190)];
    }

    /** The words of the books are Bangla, whoever writes. */
    private static function inBangla(\Closure $words): string
    {
        $now = app()->getLocale();

        try {
            app()->setLocale('bn');

            return $words();
        } finally {
            app()->setLocale($now);
        }
    }

    private static function state(Rental $row, string ...$states): void
    {
        if (! in_array($row->state, $states, true)) {
            throw new RentalException('state', ['state' => RentalWords::state($row->state)]);
        }
    }

    private static function above(int $amount, string $field): void
    {
        if ($amount <= 0) {
            throw new RentalException('amount', [], $field);
        }
    }
}
