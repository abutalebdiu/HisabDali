<?php

namespace App\Modules\ServiceBills\Support;

use App\Modules\Commission\Support\SellerLedger;
use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Models\OnlinePayment;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillLine;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\ServiceOffices\Support\OfficeBooks;
use App\Modules\ServiceOffices\Support\OfficeMonthly;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.09 The bill of a job, and of a cancel that came too late (M81.08): the
 * only place that writes service_bills, their lines and their payments.
 *
 *  - make() and cancelled() run inside the step that ends the booking; the
 *    same booking never gets a second bill of the same kind;
 *  - the money goes into the provider's hand, HisabDali holds none of it, so
 *    what HisabDali gets grows as a due in the seller's ledger the moment
 *    the bill is made (SellerLedger::service), paid or not;
 *  - take() is what the provider's people write down as taken, never more than
 *    is left; undo() takes one back that was written by mistake; paidOnline()
 *    is money through HisabDali's gateway (V: OnlinePayments);
 *  - letOff() is the provider's gift to the buyer: what HisabDali gets stays.
 *
 * Locks, in this order: the booking, the bill, the seller's account, the
 * number. Notices, SMS and the provider's own books come after the
 * transaction and undo nothing. Refusals are BillException with words for
 * the page. Added by hand (batch 23).
 */
final class Bills
{
    /** What the provider's people can write down. */
    public const METHODS = ['cash', 'bkash', 'nagad'];

    /** The work is done: its bill, once. The booking's row is locked by the caller. */
    public static function make(ServiceBooking $done): ServiceBill
    {
        return self::write($done, ServiceBill::WORK, fn () => BillFigures::work($done));
    }

    /** The buyer cancelled too late: so much for the provider, once. The booking's row is locked by the caller. */
    public static function cancelled(ServiceBooking $booking, int $paisa): ServiceBill
    {
        if ($paisa < 1) {
            throw new BillException('amount');
        }

        return self::write($booking, ServiceBill::CANCEL, fn () => BillFigures::cancel($paisa));
    }

    /** What the bill would be if the work ended now. @return array<string, mixed> see BillFigures::work() */
    public static function preview(ServiceBooking $booking): array
    {
        return BillFigures::work($booking);
    }

    /** Money the provider's people took from the buyer. The same form_key again gives the first one back. @param string|null $officePayment its share of money for several bills of an office (M81.16, batch 48): that one tells the office @throws BillException */
    public static function take(ServiceBill $bill, string $method, int $paisa, ?string $reference, string $formKey, ?string $userId, ?string $officePayment = null): ServiceBillPayment
    {
        if (! in_array($method, self::METHODS, true)) {
            throw new BillException('method', field: 'method');
        }

        return self::money($bill, ['method' => $method, 'reference' => blank($reference) ? null : mb_substr(trim((string) $reference), 0, 60), 'form_key' => $formKey, 'taken_by' => $userId] + ($officePayment === null ? [] : ['service_office_payment_id' => $officePayment]), $paisa);
    }

    /** Money that came through HisabDali's gateway, checked there. @throws BillException when it was paid another way meanwhile: more, settled */
    public static function paidOnline(ServiceBill $bill, OnlinePayment $payment, int $paisa): ServiceBillPayment
    {
        return self::money($bill, ['method' => 'online', 'reference' => null, 'form_key' => (string) $payment->getKey(), 'online_payment_id' => $payment->getKey()], $paisa);
    }

    /** Written down by mistake: it stays, struck out, and the bill is open again. Money paid online never. @throws BillException */
    public static function undo(ServiceBillPayment $payment, string $why, ?string $userId, ?string $officePayment = null): ServiceBillPayment
    {
        return self::under((string) $payment->service_bill_id, function (ServiceBill $bill) use ($payment, $why, $userId, $officePayment) {
            $row = ServiceBillPayment::query()->where('service_bill_id', $bill->getKey())->whereKey($payment->getKey())->firstOrFail();

            if ($row->undone_at !== null) {
                return $row;
            }
            if ($row->method === 'online') {
                throw new BillException('online', field: 'undo');
            }
            if ($row->service_office_payment_id !== null && (string) $row->service_office_payment_id !== $officePayment) {
                // M81.16 (batch 48): one receipt for several bills is undone as one, by OfficePays.
                throw new BillException('of_office', field: 'undo');
            }

            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undone_why' => mb_substr($why, 0, 250)])->save();
            $bill->paid_paisa -= $row->amount_paisa;
            self::settle($bill);
            self::audit($bill, 'undone', ['amount_paisa' => $row->amount_paisa, 'method' => $row->method, 'reason' => $why]);
            $officePayment === null && BillNotices::undone($bill, $row);
            // M81.16 (batch 51): an office that has the bill in its own books hears that the sum there is another one now.
            OfficeBooks::told($bill, (string) $row->getKey());
            self::books('undone', $row);

            return $row;
        });
    }

