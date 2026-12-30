<?php

namespace App\Modules\ServiceBoard\Support;

use App\Models\User;
use App\Modules\ServiceBoard\Models\BoardNote;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceBookings\Support\ServiceSmsSender;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M81.15 What an admin can do with a booking of a service, each with a
 * reason the buyer and the provider read, and each in the audit log:
 * cancel it (never a charge), let the buyer choose again, give the provider
 * more time to answer. HisabDali never picks a provider (owner). Also its own
 * notes, and looking at the address and the numbers. The booking itself is
 * written through Bookings, under its lock. Added by hand (batch 23).
 */
final class BoardActs
{
    /** An admin can end a booking until the work is done, also one that was begun and never finished. */
    public const CAN_CANCEL = [ServiceBooking::REQUESTED, ServiceBooking::PICK, ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY, ServiceBooking::STARTED];

    public const CAN_OPEN = [ServiceBooking::REQUESTED, ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY];

    public static function mayCancel(ServiceBooking $booking): bool
    {
        return in_array($booking->state, self::CAN_CANCEL, true);
    }

    /** Also one that lapsed a few days ago, when the buyer is still there and wants somebody. */
    public static function mayOpen(ServiceBooking $booking): bool
    {
        // Nobody else can come for a free visit under a warranty (M81.13, batch 24), or for one of a yearly contract (M81.16, batch 48).
        return $booking->parent_id !== null || $booking->service_contract_id !== null ? false : in_array($booking->state, self::CAN_OPEN, true)
            || ($booking->state === ServiceBooking::LAPSED && $booking->user_id !== null && $booking->closed_at?->gt(now()->subDays((int) BoardRules::get('open_again_days'))) === true);
    }

    /** The provider has not answered yet, and there is time left before the slot begins. */
    public static function mayProlong(ServiceBooking $booking): bool
    {
        return $booking->state === ServiceBooking::REQUESTED && $booking->answer_by !== null && self::last($booking)->gt($booking->answer_by);
    }

    /** Free of charge, whatever the rules of cancelling say. @throws BookingException */
    public static function cancel(string $number, string $reason, User $admin): ServiceBooking
    {
        return self::act($number, BoardNote::CANCEL, $reason, $admin, function (ServiceBooking $booking) use ($admin) {
            if ($booking->state === ServiceBooking::CANCELLED) {
                throw new BookingException('was_cancelled');
            }

            self::mayCancel($booking) || throw new BookingException('state');
            Bookings::close($booking, 'admin', (string) $admin->getKey(), 'admin');
        });
    }

    /** The buyer chooses again, also the same provider; it is no mark against the one that had it. @throws BookingException */
    public static function open(string $number, string $reason, User $admin): ServiceBooking
    {
        return self::act($number, BoardNote::OPEN, $reason, $admin, function (ServiceBooking $booking) use ($admin) {
            self::mayOpen($booking) || throw new BookingException('state');

            if ($booking->state === ServiceBooking::LAPSED) {
                // It was over, also for the provider's books: only the choosing begins again.
                $booking->forceFill(['closed_at' => null, 'closed_by' => null, 'close_reason' => null, 'confirmed_at' => null]);
            }

            Bookings::back($booking, Bookings::openAsk($booking), BookingAsk::LEFT, 'admin_opened', null, 'admin', $admin, null, tell: false);
        });
    }

    /** So many minutes more to answer, and always before the slot begins. @throws BookingException */
    public static function prolong(string $number, int $minutes, string $reason, User $admin): ServiceBooking
    {
        return self::act($number, BoardNote::PROLONG, $reason, $admin, function (ServiceBooking $booking) use ($minutes, $admin) {
            self::mayProlong($booking) || throw new BookingException('state');
            $until = CarbonImmutable::instance($booking->answer_by)->max(now())->addMinutes($minutes)->min(self::last($booking));
            $booking->forceFill(['answer_by' => $until])->save();
            Bookings::openAsk($booking)?->forceFill(['answer_by' => $until])->save();
            Bookings::step($booking, 'admin_prolonged', 'admin', null, (string) $admin->getKey());
        }, ['minutes' => $minutes]);
    }

