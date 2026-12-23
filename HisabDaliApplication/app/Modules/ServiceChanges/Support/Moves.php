<?php

namespace App\Modules\ServiceChanges\Support;

use App\Models\User;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\AnswerTime;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceBookings\Support\ServiceSmsSender;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceChanges\Models\ServiceMove;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Availability;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.08 The only place that changes the time of a booking with the same
 * provider, at the same price; it writes service_moves.
 *
 * - Not confirmed yet: the buyer changes the time at once, and the minutes of
 *   the provider to answer begin anew.
 * - Confirmed: the buyer asks, and the old time stands until the provider
 *   says yes. The provider can ask as well, and the buyer answers.
 * - One question at a time. While it waits both slots are taken
 *   (Availability counts ServiceMove::open()); room is looked at again under
 *   the lock of the provider's row before the time changes.
 * - moves_max and moves_hours count for the buyer alone.
 * - Locks as in Bookings: the booking, then the provider's row. Notices and
 *   SMS go after the transaction.
 *
 * Added by hand (batch 23).
 */
final class Moves
{
    /** For each change that is allowed a buyer may ask so many times, whatever comes of it: a provider is not to be worn down. */
    private const ASKS_EACH = 3;

    /** Minutes awake a buyer has to answer; config('hisabdali.services.booking.move_buyer_minutes') may say something else. */
    private const BUYER_MINUTES = 180;

    /** The provider asks for a time at least so many minutes from now. */
    private const SOONEST_MINUTES = 60;

    // -------------------------------------------------------------- the buyer asks

    /** Another free time of the same provider: changed at once, or asked of a provider that has confirmed. @throws BookingException */
    public static function ask(User $user, string $number, string $day, string $slot): ServiceBooking
    {
        Bookings::settle(Bookings::own($user, $number));

        return DB::transaction(function () use ($user, $number, $day, $slot) {
            $booking = Bookings::lock(Bookings::own($user, $number));

            if (self::isAt($booking, $day, $slot) && ServiceMove::query()->where('service_booking_id', $booking->getKey())->where('side', ServiceMove::BUYER)->where('state', ServiceMove::AGREED)->where('to_day', $day)->where('to_slot', $slot)->where('asked_at', '>', now()->subMinutes(2))->exists()) {
                // The button was pressed twice.
                return $booking;
            }

            self::clean($booking);
            $open = self::open($booking);

            if ($open?->side === ServiceMove::BUYER && $open->to_day->toDateString() === $day && $open->to_slot === $slot) {
                return $booking;
            }
            if (($why = self::whyNot($booking)) !== null) {
                throw new BookingException('service_changes.errors.'.$why[0], $why[1], 'time');
            }

            $provider = self::newTime($booking, $day, $slot);

            if (! Availability::isFree($provider, $day, $slot)) {
                throw new BookingException('service_changes.errors.taken', field: 'time');
            }
            if (ServiceMove::query()->where('service_booking_id', $booking->getKey())->where('service_provider_id', $provider->getKey())->where('side', ServiceMove::BUYER)->where('state', ServiceMove::REFUSED)->where('to_day', $day)->where('to_slot', $slot)->exists()) {
                throw new BookingException('service_changes.errors.said_no', field: 'time');
            }

            $move = self::write($booking, ServiceMove::BUYER, $day, $slot, $user);

            if ($booking->state === ServiceBooking::REQUESTED) {
                $starts = Slots::starts($day, $slot);
                $booking->forceFill(['answer_by' => AnswerTime::by(now(), (int) ServiceSettings::get('confirm_minutes'), $starts)]);
                $move->forceFill(['state' => ServiceMove::AGREED, 'answer_by' => null, 'answered_at' => now()])->save();
                self::change($booking, $move, ['asked_at' => now(), 'answer_by' => $booking->answer_by]);
                Bookings::step($booking, 'moved', 'buyer', $booking->provider_name, (string) $user->getKey());
                self::tell($booking, $move, 'provider', 'moved');

                return $booking;
            }

            $move->forceFill(['answer_by' => self::answerBy($booking, $day, $slot, (int) ServiceSettings::get('confirm_minutes'))])->save();
            Bookings::step($booking, 'move_asked', 'buyer', $booking->provider_name, (string) $user->getKey());
            self::tell($booking, $move, 'provider', 'asked');

            return $booking;
        });
    }

