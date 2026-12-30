<?php

namespace App\Modules\ServiceWarranty\Support;

use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServiceBookings\Support\ServiceNumbers;
use App\Modules\ServiceBookings\Support\ServiceSmsSender;
use App\Modules\ServiceCatalog\Support\ServiceTerms;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceJobs\Support\JobCodes;
use App\Modules\ServiceJobs\Support\Quotes;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceWarranty\Models\WarrantyClaim;
use App\Modules\ServiceWarranty\Models\WarrantyPhoto;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M81.13 "আবার আসুন": the only place that writes claims under a warranty and
 * makes the free visits that follow. The states stand at WarrantyClaim.
 *
 * - The buyer asks from the end of the work until the end of the warranty
 *   (Warranty::until), claims_max times for one job, one at a time.
 * - The provider has claim_hours to give a day and a slot, or to refuse with
 *   a reason. The visit is a booking of its own, confirmed at once, with the
 *   first one as its parent and terms that cost nobody anything. Every step,
 *   code and quote works as in any job.
 * - A no, no answer, or a visit that was promised and did not happen goes to
 *   HisabDali by itself, as a complaint that waits on HisabDali at once
 *   (complaint_hours). The provider can still give a day while it is open.
 *
 * Locks as in Bookings: the first booking, the provider's row, the number.
 * Notices and SMS go after the transaction. Refusals are BookingException
 * with words of lang service_warranty.errors. Added by hand (batch 24).
 */
final class Claims
{
    /** Why the buyer cannot ask now, as [word, values]; null when they can. @return array{0: string, 1: array<string, string>}|null */
    public static function whyNot(ServiceBooking $root): ?array
    {
        $until = Warranty::until($root);
        $claims = WarrantyClaim::query()->where('service_booking_id', $root->getKey())->where('state', '!=', WarrantyClaim::TAKEN_BACK);

        return match (true) {
            $until === null => ['none', []],
            $until->isPast() => ['over', ['time' => BookingWords::time($until)]],
            (clone $claims)->where('state', WarrantyClaim::ASKED)->exists() => ['waits', []],
            self::comes($root) !== null => ['visit_waits', []],
            // What HisabDali looks at now is not asked for once more.
            (clone $claims)->whereHas('complaint', fn ($q) => $q->where('state', Complaint::OPEN))->exists() => ['with_us', []],
            (clone $claims)->count() >= ($most = WarrantyRules::most()) => ['many', ['count' => Display::number($most)]],
            $root->business_id === null => ['no_provider', []],
            default => null,
        };
    }

    /** The free visit of this job that is still ahead or goes on. */
    public static function comes(ServiceBooking $root): ?ServiceBooking
    {
        return ServiceBooking::query()->where('parent_id', $root->getKey())->whereIn('state', ServiceBooking::GOING_ON)->orderByDesc('created_at')->first();
    }

    /** All of a job, the newest first. @return Collection<int, WarrantyClaim> */
    public static function of(ServiceBooking $root): Collection
    {
        return WarrantyClaim::query()->where('service_booking_id', $root->getKey())->with(['photos', 'visit', 'complaint'])->orderByDesc('no')->get();
    }

    /** What waits for an answer of this business, the most urgent first. @return Collection<int, WarrantyClaim> */
    public static function waitingFor(string $businessId): Collection
    {
        return WarrantyClaim::query()->where('business_id', $businessId)->where('state', WarrantyClaim::ASKED)->where('answer_by', '>', now())->with('booking')->orderBy('answer_by')->orderBy('id')->get();
    }