    /** For HisabDali only. */
    public static function note(ServiceBooking $booking, string $body, User $admin): BoardNote
    {
        return DB::transaction(function () use ($booking, $body, $admin) {
            $note = self::write($booking, BoardNote::NOTE, $body, $admin, null);
            self::audit($booking, BoardNote::NOTE);

            return $note;
        });
    }

    /** The address and the numbers are opened, for a reason; every time stands in the audit log. */
    public static function look(ServiceBooking $booking, string $reason, User $admin): void
    {
        DB::transaction(function () use ($booking, $reason, $admin) {
            self::write($booking, BoardNote::LOOK, $reason, $admin, null);
            self::audit($booking, BoardNote::LOOK, ['reason' => BookingWords::covered($reason)]);
        });
    }

    /** What HisabDali did with this booking and told both, the newest first; for a provider only what was about it. @return Collection<int, BoardNote> */
    public static function told(ServiceBooking $booking, ?string $businessId = null): Collection
    {
        return BoardNote::query()->where('service_booking_id', $booking->getKey())->whereIn('kind', BoardNote::TOLD)->where('body', '!=', '')
            ->when($businessId !== null, fn ($q) => $q->where('business_id', $businessId))->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get();
    }

    /** M01.05: words may name the person, so they go with the account; what was done and when stays. */
    public static function forget(string $userId): void
    {
        BoardNote::query()->whereIn('service_booking_id', ServiceBooking::query()->where('user_id', $userId)->select('id'))->update(['body' => '']);
    }

    // -------------------------------------------------------------- inside

    /** @param callable(ServiceBooking): void $do @param array<string, mixed> $meta */
    private static function act(string $number, string $kind, string $reason, User $admin, callable $do, array $meta = []): ServiceBooking
    {
        $id = (string) ServiceBooking::query()->where('number', $number)->select('id')->firstOrFail()->getKey();
        // What is due by the clock comes first: nobody gets more time for an answer that is already too late.
        Bookings::settle($id);

        return DB::transaction(function () use ($id, $kind, $reason, $admin, $do, $meta) {
            $booking = Bookings::lock($id);
            // Whoever had it before the step hears of it; one that only waits for the buyer to choose has nobody.
            $business = in_array($booking->state, [ServiceBooking::PICK, ServiceBooking::LAPSED], true) || $booking->business_id === null ? null : (string) $booking->business_id;
            $from = $booking->state;
            $do($booking);
            $note = self::write($booking, $kind, $reason, $admin, $business);
            self::audit($booking, $kind, ['reason' => BookingWords::covered($reason), 'from' => $from] + $meta);

            DB::afterCommit(function () use ($booking, $kind, $reason, $business, $note) {
                $fill = ['reason' => $reason];
                BookingNotices::buyer($booking, 'service_board.notice.buyer.'.$kind, (string) $note->getKey(), $fill);
                $kind === BoardNote::OPEN && ServiceSmsSender::buyer($booking, 'pick', (string) $note->getKey(), 'service_board.sms.open');
                $business === null || BookingNotices::provider($booking, 'service_board.notice.provider.'.$kind, $business, (string) $note->getKey(), $fill);
            });

            return $booking;
        });
    }

    private static function write(ServiceBooking $booking, string $kind, string $body, User $admin, ?string $businessId): BoardNote
    {
        $note = new BoardNote;
        $note->forceFill(['service_booking_id' => $booking->getKey(), 'kind' => $kind, 'body' => $body, 'business_id' => $businessId, 'admin_id' => $admin->getKey(), 'created_at' => now()])->save();

        return $note;
    }

    /** With the number of the booking; never a name, an address or a mobile. @param array<string, mixed> $meta */
    private static function audit(ServiceBooking $booking, string $kind, array $meta = []): void
    {
        Audit::record('platform.service_booking.'.$kind, $booking, summary: __('service_board.audit.'.$kind, ['number' => $booking->number, 'minutes' => Display::number((int) ($meta['minutes'] ?? 0))], 'bn'), meta: $meta, business: false);
    }

    /** The last minute to answer. */
    private static function last(ServiceBooking $booking): CarbonImmutable
    {
        return CarbonImmutable::instance($booking->starts_at)->subMinute();
    }
}