    /**
     * The provider lets the buyer off, all of what is left or a part. What HisabDali gets of the bill does not change.
     *
     * @param  int|null  $left  what the page said is left: a button pressed twice lets off once
     *
     * @throws BillException
     */
    public static function letOff(ServiceBill $bill, int $paisa, string $why, ?string $userId, ?int $left = null): ServiceBill
    {
        return self::under((string) $bill->getKey(), function (ServiceBill $row) use ($paisa, $why, $userId, $left) {
            self::mayTake($row, $paisa, 'let_off');

            if ($left !== null && $left !== $row->left()) {
                throw new BillException('moved', ['left' => Money::show($row->left())], 'let_off');
            }

            $row->let_off_paisa += $paisa;
            $row->forceFill(['let_off_at' => now(), 'let_off_by' => $userId, 'let_off_why' => mb_substr($why, 0, 250)]);
            self::settle($row, 'let_off', $userId);
            self::audit($row, 'let_off', ['amount_paisa' => $paisa, 'reason' => $why]);
            BillNotices::letOff($row, $paisa);
            self::books('letOff', $row);

            return $row;
        });
    }

    /** Bills this person has not paid yet, the oldest first. @return Collection<int, ServiceBill> */
    public static function owedBy(string $userId): Collection
    {
        return ServiceBill::query()->where('user_id', $userId)->whereIn('state', ServiceBill::OPEN)->with('booking')->orderBy('issued_at')->orderBy('id')->get();
    }

    /** M01.05: a bill stays for the business and the law, without the person. */
    public static function forget(string $userId): void
    {
        ServiceBill::query()->where('user_id', $userId)->update(['user_id' => null]);
    }

