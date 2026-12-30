<?php

namespace App\Modules\ServiceOffices\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillPayment;
use App\Modules\ServiceBills\Support\BillException;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceOffices\Models\OfficePayment;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * M81.16 An office paid one provider for several bills at once, by hand: the
 * provider writes it down once. It is shared over the open bills, the oldest
 * first, to the paisa; Bills::take writes every share and Bills::undo takes
 * all of them back together, so the bills and the provider's own books are
 * what they always are. One receipt.
 *
 * Locks: this office at this provider, the bookings by id, then those of
 * Bills. Added by hand (batch 48).
 */
final class OfficePays
{
    /** Bills of one office that are still open at a provider, the oldest first. @return Builder<ServiceBill> */
    public static function openAt(string $businessId, string $officeId): Builder
    {
        return ServiceBill::query()->where('business_id', $businessId)->whereIn('state', ServiceBill::OPEN)->whereHas('booking', fn ($q) => $q->where('service_office_id', $officeId))->orderBy('issued_at')->orderBy('id');
    }

    /** @throws OfficeException|BillException */
    public static function take(string $businessId, ServiceOffice $office, string $method, int $paisa, ?string $reference, string $formKey, string $userId): OfficePayment
    {
        in_array($method, Bills::METHODS, true) || throw new OfficeException('method', field: 'method');
        $paisa > 0 || throw new OfficeException('amount', field: 'amount');

        return DB::transaction(function () use ($businessId, $office, $method, $paisa, $reference, $formKey, $userId) {
            self::lock($businessId, (string) $office->getKey());
            $have = OfficePayment::query()->where('form_key', $formKey)->first();

            if ($have !== null) {
                return (string) $have->business_id === $businessId && (string) $have->service_office_id === (string) $office->getKey() ? $have : throw new OfficeException('again');
            }

            ServiceBooking::query()->whereIn('id', self::openAt($businessId, (string) $office->getKey())->pluck('service_booking_id'))->orderBy('id')->lockForUpdate()->pluck('id');
            $bills = self::openAt($businessId, (string) $office->getKey())->get();
            $left = (int) $bills->sum(fn (ServiceBill $b) => $b->left());
            $left > 0 || throw new OfficeException('nothing_open', field: 'amount');
            $paisa <= $left || throw new OfficeException('more', ['left' => Money::show($left)], 'amount');
            $payment = (new OfficePayment)->forceFill([
                'number' => self::nextNumber(), 'service_office_id' => $office->getKey(), 'business_id' => $businessId, 'provider_name' => $bills->first()->provider_name, 'method' => $method, 'amount_paisa' => $paisa,
                'reference' => blank($reference) ? null : mb_substr(trim((string) $reference), 0, 60), 'taken_by' => $userId, 'taken_at' => now(), 'form_key' => $formKey,
            ]);
            $payment->save();
            $rest = $paisa;

            foreach ($bills as $bill) {
                if ($rest === 0) {
                    break;
                }

                $share = min($rest, $bill->left());
                Bills::take($bill, $method, $share, $payment->reference, (string) Uuid::uuid5($formKey, (string) $bill->getKey()), $userId, (string) $payment->getKey());
                $rest -= $share;
            }

            self::note($payment, $office, 'paid');
            OfficeNotices::people($office, 'pay', 'paid', (string) $payment->getKey(), fn () => ['provider' => $payment->provider_name, 'amount' => Money::show($paisa), 'number' => Display::digits($payment->number)],
                route('account.service_offices.receipt', [$office, $payment->getKey()], absolute: false));

            return $payment;
        });
    }

    /** Written down by mistake: every share of it, at once. @throws OfficeException|BillException */
    public static function undo(string $businessId, string $paymentId, string $why, string $userId): OfficePayment
    {
        return DB::transaction(function () use ($businessId, $paymentId, $why, $userId) {
            $payment = OfficePayment::query()->where('business_id', $businessId)->whereKey($paymentId)->firstOrFail();
            self::lock($businessId, (string) $payment->service_office_id);
            $payment->refresh();

            if ($payment->undone_at !== null) {
                return $payment;
            }

            $shares = $payment->shares()->with('bill')->get();
            ServiceBooking::query()->whereIn('id', $shares->map(fn (ServiceBillPayment $p) => $p->bill->service_booking_id))->orderBy('id')->lockForUpdate()->pluck('id');

            foreach ($shares as $share) {
                Bills::undo($share, $why, $userId, (string) $payment->getKey());
            }

            $payment->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undone_why' => mb_substr($why, 0, 250)])->save();
            $office = $payment->office;
            self::note($payment, $office, 'unpaid', ['reason' => $why]);
            OfficeNotices::people($office, 'pay', 'unpaid', (string) $payment->getKey(), fn () => ['provider' => $payment->provider_name, 'amount' => Money::show($payment->amount_paisa), 'number' => Display::digits($payment->number)],
                route('account.service_offices.bills', $office, absolute: false));

            return $payment;
        });
    }

    private static function lock(string $businessId, string $officeId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['service_office_payments.'.$businessId.'.'.$officeId]);
    }

    /** OM-26-000001. The lock is held until the end: receipts follow each other without a gap. */
    private static function nextNumber(): string
    {
        DB::select("SELECT pg_advisory_xact_lock(hashtext('service_office_payments.number'))");
        $stem = 'OM-'.Carbon::now('Asia/Dhaka')->format('y').'-';
        $last = DB::table('service_office_payments')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) substr((string) $last, strlen($stem)) + 1), 6, '0', STR_PAD_LEFT);
    }

    /** @param array<string, mixed> $meta */
    private static function note(OfficePayment $payment, ServiceOffice $office, string $what, array $meta = []): void
    {
        Audit::record('commerce.service_office.'.$what, $payment, summary: __('service_offices.audit.'.$what, ['office' => $office->name, 'number' => $payment->number, 'amount' => Money::toTaka($payment->amount_paisa)], 'bn'), meta: $meta + ['amount_paisa' => $payment->amount_paisa, 'method' => $payment->method, 'bills' => $payment->shares()->count()], business: (string) $payment->business_id);
    }
}
