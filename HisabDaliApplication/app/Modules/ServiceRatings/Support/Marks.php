<?php

namespace App\Modules\ServiceRatings\Support;

use App\Models\User;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceRatings\Models\ServiceMark;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M81.12 Jobs that somebody let fall, one mark for each asking: the only
 * place that writes them. Called by the steps of a booking (Bookings, Jobs,
 * Cancels) inside their transaction, which holds the booking.
 *
 *  - the provider: did not come (counts double), or called off after its
 *    yes. Not when the buyer had asked for it (unless the buyer says that
 *    this is not so), and not what an admin did;
 *  - the buyer: nobody was at home, or a late cancel;
 *  - each can object once; an admin takes it away with a reason, or it
 *    stays. Never any money.
 *
 * What follows for the provider: Standing. Added by hand (batch 24).
 */
final class Marks
{
    /** The reason of calling off that does not count by itself (BookingRules::CALL_OFF). */
    public const BUYER_ASKED = 'buyer_asked';

    // -------------------------------------------------------------- the steps of a booking

    public static function calledOff(ServiceBooking $booking, BookingAsk $ask, string $reason): void
    {
        self::make($booking, $ask, ServiceMark::PROVIDER, ServiceMark::CALLED_OFF, 1, $reason === self::BUYER_ASKED ? ServiceMark::EXCUSED : ServiceMark::COUNTED);
    }

    public static function noShow(ServiceBooking $booking, ?BookingAsk $ask): void
    {
        self::make($booking, $ask, ServiceMark::PROVIDER, ServiceMark::NO_SHOW, 2);
    }

    /** The provider stood at the door. */
    public static function absent(ServiceBooking $booking, BookingAsk $ask): void
    {
        self::make($booking, $ask, ServiceMark::BUYER, ServiceMark::ABSENT);
    }

    /** The buyer cancelled after the free time (Cancels::isLate). */
    public static function lateCancel(ServiceBooking $booking, ?BookingAsk $ask): void
    {
        self::make($booking, $ask, ServiceMark::BUYER, ServiceMark::LATE_CANCEL);
    }

    // -------------------------------------------------------------- what stands there

    /** What counts against a provider in the month of this moment (Dhaka): a call-off once, not coming twice. */
    public static function used(string $providerId, ?Carbon $at = null): int
    {
        [$from, $to] = self::month($at ?? now());

        return (int) ServiceMark::query()->where('service_provider_id', $providerId)->where('side', ServiceMark::PROVIDER)->where('state', ServiceMark::COUNTED)->where('created_at', '>=', $from)->where('created_at', '<', $to)->sum('weight');
    }

    /** How often a buyer was not at home or cancelled late in the last buyer_marks_days. @return array{absent: int, late: int, often: bool} often = enough for the word to providers and to the buyer */
    public static function ofBuyer(?string $userId): array
    {
        $have = $userId === null ? collect() : ServiceMark::query()->where('user_id', $userId)->where('side', ServiceMark::BUYER)->where('state', ServiceMark::COUNTED)->where('created_at', '>=', now()->subDays((int) ServiceSettings::get('buyer_marks_days')))
            ->groupBy('kind')->selectRaw('kind, count(*) as n')->toBase()->pluck('n', 'kind');
        $out = ['absent' => (int) ($have[ServiceMark::ABSENT] ?? 0), 'late' => (int) ($have[ServiceMark::LATE_CANCEL] ?? 0)];

        return $out + ['often' => array_sum($out) >= max(1, (int) ServiceSettings::get('buyer_marks_max'))];
    }

    /** "আগে ৩ বার বাসায় পাওয়া যায়নি, ১ বার দেরিতে বাতিল করেছেন" @param array{absent: int, late: int} $marks */
    public static function words(array $marks): string
    {
        return implode(', ', array_filter(array_map(fn (string $k) => $marks[$k] > 0 ? (string) __('service_rating.marks.buyer_'.$k, ['count' => Display::number($marks[$k])]) : null, ['absent', 'late'])));
    }

    public static function mayObject(ServiceMark $mark): bool
    {
        return $mark->counts() && $mark->objected_at === null && $mark->decided_at === null && $mark->created_at->copy()->addDays((int) RatingRules::get('object_days'))->isFuture();
    }

    /** The provider says that this buyer had asked for it: the buyer can say that it is not so, for some days. */
    public static function mayDeny(ServiceMark $mark): bool
    {
        return $mark->side === ServiceMark::PROVIDER && $mark->state === ServiceMark::EXCUSED && $mark->created_at->copy()->addDays((int) RatingRules::get('deny_days'))->isFuture();
    }

    // -------------------------------------------------------------- objecting and deciding

    /** @throws RatingException */
    public static function object(ServiceMark $mark, string $words, User $by): ServiceMark
    {
        return self::move($mark, function (ServiceMark $row) use ($words, $by) {
            self::mayObject($row) || throw new RatingException($row->objected_at !== null ? 'objected' : 'object_late', ['days' => Display::number((int) RatingRules::get('object_days'))], 'objection');
            $row->forceFill(['objection' => $words, 'objected_by' => $by->getKey(), 'objected_at' => now()])->save();
            self::audit($row, 'objected');
            DB::afterCommit(fn () => RatingNotices::support('objection', $row->getKey(), ['number' => (string) $row->booking?->number], route('admin.service_ratings.index', ['status' => 'objections'], absolute: false)));
        });
    }

