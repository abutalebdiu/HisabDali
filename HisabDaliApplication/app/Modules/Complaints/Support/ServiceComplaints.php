<?php

namespace App\Modules\Complaints\Support;

use App\Modules\Complaints\Models\Complaint;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceWarranty\Support\Warranty;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * M81.15 Who may complain about which booking of a service, and until when:
 * from the moment a provider said yes until warranty days (at least seven)
 * after the end of the booking. A buyer whose provider never came may have
 * picked another one: the complaint is about the one they name. It writes
 * nothing; that is Complaints. Added by hand (batch 23).
 */
final class ServiceComplaints
{
    public const LEAST_DAYS = 7;

    /** Every provider that once said yes to this booking, the newest first, each once. @return Collection<int, BookingAsk> */
    public static function providers(ServiceBooking $booking): Collection
    {
        $said = [BookingAsk::CONFIRMED, BookingAsk::DONE, BookingAsk::NO_SHOW, BookingAsk::CALLED_OFF];
        $asks = $booking->relationLoaded('asks') ? $booking->asks : $booking->asks()->get();

        // One that was left or closed after its yes still has the time of that yes.
        return $asks->filter(fn (BookingAsk $a) => $a->business_id !== null && (in_array($a->result, $said, true) || ($a->answered_at !== null && $a->result !== BookingAsk::DECLINED)))
            ->reverse()->unique(fn (BookingAsk $a) => (string) $a->business_id)->values();
    }

    /** The provider a complaint is about: the named one, or the last that said yes. */
    public static function ask(ServiceBooking $booking, ?string $businessId = null): ?BookingAsk
    {
        return self::providers($booking)->first(fn (BookingAsk $a) => $businessId === null || (string) $a->business_id === $businessId);
    }

    /** Days after the end in which one can still complain. */
    public static function days(ServiceBooking $booking): int
    {
        return max(self::LEAST_DAYS, (int) $booking->warranty_days);
    }

    /** The last moment; null while the booking goes on. */
    public static function until(ServiceBooking $booking): ?Carbon
    {
        $end = match ($booking->state) {
            ServiceBooking::DONE => $booking->done_at,
            ServiceBooking::CANCELLED, ServiceBooking::LAPSED => $booking->closed_at,
            default => null,
        };

        $until = $end?->copy()->addDays(self::days($booking));
        // M81.13 (batch 24): a free visit makes the warranty longer.
        $warranty = $until === null ? null : Warranty::until($booking);

        return $warranty !== null && $warranty->gt($until) ? Carbon::instance($warranty) : $until;
    }

    /** Why this side cannot complain now (lang complaint.errors.*), or null when it can. */
    public static function whyNot(ServiceBooking $booking, ?BookingAsk $ask, string $side): ?string
    {
        return match (true) {
            $ask === null => 'service_not_yet',
            self::until($booking)?->isPast() === true => 'service_late',
            Complaint::query()->where('service_booking_id', $booking->getKey())->where('business_id', $ask->business_id)->where('by_side', $side)->where('state', Complaint::OPEN)->exists() => 'service_open',
            default => null,
        };
    }

    /** @throws ComplaintException */
    public static function mustBeAble(ServiceBooking $booking, ?BookingAsk $ask, string $side): void
    {
        if (($why = self::whyNot($booking, $ask, $side)) !== null) {
            throw new ComplaintException($why, ['days' => Display::number(self::days($booking))]);
        }
    }

    /** What was written about a booking, the newest first; for a provider only what is between it and the buyer. @return Collection<int, Complaint> */
    public static function of(ServiceBooking $booking, ?string $businessId = null): Collection
    {
        return Complaint::query()->where('service_booking_id', $booking->getKey())->when($businessId !== null, fn ($q) => $q->where('business_id', $businessId))
            ->with('business')->orderByDesc('opened_at')->orderByDesc('number')->get();
    }
}