    /** Why this buyer cannot change the time now, as [word, values]; null when they can. @return array{0: string, 1: array<string, string>}|null */
    public static function whyNot(ServiceBooking $booking): ?array
    {
        $max = (int) $booking->term('moves_max');
        $hours = (int) $booking->term('moves_hours');

        return match (true) {
            ! in_array($booking->state, [ServiceBooking::REQUESTED, ServiceBooking::CONFIRMED], true) => ['state', []],
            $max <= 0 => ['off', []],
            $booking->moves >= $max => ['often', ['count' => Display::number($max)]],
            now()->gt($booking->starts_at->copy()->subHours($hours)) => ['soon', ['hours' => Display::number($hours)]],
            self::open($booking) !== null => ['waits', []],
            ServiceMove::query()->where('service_booking_id', $booking->getKey())->where('side', ServiceMove::BUYER)->count() >= $max * self::ASKS_EACH => ['many_asks', []],
            default => null,
        };
    }

    // -------------------------------------------------------------- the provider asks

    /** The provider of a confirmed booking asks for another time; it need not be one it has ticked in its week. @throws BookingException */
    public static function propose(string $businessId, string $number, User $by, string $day, string $slot, string $reason): ServiceMove
    {
        return DB::transaction(function () use ($businessId, $number, $by, $day, $slot, $reason) {
            [$booking] = Bookings::lockAsked($businessId, $number, ServiceBooking::CONFIRMED, before: false);
            self::clean($booking);

            if (($open = self::open($booking)) !== null) {
                if ($open->side === ServiceMove::PROVIDER && $open->to_day->toDateString() === $day && $open->to_slot === $slot) {
                    return $open;
                }

                throw new BookingException('service_changes.errors.waits', field: 'day');
            }

            $provider = self::newTime($booking, $day, $slot, 'day');

            if (Slots::starts($day, $slot)->lt(now()->addMinutes(self::SOONEST_MINUTES))) {
                throw new BookingException('service_changes.errors.too_soon', field: 'day');
            }
            if (! Availability::hasRoom($provider, $day, $slot, (string) $booking->getKey())) {
                throw new BookingException('service_changes.errors.full', field: 'day');
            }

            $move = self::write($booking, ServiceMove::PROVIDER, $day, $slot, $by, $reason);
            $move->forceFill(['answer_by' => self::answerBy($booking, $day, $slot, (int) (BookingRules::get('move_buyer_minutes') ?? self::BUYER_MINUTES))])->save();
            Bookings::step($booking, 'offer', 'provider', $booking->provider_name, (string) $by->getKey());
            self::audit($booking, $move, 'asked', $businessId);
            self::tell($booking, $move, 'buyer', 'offer', sms: 'offer');

            return $move;
        });
    }

    // -------------------------------------------------------------- the answers

    /** Yes to what the other side asked. @param string $moveId what the page showed @throws BookingException */
    public static function agree(User $by, string $number, string $moveId, ?string $businessId = null): ServiceBooking
    {
        return self::answer($by, $number, $moveId, $businessId, function (ServiceBooking $booking, ServiceMove $move, bool $buyer) use ($by, $businessId) {
            $day = $move->to_day->toDateString();
            $provider = Bookings::lockProvider(Provider::query()->whereKey($booking->service_provider_id));

            if (! Availability::hasRoom($provider, $day, $move->to_slot, (string) $booking->getKey())) {
                throw new BookingException('service_changes.errors.full');
            }

            $move->forceFill(['state' => ServiceMove::AGREED, 'answered_at' => now(), 'answered_by' => $by->getKey()])->save();
            self::change($booking, $move);
            Bookings::step($booking, $buyer ? 'offer_yes' : 'move_yes', $buyer ? 'buyer' : 'provider', $booking->provider_name, (string) $by->getKey());

            if ($buyer) {
                self::tell($booking, $move, 'provider', 'offer_yes');
            } else {
                self::audit($booking, $move, 'agreed', (string) $businessId);
                self::tell($booking, $move, 'buyer', 'yes', sms: 'yes');
            }
        });
    }

    /** No: the old time stays. @throws BookingException */
    public static function refuse(User $by, string $number, string $moveId, ?string $businessId = null): ServiceBooking
    {
        return self::answer($by, $number, $moveId, $businessId, function (ServiceBooking $booking, ServiceMove $move, bool $buyer) use ($by, $businessId) {
            $move->forceFill(['state' => ServiceMove::REFUSED, 'answered_at' => now(), 'answered_by' => $by->getKey()])->save();
            Bookings::step($booking, $buyer ? 'offer_no' : 'move_no', $buyer ? 'buyer' : 'provider', $booking->provider_name, (string) $by->getKey());
            $buyer || self::audit($booking, $move, 'refused', (string) $businessId);
            self::tell($booking, $move, $buyer ? 'provider' : 'buyer', $buyer ? 'offer_no' : 'no');
        });
    }