    /** The buyer: it is not right, come again. The same form_key again gives the first one back. @param list<UploadedFile> $files @throws BookingException */
    public static function ask(User $user, string $number, string $words, array $files, string $formKey): WarrantyClaim
    {
        $id = (string) Warranty::root(ServiceBooking::query()->findOrFail(Bookings::own($user, $number)))->getKey();
        $paths = BookingPhotos::store($files);
        $made = false;

        try {
            return DB::transaction(function () use ($user, $id, $words, $paths, $formKey, &$made) {
                $root = Bookings::lock($id);
                $have = WarrantyClaim::query()->where('form_key', $formKey)->first();

                if ($have !== null) {
                    return (string) $have->service_booking_id === $id ? $have : throw self::no('again');
                }
                if (($why = self::whyNot($root)) !== null) {
                    throw self::no($why[0], $why[1]);
                }

                $claim = (new WarrantyClaim)->forceFill([
                    'service_booking_id' => $id, 'no' => (int) WarrantyClaim::query()->where('service_booking_id', $id)->max('no') + 1, 'business_id' => $root->business_id, 'user_id' => $user->getKey(),
                    'state' => WarrantyClaim::ASKED, 'words' => $words, 'asked_at' => now(), 'answer_by' => now()->addHours(WarrantyRules::hours()), 'form_key' => $formKey,
                ]);
                $claim->save();

                foreach ($paths as $i => $path) {
                    (new WarrantyPhoto)->forceFill(['service_warranty_claim_id' => $claim->getKey(), 'file_path' => $path, 'position' => $i, 'created_at' => now()])->save();
                }

                $made = true;
                Bookings::step($root, 'claim_asked', 'buyer', $root->provider_name, (string) $user->getKey());
                self::audit($root, 'asked');

                if ($root->provider()->doesntExist() || $root->business()->value('status') !== 'active') {
                    // Nobody is there who could answer.
                    self::passOn($root, $claim, WarrantyClaim::GONE);
                } else {
                    DB::afterCommit(fn () => BookingNotices::provider($root, 'service_warranty.notice.provider.asked', (string) $root->business_id, (string) $claim->getKey(), ['until' => fn () => BookingWords::time($claim->answer_by)]));
                }

                return $claim;
            });
        } finally {
            $made || BookingPhotos::remove($paths);
        }
    }

    /** The buyer no longer wants it, while nobody has answered. @throws BookingException */
    public static function takeBack(User $user, string $claimId): WarrantyClaim
    {
        return self::under($claimId, function (ServiceBooking $root, WarrantyClaim $claim) use ($user) {
            (string) $root->user_id === (string) $user->getKey() || abort(404);

            if ($claim->state === WarrantyClaim::TAKEN_BACK) {
                return;
            }

            $claim->state === WarrantyClaim::ASKED || throw self::no('answered');
            $claim->forceFill(['state' => WarrantyClaim::TAKEN_BACK, 'answered_at' => now()])->save();
            Bookings::step($root, 'claim_back', 'buyer', $root->provider_name, (string) $user->getKey());
            DB::afterCommit(fn () => BookingNotices::provider($root, 'service_warranty.notice.provider.taken_back', (string) $claim->business_id, (string) $claim->getKey()));
        });
    }

    /** May this provider still give a day: it was asked, or HisabDali looks at it and nothing is decided. */
    public static function mayAccept(WarrantyClaim $claim): bool
    {
        return ($claim->state === WarrantyClaim::ASKED && $claim->answer_by->isFuture()) || (in_array($claim->state, WarrantyClaim::PASSED_ON, true) && $claim->complaint?->isOpen() === true);
    }

    /** The provider comes again, free, on that day. @return ServiceBooking the visit @throws BookingException */
    public static function accept(string $businessId, string $claimId, User $by, string $day, string $slot): ServiceBooking
    {
        self::late($claimId);
        $visit = null;
        self::under($claimId, function (ServiceBooking $root, WarrantyClaim $claim) use ($businessId, $by, $day, $slot, &$visit) {
            (string) $claim->business_id === $businessId || abort(404);

            if ($claim->state === WarrantyClaim::VISIT) {
                // The button was pressed twice.
                $visit = $claim->visit;

                return;
            }

            self::mayAccept($claim) && $root->user_id !== null && self::comes($root) === null || throw self::no('state');
            $provider = Bookings::lockProvider(Provider::query()->whereKey($root->service_provider_id)->where('business_id', $businessId));
            self::mustFit($provider, $day, $slot);
            $visit = self::visit($root, $claim, $day, $slot, $by);
            $complaint = $claim->complaint;
            $claim->forceFill(['state' => WarrantyClaim::VISIT, 'answered_at' => now(), 'answered_by' => $by->getKey(), 'visit_booking_id' => $visit->getKey()])->save();
            $when = fn () => BookingWords::when($visit->day, $visit->slot);
            Bookings::step($root, 'claim_visit', 'provider', $root->provider_name, (string) $by->getKey());
            self::audit($root, 'accepted', ['visit' => $visit->number], $businessId);

            if ($complaint?->isOpen()) {
                Complaints::write($complaint, Complaint::SELLER, (string) __('service_warranty.to_complaint.visit', ['when' => BookingWords::in('bn', $when), 'number' => $visit->number], 'bn'), [], (string) $by->getKey());
            }

            DB::afterCommit(function () use ($visit, $claim) {
                BookingNotices::buyer($visit, 'service_warranty.notice.buyer.visit', (string) $claim->getKey().$visit->number);
                ServiceSmsSender::buyer($visit, 'confirmed', (string) $visit->getKey());
            });
        });

        return $visit;
    }

