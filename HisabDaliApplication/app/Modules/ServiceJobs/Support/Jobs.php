<?php

namespace App\Modules\ServiceJobs\Support;

use App\Models\User;
use App\Modules\ServiceBills\Support\Bills;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceBookings\Support\ServiceSmsSender;
use App\Modules\ServiceJobs\Models\JobCode;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceRatings\Support\Marks;
use App\Modules\ServiceWarranty\Support\Goods;
use App\Modules\ServiceWarranty\Support\Visits;
use App\Support\Audit\Audit;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M81.06 The job itself, after the provider said yes: on the way, begun (with
 * the buyer's code), done (with the second code), and the ways out: nobody
 * came, nobody at home, nobody wrote anything.
 *
 * The state of the booking moves here and in Bookings, always under the lock
 * of the booking (Bookings::lockAsked). The same button pressed twice does
 * the thing once. A page paused by an admin does not stop a job that was
 * agreed on. Notices, SMS and the provider's books (M81.11) go after the
 * commit; the bill (M81.09) is made inside. Added by hand (batch 23).
 */
final class Jobs
{
    /** Why the provider left again: words in lang service_job.absent. */
    public const ABSENT = ['no_answer', 'nobody_home', 'wrong_place', 'sent_away', 'other'];

    /** "রওনা দিলাম" @throws JobException|BookingException */
    public static function depart(string $businessId, string $number, User $by): ServiceBooking
    {
        return DB::transaction(function () use ($businessId, $number, $by) {
            [$booking, $ask] = Bookings::lockAsked($businessId, $number, [ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY], before: false);

            if ($booking->state === ServiceBooking::ON_THE_WAY) {
                return $booking;
            }

            self::mayDepart($booking) || throw new JobException('early', ['time' => BookingWords::time(self::departsFrom($booking))]);
            $booking->forceFill(['state' => ServiceBooking::ON_THE_WAY, 'on_the_way_at' => now(), 'reminded_at' => null])->save();
            JobCodes::needed($booking, JobCode::START) && JobCodes::make($booking, JobCode::START);
            Bookings::step($booking, 'on_the_way', 'provider', $booking->provider_name, (string) $by->getKey());
            Bookings::audit($booking, 'on_the_way', $businessId);
            self::tellBuyer($booking, $ask, 'on_the_way', 'on_the_way');

            return $booking;
        });
    }

    /** "কাজ শুরু" @param array{code?: ?string, why?: ?string, words?: ?string} $proof the buyer's code, or why there is none (JobCodes::WITHOUT) @throws JobException|BookingException */
    public static function start(string $businessId, string $number, User $by, array $proof = []): ServiceBooking
    {
        JobCodes::check($businessId, $number, JobCode::START, $proof);

        return DB::transaction(function () use ($businessId, $number, $by, $proof) {
            [$booking, $ask] = Bookings::lockAsked($businessId, $number, ServiceBooking::GOING_ON, before: false);

            if ($booking->state === ServiceBooking::STARTED) {
                return $booking;
            }

            self::mayStart($booking) || throw new JobException('start_early');
            // M81.13 (batch 24): a house move does not begin without the list of goods both agreed on.
            Goods::mustBeAgreed($booking);
            $why = JobCodes::close($booking, JobCode::START, $proof, $by);
            Goods::begun($booking, $why === null);
            $booking->forceFill(['state' => ServiceBooking::STARTED, 'started_at' => now(), 'reminded_at' => null])->save();
            $action = $why === null ? 'started' : 'started_no_code';
            Bookings::step($booking, $action, 'provider', $booking->provider_name, (string) $by->getKey());
            Bookings::audit($booking, $action, $businessId, $why === null ? [] : ['reason' => $why]);
            self::tellBuyer($booking, $ask, $action, 'started', $why);
            Bookings::books('started', $booking);

            return $booking;
        });
    }

    /** "কাজ শেষ": the bill is made at the same moment. @param array{code?: ?string, why?: ?string, words?: ?string} $proof @throws JobException|BookingException */
    public static function finish(string $businessId, string $number, User $by, array $proof = []): ServiceBooking
    {
        JobCodes::check($businessId, $number, JobCode::FINISH, $proof);

        return DB::transaction(function () use ($businessId, $number, $by, $proof) {
            $booking = Bookings::lock(Bookings::asked($businessId, $number));

            if ($booking->state === ServiceBooking::DONE && (string) $booking->business_id === $businessId) {
                return $booking;
            }

            [$booking, $ask] = Bookings::lockAsked($businessId, $number, ServiceBooking::STARTED, before: false);
            $why = JobCodes::close($booking, JobCode::FINISH, $proof, $by);
            // Nobody answered it: it is not part of the bill, and nobody can say yes any more.
            Quotes::lapse($booking);
            $booking->forceFill(['state' => ServiceBooking::DONE, 'done_at' => now(), 'result' => self::result($booking), 'reminded_at' => null])->save();
            $ask->forceFill(['result' => BookingAsk::DONE])->save();
            Visits::isFree($booking) || Provider::query()->whereKey($booking->service_provider_id)->increment('jobs_done');
            $action = $why === null ? 'done' : 'done_no_code';
            Bookings::step($booking, $action, 'provider', $booking->provider_name, (string) $by->getKey());
            Bookings::audit($booking, $action, $businessId, ['result' => $booking->result] + ($why === null ? [] : ['reason' => $why]));
            self::tellBuyer($booking, $ask, $action, 'done', $why);
            Bookings::books('done', $booking);
            Bills::make($booking);

            return $booking;
        });
    }

    /** The buyer: nobody came. The booking stays, for another day or somebody else. @throws JobException|BookingException */
    public static function noShow(User $user, string $number): ServiceBooking
    {
        return DB::transaction(function () use ($user, $number) {
            $booking = Bookings::lock(Bookings::own($user, $number));
            $ask = Bookings::openAsk($booking);

            if ($booking->state === ServiceBooking::PICK) {
                return $booking;
            }

            Bookings::must($booking, [ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY], before: false);
            self::maySayNoShow($booking) || throw new JobException($booking->state === ServiceBooking::ON_THE_WAY ? 'on_the_way_now' : 'no_show_early', ['time' => BookingWords::time(self::noShowFrom($booking))]);
            $business = (string) $booking->business_id;
            Bookings::back($booking, $ask, BookingAsk::NO_SHOW, 'no_show', null, 'buyer', $user, null, tell: false);
            Marks::noShow($booking, $ask);
            Audit::record('commerce.service.booking.no_show', $booking, summary: __('service_booking.audit.no_show', ['number' => $booking->number, 'service' => (string) (((array) $booking->service_name)['bn'] ?? '')], 'bn'), business: false);
            DB::afterCommit(fn () => BookingNotices::provider($booking, 'service_job.notice.provider.no_show', $business, (string) $ask?->getKey()));

            return $booking;
        });
    }

    /** The provider stood at the door and found nobody: the booking ends. The visit is not charged; it is counted (M81.12, ServiceRatings\Support\Marks). @throws JobException|BookingException */
    public static function absent(string $businessId, string $number, User $by, string $why): ServiceBooking
    {
        in_array($why, self::ABSENT, true) || throw new JobException('reason', field: 'why');

        return DB::transaction(function () use ($businessId, $number, $by, $why) {
            [$booking, $ask] = Bookings::lockAsked($businessId, $number, ServiceBooking::ON_THE_WAY, before: false);
            self::maySayAbsent($booking) || throw new JobException('absent_early', ['time' => BookingWords::time($booking->starts_at)]);
            self::over($booking, $ask, ServiceBooking::CANCELLED, 'provider', 'absent', $why, $by);
            Marks::absent($booking, $ask);
            Bookings::step($booking, 'absent', 'provider', $booking->provider_name, (string) $by->getKey());
            Bookings::audit($booking, 'absent', $businessId, ['reason' => $why]);
            DB::afterCommit(fn () => BookingNotices::buyer($booking, 'service_job.notice.buyer.absent', (string) $booking->getKey(), ['why' => fn () => (string) __('service_job.absent.'.$why)]));

            return $booking;
        });
    }

    // -------------------------------------------------------------- by the clock

    /** Confirmed or on the way, over for days, both were reminded, and nobody wrote anything. */
    public static function untouched(): Builder
    {
        return self::forgotten()->where('ends_at', '<=', now()->subDays((int) BookingRules::get('close_days')))->where('reminded_at', '<=', now()->subDay());
    }

    /** Closed by the system. False when it is not so (any more). */
    public static function expire(string $id): bool
    {
        if (! self::untouched()->whereKey($id)->exists()) {
            return false;
        }

        return DB::transaction(function () use ($id) {
            $booking = Bookings::lock($id);

            if (! self::untouched()->whereKey($id)->exists()) {
                return false;
            }

            $ask = Bookings::openAsk($booking);
            $business = $booking->business_id === null ? null : (string) $booking->business_id;
            self::over($booking, $ask, ServiceBooking::LAPSED, 'system', 'untouched', 'untouched', null);
            Bookings::step($booking, 'untouched', 'system');
            DB::afterCommit(function () use ($booking, $business) {
                BookingNotices::buyer($booking, 'service_job.notice.buyer.untouched', (string) $booking->getKey());
                BookingNotices::provider($booking, 'service_job.notice.provider.untouched', $business, (string) $booking->getKey());
            });

            return true;
        });
    }

    /** Nobody touched it some hours after its time: once. Begun and not finished: every day, some hours after the slot's end at the earliest. */
    public static function toRemind(): Builder
    {
        $end = now()->subHours((int) BookingRules::get('remind_hours'));

        return ServiceBooking::query()->where('ends_at', '<=', $end)->where(fn (Builder $q) => $q
            ->where(fn (Builder $w) => $w->whereIn('state', [ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY])->whereNull('reminded_at'))
            ->orWhere(fn (Builder $w) => $w->where('state', ServiceBooking::STARTED)->where('started_at', '<=', $end)->where(fn (Builder $r) => $r->whereNull('reminded_at')->orWhere('reminded_at', '<=', now()->subDay()))));
    }

    public static function remind(string $id): bool
    {
        return DB::transaction(function () use ($id) {
            $booking = Bookings::lock($id);

            if (! self::toRemind()->whereKey($id)->exists()) {
                return false;
            }

            $booking->forceFill(['reminded_at' => now()])->save();
            $begun = $booking->state === ServiceBooking::STARTED;
            $dedupe = $booking->getKey().'.'.now('Asia/Dhaka')->toDateString();
            DB::afterCommit(function () use ($booking, $begun, $dedupe) {
                BookingNotices::provider($booking, 'service_job.notice.provider.'.($begun ? 'remind_finish' : 'remind'), (string) $booking->business_id, $dedupe);
                // Somebody whose flat is painted for a week needs no word about it every evening.
                $begun || BookingNotices::buyer($booking, 'service_job.notice.buyer.remind', $dedupe);
            });

            return true;
        });
    }

    // -------------------------------------------------------------- what may be pressed now

    public static function departsFrom(ServiceBooking $booking): CarbonInterface
    {
        return $booking->starts_at->copy()->subHours((int) BookingRules::get('depart_hours'));
    }

    public static function mayDepart(ServiceBooking $booking): bool
    {
        return $booking->state === ServiceBooking::CONFIRMED && self::departsFrom($booking)->isPast();
    }

    /** On the way, or it is nearly time: somebody who forgot the first button still can begin. */
    public static function mayStart(ServiceBooking $booking): bool
    {
        return $booking->state === ServiceBooking::ON_THE_WAY || ($booking->state === ServiceBooking::CONFIRMED && $booking->starts_at->copy()->subMinutes((int) BookingRules::get('code_minutes'))->isPast());
    }

    /** From when the buyer may say that nobody came: some time after the slot began; when the provider wrote "on my way", not before the slot is over. */
    public static function noShowFrom(ServiceBooking $booking): CarbonInterface
    {
        $from = $booking->starts_at->copy()->addMinutes((int) BookingRules::get('no_show_minutes'));

        return $booking->state === ServiceBooking::ON_THE_WAY && $booking->ends_at->gt($from) ? $booking->ends_at : $from;
    }

    public static function maySayNoShow(ServiceBooking $booking): bool
    {
        return in_array($booking->state, [ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY], true) && self::noShowFrom($booking)->isPast();
    }

    public static function maySayAbsent(ServiceBooking $booking): bool
    {
        return $booking->state === ServiceBooking::ON_THE_WAY && $booking->starts_at->isPast();
    }

    /** What it will be when it is finished now: work, or visit_only (came and looked, no quote was approved). */
    public static function result(ServiceBooking $booking): string
    {
        return $booking->price_type === 'visit_quote' && ! Visits::isFree($booking) && ! Quotes::hasApproved($booking) ? 'visit_only' : 'work';
    }

    // -------------------------------------------------------------- inside

    private static function forgotten(): Builder
    {
        return ServiceBooking::query()->whereIn('state', [ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY]);
    }

    /** It ends without the work: nobody asked goes on with it. */
    private static function over(ServiceBooking $booking, ?BookingAsk $ask, string $state, string $side, string $reason, string $askReason, ?User $by): void
    {
        $ask?->forceFill(['result' => BookingAsk::LEFT, 'reason' => $askReason])->save();
        $booking->forceFill(['state' => $state, 'answer_by' => null, 'closed_at' => now(), 'closed_by' => $side, 'close_reason' => $reason])->save();
        JobCodes::drop($booking);
        Bookings::books('cancelled', $booking);
    }

    /** @param string|null $why the code was not there: the buyer reads why */
    private static function tellBuyer(ServiceBooking $booking, BookingAsk $ask, string $notice, string $sms, ?string $why = null): void
    {
        // By the asking, not the booking: the second provider of one booking is on the way too.
        $once = (string) $ask->getKey();
        $fill = $why === null ? [] : ['why' => fn () => (string) __('service_job.without.'.$why)];
        DB::afterCommit(function () use ($booking, $notice, $sms, $fill, $once) {
            BookingNotices::buyer($booking, 'service_job.notice.buyer.'.$notice, $once, $fill);
            ServiceSmsSender::buyer($booking, $sms, $once, 'service_job.sms.'.$sms, $fill);
        });
    }
}