    /** Whoever asked no longer wants it: the old time stays. @throws BookingException */
    public static function takeBack(User $by, string $number, string $moveId, ?string $businessId = null): ServiceBooking
    {
        return self::answer($by, $number, $moveId, $businessId, function (ServiceBooking $booking, ServiceMove $move, bool $buyer) use ($by, $businessId) {
            $move->forceFill(['state' => ServiceMove::TAKEN_BACK, 'answered_at' => now(), 'answered_by' => $by->getKey()])->save();
            Bookings::step($booking, $buyer ? 'move_back' : 'offer_back', $buyer ? 'buyer' : 'provider', $booking->provider_name, (string) $by->getKey());
            $buyer || self::audit($booking, $move, 'taken_back', (string) $businessId);
            self::tell($booking, $move, $buyer ? 'provider' : 'buyer', 'taken_back');
        }, own: true);
    }

    // -------------------------------------------------------------- the clock

    /** No answer in time, or the booking went on without one. False when it is not so. */
    public static function lapse(string $moveId): bool
    {
        $id = ServiceMove::query()->whereKey($moveId)->value('service_booking_id');

        return $id !== null && DB::transaction(fn () => self::clean(Bookings::lock((string) $id)));
    }

    /** The job, every minute. @return array{ended: int} */
    public static function run(): array
    {
        $done = 0;
        $open = ServiceMove::query()->select('service_moves.id')->open();

        foreach (ServiceMove::query()->where('state', ServiceMove::WAITING)->whereNotIn('id', $open)->orderBy('answer_by')->limit(200)->pluck('id') as $id) {
            try {
                $done += self::lapse((string) $id) ? 1 : 0;
            } catch (Throwable $e) {
                Log::warning('service_changes.job failed', ['move' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return ['ended' => $done];
    }

    /** The question that waits now, or null. */
    public static function open(ServiceBooking $booking): ?ServiceMove
    {
        return ServiceMove::query()->open()->where('service_booking_id', $booking->getKey())->first();
    }

    // -------------------------------------------------------------- the writing

    /** @param Closure(ServiceBooking, ServiceMove, bool): void $do @param bool $own the one who asked acts, not the one who was asked */
    private static function answer(User $by, string $number, string $moveId, ?string $businessId, Closure $do, bool $own = false): ServiceBooking
    {
        $buyer = $businessId === null;
        // What is late is settled for good before anybody hears that it is late.
        ServiceMove::query()->whereKey($moveId)->where('state', ServiceMove::WAITING)->where('answer_by', '<=', now())->exists() && self::lapse($moveId);

        return DB::transaction(function () use ($by, $number, $moveId, $businessId, $do, $own, $buyer) {
            $booking = Bookings::lock($buyer ? Bookings::own($by, $number) : Bookings::asked($businessId, $number));

            if (! $buyer && (string) $booking->business_id !== $businessId) {
                throw new BookingException('moved_on');
            }

            $move = ServiceMove::query()->where('service_booking_id', $booking->getKey())->whereKey($moveId)->firstOrFail();

            if (($move->side === ServiceMove::BUYER) !== ($buyer === $own)) {
                throw new BookingException('service_changes.errors.not_yours');
            }
            if ((string) self::open($booking)?->getKey() !== $moveId) {
                throw new BookingException('service_changes.errors.'.($move->state === ServiceMove::LATE ? 'late' : 'over'));
            }

            $do($booking, $move, $buyer);

            return $booking;
        });
    }

    /** Ends a question that is not open any more; the booking is locked. */
    private static function clean(ServiceBooking $booking): bool
    {
        $move = ServiceMove::query()->where('service_booking_id', $booking->getKey())->where('state', ServiceMove::WAITING)->first();

        if ($move === null || (string) self::open($booking)?->getKey() === (string) $move->getKey()) {
            return false;
        }

        // The booking still stands as it was: only the answer did not come.
        $late = $booking->state === ServiceBooking::CONFIRMED && (string) $booking->service_provider_id === (string) $move->service_provider_id && self::isAt($booking, $move->from_day->toDateString(), $move->from_slot);
        $move->forceFill(['state' => $late ? ServiceMove::LATE : ServiceMove::DROPPED])->save();

        if ($late) {
            $buyer = $move->side === ServiceMove::BUYER;
            Bookings::step($booking, $buyer ? 'move_late' : 'offer_late', 'system', $booking->provider_name);
            // Whoever asked hears that the old time stands.
            self::tell($booking, $move, $buyer ? 'buyer' : 'provider', 'late');
        }

        return true;
    }

    /** The new time makes sense, and the provider's row is locked. @throws BookingException */
    private static function newTime(ServiceBooking $booking, string $day, string $slot, string $field = 'time'): Provider
    {
        if (self::isAt($booking, $day, $slot)) {
            throw new BookingException('service_changes.errors.same', field: $field);
        }

        $provider = Bookings::lockProvider(Provider::query()->whereKey($booking->service_provider_id));

        if (! Availability::inWindow($day) || ! in_array($slot, Slots::all(), true)) {
            throw new BookingException('service_changes.errors.taken', field: $field);
        }
        // Somebody who is paused or shut can finish what was promised, but takes no new time.
        if (! $provider->isActive() || $provider->business()->value('status') !== 'active') {
            throw new BookingException('service_changes.errors.not_active', field: $field);
        }

        return $provider;
    }

    private static function write(ServiceBooking $booking, string $side, string $day, string $slot, User $by, ?string $reason = null): ServiceMove
    {
        $move = (new ServiceMove)->forceFill([
            'service_booking_id' => $booking->getKey(), 'service_provider_id' => $booking->service_provider_id, 'business_id' => $booking->business_id, 'side' => $side, 'state' => ServiceMove::WAITING,
            'from_day' => $booking->day->toDateString(), 'from_slot' => $booking->slot, 'to_day' => $day, 'to_slot' => $slot, 'reason' => $reason, 'asked_by' => $by->getKey(), 'asked_at' => now(), 'answer_by' => now()->addMinute(),
        ]);
        $move->save();

        return $move;
    }

    /** The new time stands: in the booking and in the row of the provider that was asked. @param array<string, mixed> $ask */
    private static function change(ServiceBooking $booking, ServiceMove $move, array $ask = []): void
    {
        $day = $move->to_day->toDateString();
        $booking->forceFill([
            'day' => $day, 'slot' => $move->to_slot, 'starts_at' => Slots::starts($day, $move->to_slot)->utc(), 'ends_at' => Slots::ends($day, $move->to_slot)->utc(), 'reminded_at' => null,
            'moves' => $booking->moves + ($move->side === ServiceMove::BUYER ? 1 : 0),
        ])->save();
        BookingAsk::query()->where('service_booking_id', $booking->getKey())->whereIn('result', BookingAsk::OPEN)->first()?->forceFill(['day' => $day, 'slot' => $move->to_slot] + $ask)->save();
        // The provider's job card moves to the new day (M81.11).
        $booking->state === ServiceBooking::CONFIRMED && Bookings::books('confirmed', $booking);
    }

    /** The minutes to answer, and always before the earlier of the two times begins; the old one counts only while it is ahead. */
    private static function answerBy(ServiceBooking $booking, string $day, string $slot, int $minutes): CarbonImmutable
    {
        $new = Slots::starts($day, $slot);

        return AnswerTime::by(now(), $minutes, $booking->starts_at->isFuture() && $booking->starts_at->lt($new) ? $booking->starts_at : $new);
    }

    private static function isAt(ServiceBooking $booking, string $day, string $slot): bool
    {
        return $booking->day->toDateString() === $day && $booking->slot === $slot;
    }

    /** @param string $who buyer or provider @param string|null $sms the words of the SMS to the buyer (switch sms_moved) */
    private static function tell(ServiceBooking $booking, ServiceMove $move, string $who, string $key, ?string $sms = null): void
    {
        $fill = ['new' => fn () => BookingWords::when($move->to_day, $move->to_slot), 'old' => fn () => BookingWords::when($move->from_day, $move->from_slot), 'until' => fn () => BookingWords::time($move->answer_by), 'answer' => fn () => BookingWords::time($booking->answer_by)];
        $words = 'service_changes.notice.'.$who.'.'.$key;
        $id = (string) $move->getKey();

        DB::afterCommit(function () use ($booking, $who, $words, $id, $fill, $sms) {
            $who === 'provider' ? BookingNotices::provider($booking, $words, (string) $booking->business_id, $id, $fill) : BookingNotices::buyer($booking, $words, $id, $fill);
            $sms === null || ServiceSmsSender::buyer($booking, 'moved', $id.'.'.$sms, 'service_changes.sms.'.$sms, $fill);
        });
    }

    private static function audit(ServiceBooking $booking, ServiceMove $move, string $what, string $businessId): void
    {
        Audit::record('commerce.service.move.'.$what, $booking, summary: __('service_changes.audit.'.$what, ['number' => $booking->number, 'new' => BookingWords::in('bn', fn () => BookingWords::when($move->to_day, $move->to_slot))], 'bn'),
            meta: array_filter(['reason' => $move->reason, 'from' => $move->from_day->toDateString().' '.$move->from_slot, 'to' => $move->to_day->toDateString().' '.$move->to_slot]), business: $businessId);
    }
}