    /** The provider says no, with a reason of the short list and words: HisabDali looks at it. @throws BookingException */
    public static function refuse(string $businessId, string $claimId, User $by, string $reason, string $words): WarrantyClaim
    {
        in_array($reason, WarrantyRules::REFUSE, true) || throw self::no('again');
        self::late($claimId);

        return self::under($claimId, function (ServiceBooking $root, WarrantyClaim $claim) use ($businessId, $by, $reason, $words) {
            (string) $claim->business_id === $businessId || abort(404);

            if ($claim->state === WarrantyClaim::REFUSED) {
                return;
            }

            $claim->state === WarrantyClaim::ASKED || throw self::no('state');
            $claim->forceFill(['answered_at' => now(), 'answered_by' => $by->getKey(), 'reason' => $reason, 'reason_words' => mb_substr($words, 0, 300)]);
            Bookings::step($root, 'claim_refused', 'provider', $root->provider_name, (string) $by->getKey());
            self::audit($root, 'refused', ['reason' => $reason], $businessId);
            self::passOn($root, $claim, WarrantyClaim::REFUSED);
        });
    }

    /**
     * Called by Bookings::back() for a free visit, in its transaction and with the visit locked: the provider called it off, did not come, or is gone.
     * Nobody else can be picked for it, so it ends, and HisabDali looks at the claim. A visit of a yearly contract ends here in the same way, without a claim.
     */
    public static function fellThrough(ServiceBooking $visit, ?BookingAsk $ask, string $result, string $action, ?string $reason, string $side, ?User $by, ?string $auditFor): ServiceBooking
    {
        $ask?->forceFill(['result' => $result, 'reason' => $reason] + ($by === null || $side !== 'provider' ? [] : ['answered_at' => now(), 'answered_by' => $by->getKey()]))->save();
        // "system": the words for "nobody was at home" and "the buyer cancelled" are not true here.
        $visit->forceFill(['state' => ServiceBooking::CANCELLED, 'answer_by' => null, 'closed_at' => now(), 'closed_by' => 'system', 'close_reason' => $visit->parent_id === null ? 'contract' : 'warranty', 'reminded_at' => null])->save();
        JobCodes::drop($visit);
        Quotes::lapse($visit, all: true);
        Bookings::books('cancelled', $visit);
        Bookings::step($visit, $action, $side, $visit->provider_name, $by === null ? null : (string) $by->getKey());
        $auditFor === null || Bookings::audit($visit, $action, $auditFor, ['reason' => $reason]);

        if ($visit->parent_id === null) {
            // M81.16 (batch 48): a visit of a yearly contract; ContractVisits::follow makes it due again and tells the buyer.
            return $visit;
        }

        $root = Bookings::lock((string) $visit->parent_id);
        $claim = WarrantyClaim::query()->where('visit_booking_id', $visit->getKey())->where('state', WarrantyClaim::VISIT)->lockForUpdate()->first();
        $why = $action === 'no_show' ? __('service_warranty.to_complaint.no_show', [], 'bn') : ($reason === null ? '' : __('service_booking.reasons.'.$reason, [], 'bn'));
        $claim === null || self::passOn($root, $claim, WarrantyClaim::CALLED_OFF, (string) $why);

        return $visit;
    }

    // -------------------------------------------------------------- the clock