    /** The buyer: "I did not ask for that". From now on it counts. @throws RatingException */
    public static function deny(ServiceBooking $booking, User $by): ServiceMark
    {
        $mark = ServiceMark::query()->where('service_booking_id', $booking->getKey())->where('user_id', $by->getKey())->where('side', ServiceMark::PROVIDER)->where('state', ServiceMark::EXCUSED)->orderByDesc('created_at')->first() ?? throw new RatingException('deny_late');

        return self::move($mark, function (ServiceMark $row) {
            self::mayDeny($row) || throw new RatingException('deny_late');
            $row->forceFill(['state' => ServiceMark::COUNTED, 'denied_at' => now()])->save();
            self::audit($row, 'denied');
            Standing::count($row);
            DB::afterCommit(fn () => RatingNotices::denied($row));
        });
    }

    /** An admin: it does not count any more, and what followed from it ends. @throws RatingException */
    public static function takeAway(ServiceMark $mark, string $note, User $admin): ServiceMark
    {
        return self::move($mark, function (ServiceMark $row) use ($note, $admin) {
            $row->state === ServiceMark::TAKEN && throw new RatingException('mark_taken', [], 'note');
            self::notOwn($row, $admin);
            $row->forceFill(['state' => ServiceMark::TAKEN, 'decision_note' => $note, 'decided_by' => $admin->getKey(), 'decided_at' => now()])->save();
            self::audit($row, 'taken');
            Standing::uncount($row, $admin, $note);
            DB::afterCommit(fn () => RatingNotices::decided($row));
        });
    }

    /** An admin looked at the objection, and it stays. @throws RatingException */
    public static function keep(ServiceMark $mark, string $note, User $admin): ServiceMark
    {
        return self::move($mark, function (ServiceMark $row) use ($note, $admin) {
            ($row->objected_at === null || $row->decided_at !== null || ! $row->counts()) && throw new RatingException('not_objected', [], 'note');
            self::notOwn($row, $admin);
            $row->forceFill(['decision_note' => $note, 'decided_by' => $admin->getKey(), 'decided_at' => now()])->save();
            self::audit($row, 'kept');
            DB::afterCommit(fn () => RatingNotices::decided($row));
        });
    }

    /** M01.05: what counted against a buyer goes with the account; what counts against a provider stays, without them. */
    public static function forget(string $userId): void
    {
        ServiceMark::query()->where('user_id', $userId)->where('side', ServiceMark::BUYER)->delete();
        ServiceMark::query()->where('user_id', $userId)->update(['user_id' => null]);
    }

    /** First moment of the month in Dhaka, and of the next one. @return array{0: Carbon, 1: Carbon} */
    public static function month(\DateTimeInterface $at): array
    {
        $from = Carbon::instance($at)->setTimezone('Asia/Dhaka')->startOfMonth();

        return [$from->copy()->utc(), $from->copy()->addMonthNoOverflow()->utc()];
    }

    // -------------------------------------------------------------- inside

    private static function make(ServiceBooking $booking, ?BookingAsk $ask, string $side, string $kind, int $weight = 1, string $state = ServiceMark::COUNTED): void
    {
        if ($ask === null || $ask->service_provider_id === null || ($side === ServiceMark::BUYER && $booking->user_id === null) || Ratings::isFree($booking)) {
            return;
        }

        $provider = $side === ServiceMark::PROVIDER ? Ratings::lockProvider((string) $ask->service_provider_id) : null;

        if (ServiceMark::query()->where('service_booking_ask_id', $ask->getKey())->exists()) {
            return;
        }

        $row = new ServiceMark;
        $row->forceFill(['service_booking_ask_id' => $ask->getKey(), 'service_booking_id' => $booking->getKey(), 'side' => $side, 'kind' => $kind, 'weight' => $weight, 'state' => $state,
            'service_provider_id' => $ask->service_provider_id, 'business_id' => $ask->business_id, 'user_id' => $booking->user_id, 'created_at' => now()])->save();

        if ($provider !== null) {
            $row->counts() && Standing::count($row);

            return;
        }

        $marks = self::ofBuyer((string) $booking->user_id);
        $marks['often'] && DB::afterCommit(fn () => RatingNotices::buyerOften($row, $marks));
    }

    /** @param callable(ServiceMark): void $do */
    private static function move(ServiceMark $mark, callable $do): ServiceMark
    {
        return DB::transaction(function () use ($mark, $do) {
            // As everywhere: the booking, then the provider's row.
            Bookings::lock((string) $mark->service_booking_id);
            $mark->service_provider_id !== null && Ratings::lockProvider((string) $mark->service_provider_id);
            $row = ServiceMark::query()->whereKey($mark->getKey())->lockForUpdate()->firstOrFail();
            $do($row);

            return $row;
        });
    }

    /** An admin does not decide about a business they belong to, nor about themselves. */
    private static function notOwn(ServiceMark $row, User $admin): void
    {
        ((string) $row->user_id === (string) $admin->getKey() || RatingDesk::belongs($row->business_id, (string) $admin->getKey())) && throw new RatingException('own_business_admin', [], 'note');
    }

    /** With the number of the booking and the kind; never a name. */
    private static function audit(ServiceMark $row, string $what): void
    {
        Audit::record('commerce.service.mark.'.$what, $row, summary: __('service_rating.audit.mark_'.$what, ['number' => $row->booking?->number, 'kind' => __('service_rating.marks.kinds.'.$row->kind, [], 'bn')], 'bn'),
            business: $row->side === ServiceMark::PROVIDER && $row->business_id !== null ? (string) $row->business_id : false);
    }
}