    /** SI-26-000001 */
    private static function nextNumber(): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('service_bills.number'))");
        $stem = 'SI-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        $last = DB::table('service_bills')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) substr((string) $last, strlen($stem)) + 1), 6, '0', STR_PAD_LEFT);
    }

    /** @param Closure(): array<string, mixed> $figures */
    private static function write(ServiceBooking $booking, string $kind, Closure $figures): ServiceBill
    {
        return DB::transaction(function () use ($booking, $kind, $figures) {
            $have = ServiceBill::query()->where('service_booking_id', $booking->getKey())->where('kind', $kind)->first();

            if ($have !== null) {
                return $have;
            }

            $f = $figures();
            $ours = $booking->business_id !== null && BillFigures::ours($f) > 0;
            // The account before the number: the same order as everywhere.
            $ours && SellerLedger::locked((string) $booking->business_id);
            $bill = new ServiceBill;
            $bill->forceFill(array_diff_key($f, ['lines' => 0]) + [
                'number' => self::nextNumber(), 'service_booking_id' => $booking->getKey(), 'kind' => $kind, 'business_id' => $booking->business_id, 'user_id' => $booking->user_id,
                'provider_name' => $booking->provider_name, 'issued_at' => now(), 'paid_paisa' => 0, 'let_off_paisa' => 0,
                'state' => $f['total_paisa'] === 0 ? ServiceBill::PAID : ServiceBill::DUE, 'paid_at' => $f['total_paisa'] === 0 ? now() : null,
            ])->save();

            foreach ($f['lines'] as $i => $line) {
                (new ServiceBillLine)->forceFill($line + ['service_bill_id' => $bill->getKey(), 'position' => $i])->save();
            }

            // M81.16 (batch 48): an office that pays this provider monthly has until that day.
            OfficeMonthly::onBill($bill, $booking);
            $ours && SellerLedger::service($bill);
            Bookings::step($booking, 'billed', 'system');
            self::audit($bill, 'made', ['total_paisa' => $bill->total_paisa]);
            BillNotices::made($bill, $booking);
            self::books('billed', $bill);

            return $bill;
        });
    }

    /** @param array<string, mixed> $row */
    private static function money(ServiceBill $bill, array $row, int $paisa): ServiceBillPayment
    {
        return self::under((string) $bill->getKey(), function (ServiceBill $bill) use ($row, $paisa) {
            $have = ServiceBillPayment::query()->where('form_key', $row['form_key'])->first();

            if ($have !== null) {
                // The button was pressed twice.
                return (string) $have->service_bill_id === (string) $bill->getKey() ? $have : throw new BillException('again');
            }

            self::mayTake($bill, $paisa);
            $payment = new ServiceBillPayment;
            $payment->forceFill($row + ['service_bill_id' => $bill->getKey(), 'amount_paisa' => $paisa, 'taken_at' => now(), 'created_at' => now()])->save();
            $bill->paid_paisa += $paisa;
            self::settle($bill, 'bill_paid', $row['taken_by'] ?? null);
            self::audit($bill, $row['method'] === 'online' ? 'paid_online' : 'taken', ['amount_paisa' => $paisa, 'method' => $row['method']]);
            $payment->service_office_payment_id === null && BillNotices::taken($bill, $payment);
            self::books('paid', $payment);

            return $payment;
        });
    }

    private static function mayTake(ServiceBill $bill, int $paisa, string $field = 'amount'): void
    {
        if (! $bill->isOpen()) {
            throw new BillException('settled', field: $field);
        }
        if ($paisa < 1) {
            throw new BillException('amount', field: $field);
        }
        if ($paisa > $bill->left()) {
            throw new BillException('more', ['left' => Money::show($bill->left())], $field);
        }
    }

    /** Where the bill stands by its sums; $step is written into the history of the booking when nothing is left. */
    private static function settle(ServiceBill $bill, ?string $step = null, ?string $userId = null): void
    {
        $open = $bill->left() > 0;
        $bill->forceFill([
            'state' => match (true) {
                $open => $bill->paid_paisa + $bill->let_off_paisa > 0 ? ServiceBill::PART : ServiceBill::DUE,
                $bill->paid_paisa === 0 && $bill->let_off_paisa > 0 => ServiceBill::LET_OFF,
                default => ServiceBill::PAID,
            },
            'paid_at' => $open ? null : now(),
        ])->save();

        if (! $open && $step !== null) {
            Bookings::step($bill->booking, $step, $userId === null ? 'system' : 'provider', $bill->provider_name, $userId);
        }
    }

    /** @template T @param Closure(ServiceBill): T $do @return T */
    private static function under(string $billId, Closure $do): mixed
    {
        return DB::transaction(function () use ($billId, $do) {
            $booking = Bookings::lock((string) ServiceBill::query()->whereKey($billId)->valueOrFail('service_booking_id'));
            $bill = ServiceBill::query()->whereKey($billId)->lockForUpdate()->firstOrFail()->setRelation('booking', $booking);

            return $do($bill);
        });
    }

    /** @param array<string, mixed> $meta */
    private static function audit(ServiceBill $bill, string $what, array $meta): void
    {
        Audit::record('commerce.service.bill.'.$what, $bill, summary: __('service_bill.audit.'.$what, ['number' => $bill->number, 'amount' => Money::toTaka((int) ($meta['amount_paisa'] ?? $bill->total_paisa))], 'bn'), meta: $meta, business: $bill->business_id === null ? false : (string) $bill->business_id);
    }

    /** M81.11 The provider's own books follow after the commit, and never stop anything here. */
    private static function books(string $what, ServiceBill|ServiceBillPayment $row): void
    {
        DB::afterCommit(function () use ($what, $row) {
            try {
                if (is_callable([JobBooks::class, $what])) {
                    JobBooks::{$what}($row);
                }
            } catch (Throwable $e) {
                Log::warning('service_bills.books failed', ['about' => $what, 'row' => (string) $row->getKey(), 'error' => $e->getMessage()]);
            }
        });
    }
}