    /** No answer in time. False when it is not so. */
    public static function late(string $claimId): bool
    {
        $due = fn () => WarrantyClaim::query()->whereKey($claimId)->where('state', WarrantyClaim::ASKED)->where('answer_by', '<=', now())->exists();

        if (! $due()) {
            return false;
        }

        $done = false;
        self::under($claimId, function (ServiceBooking $root, WarrantyClaim $claim) use ($due, &$done) {
            if ($done = $due()) {
                Bookings::step($root, 'claim_late', 'system', $root->provider_name);
                self::passOn($root, $claim, WarrantyClaim::LATE);
            }
        });

        return $done;
    }

    /** What is due on this job, before somebody looks at it. */
    public static function settle(ServiceBooking $root): void
    {
        WarrantyClaim::query()->where('service_booking_id', $root->getKey())->where('state', WarrantyClaim::ASKED)->where('answer_by', '<=', now())->pluck('id')->each(fn ($id) => self::late((string) $id));
    }

    /** The job, every few minutes. @return array{late: int} */
    public static function run(): array
    {
        $done = 0;

        foreach (WarrantyClaim::query()->where('state', WarrantyClaim::ASKED)->where('answer_by', '<=', now())->orderBy('answer_by')->limit(WarrantyRules::get('batch'))->pluck('id') as $id) {
            try {
                $done += self::late((string) $id) ? 1 : 0;
            } catch (Throwable $e) {
                Log::warning('service_warranty.job failed', ['claim' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return ['late' => $done];
    }

    /** M01.05 The buyer's account is deleted, called by Bookings::forget: what waits ends, words and pictures go. @param Builder|\Illuminate\Database\Eloquent\Builder $bookings a query for their ids */
    public static function forget(Builder|\Illuminate\Database\Eloquent\Builder $bookings): void
    {
        $claims = fn () => WarrantyClaim::query()->whereIn('service_booking_id', $bookings);
        $claims()->where('state', WarrantyClaim::ASKED)->update(['state' => WarrantyClaim::TAKEN_BACK, 'answered_at' => now()]);
        $photos = WarrantyPhoto::query()->whereIn('service_warranty_claim_id', $claims()->select('id'));
        $paths = (clone $photos)->pluck('file_path')->all();
        $photos->delete();
        $claims()->update(['words' => '', 'user_id' => null]);
        DB::afterCommit(fn () => BookingPhotos::remove($paths));
    }

    // -------------------------------------------------------------- inside

    /** The day and the slot of a free visit; the provider's row is locked. @throws BookingException */
    private static function mustFit(Provider $provider, string $day, string $slot): void
    {
        if (! Availability::inWindow($day) || ! in_array($slot, Slots::all(), true)) {
            throw self::no('time', field: 'day');
        }

        $starts = Slots::starts($day, $slot);

        if ($starts->lt(now()->addMinutes(WarrantyRules::get('soonest_minutes')))) {
            throw self::no('too_soon', field: 'day');
        }
        if ($day > now('Asia/Dhaka')->addDays($days = WarrantyRules::get('visit_within_days'))->toDateString()) {
            throw self::no('too_far', ['days' => Display::number($days)], 'day');
        }
        if (! Availability::hasRoom($provider, $day, $slot)) {
            throw self::no('full', field: 'day');
        }
    }

    /** A booking of its own, confirmed, that costs nobody anything. */
    private static function visit(ServiceBooking $root, WarrantyClaim $claim, string $day, string $slot, User $by): ServiceBooking
    {
        // For an office (M81.16, batch 48) the visit is the office's too: seen by its people, its limit counts, and it goes on when who asked leaves.
        $copy = $root->only(['user_id', 'service_office_id', 'office_place_id', 'office_asked_by', 'office_reference', 'service_item_id', 'service_option_id', 'service_name', 'option_name', 'quantity', 'service_provider_id', 'business_id', 'provider_name', 'district', 'upazila', 'address', 'buyer_name', 'buyer_mobile', 'payment']);
        // Quoted: without a yes of the buyer to a price there is no line on the bill at all.
        $visit = (new ServiceBooking)->forceFill($copy + [
            'number' => ServiceNumbers::next(), 'parent_id' => $root->getKey(), 'state' => ServiceBooking::CONFIRMED, 'price_type' => 'visit_quote', 'unit_paisa' => null, 'visit_paisa' => 0, 'estimate_paisa' => null,
            'warranty_days' => Warranty::daysAfterVisit($root, $claim->asked_at), 'day' => $day, 'slot' => $slot, 'starts_at' => Slots::starts($day, $slot)->utc(), 'ends_at' => Slots::ends($day, $slot)->utc(),
            'problem' => $claim->words, 'confirmed_at' => now(), 'terms' => ServiceTerms::NONE, 'form_key' => (string) Str::uuid(),
        ]);
        $visit->save();
        (new BookingAsk)->forceFill([
            'service_booking_id' => $visit->getKey(), 'service_provider_id' => $visit->service_provider_id, 'business_id' => $visit->business_id, 'provider_name' => $visit->provider_name, 'day' => $day, 'slot' => $slot, 'visit_paisa' => 0,
            'result' => BookingAsk::CONFIRMED, 'asked_at' => $claim->asked_at, 'answer_by' => $claim->answer_by, 'answered_at' => now(), 'answered_by' => $by->getKey(),
        ])->save();
        Bookings::step($visit, 'claim_visit', 'provider', $visit->provider_name, (string) $by->getKey());
        Bookings::books('confirmed', $visit);

        return $visit;
    }

    /** To HisabDali, as a complaint; or into the one that is open already. The first booking is locked. */
    private static function passOn(ServiceBooking $root, WarrantyClaim $claim, string $state, string $why = ''): void
    {
        $claim->forceFill(['state' => $state]);

        if ($root->user_id === null || $claim->business_id === null) {
            // The account or the business does not exist any more.
            $claim->save();

            return;
        }

        $fill = ['words' => $claim->words, 'provider' => $root->provider_name, 'reason' => $claim->reason === null ? '' : (string) __('service_warranty.reasons.'.$claim->reason, [], 'bn'), 'said' => (string) $claim->reason_words, 'why' => $why];
        $open = $claim->complaint?->isOpen() ? $claim->complaint : null;
        $complaint = Complaints::openForWarranty($root, (string) $claim->business_id, (string) __('service_warranty.to_complaint.'.$state, $fill, 'bn'), $open === null ? $claim->photos()->pluck('file_path')->all() : []);
        $claim->forceFill(['complaint_id' => $complaint->getKey()])->save();
        DB::afterCommit(function () use ($root, $claim, $state, $complaint) {
            $fill = ['complaint' => $complaint->number];
            $once = $claim->getKey().$state;
            BookingNotices::buyer($root, 'service_warranty.notice.buyer.'.$state, $once, $fill);
            $state === WarrantyClaim::GONE || BookingNotices::provider($root, 'service_warranty.notice.provider.passed_on', (string) $claim->business_id, $once, $fill);
        });
    }

    /** With the first booking and the claim locked. @param callable(ServiceBooking, WarrantyClaim): void $do */
    private static function under(string $claimId, callable $do): WarrantyClaim
    {
        $root = (string) WarrantyClaim::query()->whereKey($claimId)->valueOrFail('service_booking_id');

        return DB::transaction(function () use ($claimId, $root, $do) {
            $booking = Bookings::lock($root);
            $claim = WarrantyClaim::query()->whereKey($claimId)->lockForUpdate()->firstOrFail();
            $do($booking, $claim);

            return $claim;
        });
    }

    /** @param array<string, string> $values */
    private static function no(string $word, array $values = [], string $field = 'claim'): BookingException
    {
        return new BookingException('service_warranty.errors.'.$word, $values, $field);
    }

    /** With the number of the booking and never what the buyer wrote. @param array<string, mixed> $meta @param string|null $businessId the log of the provider; null = HisabDali's own */
    private static function audit(ServiceBooking $root, string $what, array $meta = [], ?string $businessId = null): void
    {
        Audit::record('commerce.service.warranty.'.$what, $root, summary: __('service_warranty.audit.'.$what, ['number' => $root->number], 'bn'), meta: $meta, business: $businessId ?? false);
    }
}
