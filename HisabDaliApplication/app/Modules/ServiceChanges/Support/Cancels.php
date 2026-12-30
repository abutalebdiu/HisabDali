<?php

namespace App\Modules\ServiceChanges\Support;

use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceChanges\Models\ServiceMove;
use App\Modules\ServiceRatings\Support\Marks;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M81.08 What it costs a buyer to cancel, by the terms that stood when the
 * booking was made (off at the start). Free while the provider has not
 * confirmed; free until so many hours before the slot; free when the provider
 * moved or wants to move the time, or does not come. After the work has begun
 * nobody cancels. The charge is the provider's: a bill of its own (M81.09).
 * Whoever owes one books nothing new until it is paid or let off. Added by
 * hand (batch 23).
 */
final class Cancels
{
    /** The buyer can still cancel in these. */
    public const STATES = [ServiceBooking::REQUESTED, ServiceBooking::PICK, ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY];

    /** Minutes after the slot began from which a provider that has not even set off counts as not coming. */
    public const LATE_MINUTES = 60;

    /** What a cancel by the buyer costs now, in paisa; 0 = free. */
    public static function charge(ServiceBooking $booking): int
    {
        $paisa = (int) $booking->term('cancel_paisa');

        return $paisa > 0 && self::isLate($booking) ? $paisa : 0;
    }

    /** After the free time, and the provider is coming as agreed. It is counted also where it costs nothing (M81.12, ServiceRatings\Support\Marks). */
    public static function isLate(ServiceBooking $booking): bool
    {
        return in_array($booking->state, [ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY], true)
            && now()->gt(self::freeUntil($booking)) && ! self::notComing($booking) && ! self::movedByProvider($booking);
    }

    /** Until when it costs nothing for somebody who simply changes their mind. */
    public static function freeUntil(ServiceBooking $booking): CarbonImmutable
    {
        return CarbonImmutable::instance($booking->starts_at)->subHours(max(0, (int) $booking->term('cancel_free_hours')));
    }

    public static function may(ServiceBooking $booking): bool
    {
        return in_array($booking->state, self::STATES, true) && ($booking->state !== ServiceBooking::REQUESTED || $booking->starts_at->isFuture());
    }

    /**
     * The buyer cancels; called by Bookings::cancel. What the page showed ($seen) must cover what it costs now, so that nobody pays what they have not read.
     *
     * @throws BookingException
     */
    public static function cancel(User $user, string $number, ?string $reason = null, ?int $seen = null): ServiceBooking
    {
        Bookings::settle(Bookings::own($user, $number));

        return DB::transaction(function () use ($user, $number, $reason, $seen) {
            Bookings::lockPerson((string) $user->getKey());
            $booking = Bookings::lock(Bookings::own($user, $number));

            if ($booking->state === ServiceBooking::CANCELLED) {
                return $booking;
            }
            if (in_array($booking->state, [ServiceBooking::STARTED, ServiceBooking::DONE], true)) {
                throw new BookingException('service_changes.errors.begun');
            }

            Bookings::must($booking, self::STATES, before: $booking->state === ServiceBooking::REQUESTED);
            $paisa = self::charge($booking);

            if ($paisa > (int) $seen) {
                throw new BookingException('service_changes.errors.costs_now', ['amount' => Money::show($paisa)]);
            }

            $business = (string) $booking->business_id;
            $lateFor = self::isLate($booking) ? Bookings::openAsk($booking) : null;
            Bookings::close($booking, $reason, (string) $user->getKey());
            Marks::lateCancel($booking, $lateFor);

            if ($paisa > 0) {
                $bill = Bills::cancelled($booking, $paisa);
                Audit::record('commerce.service.cancel.charged', $booking, summary: __('service_changes.audit.charged', ['number' => $booking->number, 'amount' => Money::show($paisa)], 'bn'), meta: ['paisa' => $paisa, 'bill' => $bill->number], business: $business);
            }

            return $booking;
        });
    }

    /** Charges of late cancels this person still owes, the oldest first. @return Collection<int, ServiceBill> */
    public static function owedBy(string $userId): Collection
    {
        return ServiceBill::query()->with('booking')->where('user_id', $userId)->whereIn('state', ServiceBill::OPEN)->where('kind', ServiceBill::CANCEL)
            // What an office owes is the office's (M81.16, batch 48: OfficeRequests::mayBook).
            ->whereHas('booking', fn ($q) => $q->whereNull('service_office_id'))->orderBy('issued_at')->get();
    }

    /** Called by Bookings before a new booking, under the lock of the person. @throws BookingException */
    public static function mayBook(string $userId): void
    {
        $owed = self::owedBy($userId);

        if ($owed->isNotEmpty()) {
            throw new BookingException('service_changes.errors.owes', ['amount' => Money::show((int) $owed->sum(fn (ServiceBill $b) => $b->left())), 'number' => (string) $owed->first()->booking?->number]);
        }
    }

    /** What the booking form promises about cancelling, by the rules of today. */
    public static function promise(): string
    {
        $paisa = ServiceSettings::get('cancel_fee_on') ? (int) ServiceSettings::get('cancel_paisa') : 0;

        return $paisa > 0
            ? (string) __('service_changes.promise.fee', ['hours' => Display::number((int) ServiceSettings::get('cancel_free_hours')), 'amount' => Money::show($paisa)])
            : (string) __('service_changes.promise.free');
    }

    /** What stands above the button: free, free until then and so much after, or so much now. */
    public static function words(ServiceBooking $booking): string
    {
        $term = (int) $booking->term('cancel_paisa');
        $fill = ['amount' => Money::show($term), 'until' => BookingWords::time(self::freeUntil($booking)), 'provider' => $booking->provider_name];

        return (string) match (true) {
            self::charge($booking) > 0 => __('service_changes.cancel.costs', $fill),
            $term === 0 => __('service_changes.cancel.free'),
            ! $booking->isGoingOn() => __('service_changes.cancel.free_unconfirmed', $fill),
            self::movedByProvider($booking) => __('service_changes.cancel.free_moved', $fill),
            self::notComing($booking) => __('service_changes.cancel.free_late', $fill),
            default => __('service_changes.cancel.free_until', $fill),
        };
    }

    /** Its time came and the provider has not set off, or set off and the whole slot went by. */
    private static function notComing(ServiceBooking $booking): bool
    {
        return $booking->state === ServiceBooking::ON_THE_WAY ? $booking->ends_at->isPast() : $booking->starts_at->copy()->addMinutes(self::LATE_MINUTES)->isPast();
    }

    /** The provider that has it now moved the time, or has asked to. */
    private static function movedByProvider(ServiceBooking $booking): bool
    {
        return ServiceMove::query()->where('service_booking_id', $booking->getKey())->where('service_provider_id', $booking->service_provider_id)->where('side', ServiceMove::PROVIDER)
            ->where(fn ($q) => $q->where('state', ServiceMove::AGREED)->orWhere(fn ($w) => $w->open()))->exists();
    }
}
