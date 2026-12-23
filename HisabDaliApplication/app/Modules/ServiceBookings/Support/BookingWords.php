<?php

namespace App\Modules\ServiceBookings\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Support\Display;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Upazilas;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** M81.04 How a booking is written on pages, in notices and in SMS, always in the language that is set. Added by hand (batch 22). */
final class BookingWords
{
    /** "শনিবার, ২৬-১২-২০২৬" */
    public static function day(CarbonInterface|string $day): string
    {
        $day = CarbonImmutable::parse(is_string($day) ? $day : $day->toDateString(), 'Asia/Dhaka');

        return __('service_booking.days.'.$day->dayOfWeek).', '.Display::date($day);
    }

    /** "শনিবার, ২৬-১২-২০২৬, সকাল ৯টা – ১১টা" */
    public static function when(CarbonInterface|string $day, string $slot): string
    {
        return self::day($day).', '.Slots::label($slot);
    }

    /** "২৬-১২-২০২৬, ০৮:৩০" in Dhaka. */
    public static function time(?CarbonInterface $at): string
    {
        return $at === null ? '' : Display::digits(CarbonImmutable::instance($at)->setTimezone('Asia/Dhaka')->format('d-m-Y, H:i'));
    }

    /** "সাভার, ঢাকা" */
    public static function place(string $district, string $upazila): string
    {
        $name = Locations::district($district);

        return implode(', ', array_filter([$upazila === '' ? null : Upazilas::label($district, $upazila), $name === null ? null : SampleCatalog::t($name)]));
    }

    /** What it will cost as far as anybody can say now: "৳৫০০ × ২ = ৳১,০০০", or the charge of the visit. Works for a booking and for one asked provider. */
    public static function price(string $type, int $quantity, ?int $unit, ?int $visit, ?int $estimate): string
    {
        if ($type === 'visit_quote' || $unit === null) {
            return $visit > 0 ? __('service_booking.price.visit', ['amount' => Money::show($visit)]) : __('service_booking.price.visit_free');
        }

        return match (true) {
            $type === 'hourly' => __('service_booking.price.hourly', ['unit' => Money::show($unit), 'hours' => Display::number($quantity), 'total' => Money::show((int) $estimate)]),
            $quantity > 1 => __('service_booking.price.many', ['unit' => Money::show($unit), 'count' => Display::number($quantity), 'total' => Money::show((int) $estimate)]),
            default => Money::show((int) $estimate),
        };
    }

    /** "AC বেসিক সার্ভিস, ১.৫ টন" */
    public static function what(ServiceBooking $booking): string
    {
        return implode(', ', array_filter([$booking->words(), $booking->words('option_name')]));
    }

    /** M81.06 What came of the asking, for the provider's pages: a key of service_booking.panel.results. */
    public static function result(BookingAsk $ask, ServiceBooking $booking): string
    {
        return match ($ask->result) {
            BookingAsk::CONFIRMED => in_array($booking->state, [ServiceBooking::ON_THE_WAY, ServiceBooking::STARTED], true) ? $booking->state : ($booking->starts_at->isPast() ? 'past' : 'confirmed'),
            BookingAsk::LEFT => $ask->reason === 'admin' ? 'by_admin' : ['provider' => 'absent', 'system' => 'untouched', 'admin' => 'by_admin'][(string) $booking->closed_by] ?? 'left',
            default => $ask->result,
        };
    }

    /** M81.06 Where it stands, for the buyer: a key of service_booking.show.now. */
    public static function now(ServiceBooking $booking): string
    {
        $more = match ($booking->state) {
            ServiceBooking::CONFIRMED => $booking->starts_at->isPast() ? 'past' : null,
            ServiceBooking::DONE => $booking->result === 'visit_only' ? 'visit_only' : null,
            ServiceBooking::CANCELLED => ['provider' => 'absent', 'admin' => 'admin'][(string) $booking->closed_by] ?? ($booking->bills()->where('kind', ServiceBill::CANCEL)->exists() ? 'charged' : null),
            ServiceBooking::LAPSED => $booking->close_reason === 'untouched' ? 'untouched' : ($booking->pick_until !== null ? 'no_pick' : null),
            default => null,
        };

        return $booking->state.($more === null ? '' : '_'.$more);
    }

    /** The first real name, without "মো." and the like: all a provider sees before saying yes. */
    public static function firstName(string $name): string
    {
        $titles = ['মো', 'মোঃ', 'মোহাম্মদ', 'মোহাম্মাদ', 'মুহাম্মদ', 'মোছাঃ', 'মোছা', 'মোসাঃ', 'মোসা', 'মিস', 'মিসেস', 'ডাঃ', 'ডা', 'md', 'mohammad', 'mohammed', 'muhammad', 'mst', 'mr', 'mrs', 'ms', 'miss', 'dr'];
        $words = preg_split('/[\s.]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            if (! in_array(mb_strtolower($word), $titles, true)) {
                return $word;
            }
        }

        return $words[0] ?? '';
    }

    /** What the buyer wrote, for a provider that has not confirmed: a telephone number in it is covered. */
    public static function covered(?string $text): string
    {
        return (string) preg_replace('/(?:\+|০|0|৮৮|88)?[\d০-৯](?:[\s().-]*[\d০-৯]){7,}/u', '•••••', (string) $text);
    }

    /** Do this in another language and come back. */
    public static function in(string $locale, callable $do): mixed
    {
        $now = app()->getLocale();
        app()->setLocale($locale === 'en' ? 'en' : 'bn');

        try {
            return $do();
        } finally {
            app()->setLocale($now);
        }
    }
}
