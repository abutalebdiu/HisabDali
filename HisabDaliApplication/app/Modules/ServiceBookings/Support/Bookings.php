<?php

namespace App\Modules\ServiceBookings\Support;

use App\Models\Membership;
use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\BookingStep;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Support\Areas;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Availability;
use App\Modules\ServiceProviders\Support\Offers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M81.04, M81.05 The only place that writes bookings of services, their
 * asked providers, steps and pictures. The states stand at ServiceBooking.
 *
 * - The buyer picks the provider; HisabDali never does.
 * - The price is read again under the lock and must be what the page showed;
 *   then it is locked for this booking.
 * - A provider has confirm_minutes (AnswerTime) to answer. Whatever is due is
 *   also settled when one of the two opens the booking or presses something,
 *   so nothing depends on the minute of the job.
 * - Locks, always in this order: the buyer (advisory), the booking, the
 *   provider's row (the room in its slot), the number.
 * - Notices and SMS go after the transaction.
 *
 * Every step throws BookingException with words for the page. Added by hand
 * (batch 22).
 */
final class Bookings
{
    /**
     * A new booking; the same form_key again gives the first one back.
     *
     * @param  array{option?: ?string, quantity: int, district: string, upazila: string, address: string, day: string, slot: string, provider: string, seen?: ?string, problem?: ?string, name: string, mobile: string, payment: string, form_key: string}  $data
     * @param  list<UploadedFile>  $files
     *
     * @throws BookingException
     */
    public static function place(User $user, ServiceItem $item, array $data, array $files = []): ServiceBooking
    {
        $paths = BookingPhotos::store($files);
        $made = false;

        try {
            return DB::transaction(function () use ($user, $item, $data, $paths, &$made) {
                self::lockPerson((string) $user->getKey());
                $have = ServiceBooking::query()->where('form_key', $data['form_key'])->first();

                if ($have !== null) {
                    return (string) $have->user_id === (string) $user->getKey() ? $have : throw new BookingException('again');
                }

                self::mayBook($user);
                $option = self::option($item, $data['option'] ?? null);

                if (! Areas::isOpen($data['district'], $data['upazila'], $item)) {
                    throw new BookingException('area_closed', field: 'district');
                }

                $quantity = $data['quantity'];
                $provider = self::lockProvider(Provider::query()->where('slug', $data['provider']));
                $price = self::price($user, $provider, $item, $option, $quantity, $data['district'], $data['upazila'], $data['day'], $data['slot'], $data['seen'] ?? null);

                $booking = (new ServiceBooking)->forceFill([
                    'number' => ServiceNumbers::next(), 'user_id' => $user->getKey(), 'state' => ServiceBooking::REQUESTED, 'service_item_id' => $item->getKey(), 'service_option_id' => $option?->getKey(),
                    'service_name' => ['bn' => $item->name_bn, 'en' => $item->name_en], 'option_name' => $option === null ? null : ['bn' => $option->name_bn, 'en' => $option->name_en],
                    'price_type' => $item->price_type, 'quantity' => $quantity, 'warranty_days' => Catalog::warranty($item), 'district' => $data['district'], 'upazila' => $data['upazila'], 'address' => $data['address'],
                    'buyer_name' => $data['name'], 'buyer_mobile' => (string) Mobile::normalize($data['mobile']), 'problem' => ($data['problem'] ?? '') === '' ? null : $data['problem'], 'payment' => $data['payment'], 'form_key' => $data['form_key'],
                ]);
                self::give($booking, $provider, $price, $data['day'], $data['slot']);
                BookingPhotos::attach($booking, $paths);
                self::step($booking, 'requested', 'buyer', $provider->name, (string) $user->getKey());
                self::askProvider($booking, $provider, $price);
                $made = true;

                return $booking;
            });
        } finally {
            $made || BookingPhotos::remove($paths);
        }
    }

    /** The buyer picks another provider, at the same time or another one, after a no, no answer or a call-off. @throws BookingException */
    public static function pick(User $user, string $number, string $providerSlug, string $day, string $slot, ?string $seen = null): ServiceBooking
    {
        self::settle(self::own($user, $number));

        return DB::transaction(function () use ($user, $number, $providerSlug, $day, $slot, $seen) {
            self::lockPerson((string) $user->getKey());
            $booking = self::lock(self::own($user, $number));
            $provider = self::lockProvider(Provider::query()->where('slug', $providerSlug));

            if ($booking->state === ServiceBooking::REQUESTED && (string) $booking->service_provider_id === (string) $provider->getKey() && $booking->day->toDateString() === $day && $booking->slot === $slot) {
                // The button was pressed twice.
                return $booking;
            }

            self::must($booking, [ServiceBooking::PICK]);
            self::mayPick($user);
            $item = ServiceItem::query()->open()->with(['category', 'options' => fn ($q) => $q->where('is_active', true)])->find($booking->service_item_id) ?? throw new BookingException('service_closed');
            $option = self::option($item, $booking->service_option_id === null ? null : (string) $booking->service_option_id);

            if (! Areas::isOpen($booking->district, $booking->upazila, $item)) {
                throw new BookingException('area_closed');
            }
            if (isset(self::saidNo($booking, $day, $slot)[(string) $provider->getKey()])) {
                throw new BookingException('said_no', field: 'provider');
            }

            $price = self::price($user, $provider, $item, $option, $booking->quantity, $booking->district, $booking->upazila, $day, $slot, $seen);
            self::give($booking->forceFill(['state' => ServiceBooking::REQUESTED, 'confirmed_at' => null]), $provider, $price, $day, $slot);
            self::step($booking, 'picked', 'buyer', $provider->name, (string) $user->getKey());
            self::askProvider($booking, $provider, $price);

            return $booking;
        });
    }

    /** The provider says yes. @throws BookingException */
    public static function confirm(string $businessId, string $number, User $by): ServiceBooking
    {
        self::settle(self::asked($businessId, $number));

        return DB::transaction(function () use ($businessId, $number, $by) {
            [$booking, $ask] = self::lockAsked($businessId, $number, ServiceBooking::REQUESTED);
            $provider = self::lockProvider(Provider::query()->whereKey($booking->service_provider_id));

            if (! $provider->isActive()) {
                throw new BookingException('not_active');
            }
            // Fewer jobs at once may have been set since it was asked.
            if (! Availability::hasRoom($provider, $booking->day->toDateString(), $booking->slot, (string) $booking->getKey())) {
                throw new BookingException('full');
            }

            $ask->forceFill(['result' => BookingAsk::CONFIRMED, 'answered_at' => now(), 'answered_by' => $by->getKey()])->save();
            $booking->forceFill(['state' => ServiceBooking::CONFIRMED, 'confirmed_at' => now()])->save();
            self::step($booking, 'confirmed', 'provider', $booking->provider_name, (string) $by->getKey());
            self::audit($booking, 'confirmed', $businessId);
            self::tellBuyer($booking, 'confirmed', 'confirmed', (string) $ask->getKey());

            return $booking;
        });
    }

    /** The provider says no, with a reason of the short list. @throws BookingException */
    public static function decline(string $businessId, string $number, User $by, string $reason): ServiceBooking
    {
        self::settle(self::asked($businessId, $number));

        return DB::transaction(function () use ($businessId, $number, $by, $reason) {
            [$booking, $ask] = self::lockAsked($businessId, $number, ServiceBooking::REQUESTED);

            return self::back($booking, $ask, BookingAsk::DECLINED, 'declined', $reason, 'provider', $by, $businessId);
        });
    }

    /** The provider cannot come after all; it counts for M81.12. @throws BookingException */
    public static function callOff(string $businessId, string $number, User $by, string $reason): ServiceBooking
    {
        return DB::transaction(function () use ($businessId, $number, $by, $reason) {
            [$booking, $ask] = self::lockAsked($businessId, $number, ServiceBooking::CONFIRMED);

            return self::back($booking, $ask, BookingAsk::CALLED_OFF, 'called_off', $reason, 'provider', $by, $businessId);
        });
    }

    /** The buyer cancels, free of charge, as long as the time has not come. @throws BookingException */
    public static function cancel(User $user, string $number, ?string $reason = null): ServiceBooking
    {
        self::settle(self::own($user, $number));

        return DB::transaction(function () use ($user, $number, $reason) {
            $booking = self::lock(self::own($user, $number));

            if ($booking->state === ServiceBooking::CANCELLED) {
                return $booking;
            }

            self::must($booking, [ServiceBooking::REQUESTED, ServiceBooking::PICK, ServiceBooking::CONFIRMED]);

            return self::close($booking, $reason, (string) $user->getKey());
        });
    }

    /** No answer in time: the buyer picks another. False when it is not so (any more). */
    public static function late(string $id): bool
    {
        return DB::transaction(function () use ($id) {
            $booking = self::lock($id);

            if ($booking->state !== ServiceBooking::REQUESTED || $booking->answer_by === null || $booking->answer_by->isFuture()) {
                return false;
            }

            $ask = self::openAsk($booking);
            $business = (string) $booking->business_id;
            self::back($booking, $ask, BookingAsk::LATE, 'late', null, 'system', null, null);
            DB::afterCommit(fn () => BookingNotices::provider($booking, 'missed', $business, (string) $ask?->getKey()));

            return true;
        });
    }

    /** Its time came and nobody had confirmed. False when it is not so. */
    public static function lapse(string $id): bool
    {
        return DB::transaction(function () use ($id) {
            $booking = self::lock($id);

            if (! in_array($booking->state, [ServiceBooking::REQUESTED, ServiceBooking::PICK], true) || $booking->starts_at->isFuture()) {
                return false;
            }

            self::openAsk($booking)?->forceFill(['result' => BookingAsk::LATE])->save();
            $booking->forceFill(['state' => ServiceBooking::LAPSED, 'answer_by' => null, 'closed_at' => now(), 'closed_by' => 'system'])->save();
            self::step($booking, 'lapsed', 'system');
            DB::afterCommit(fn () => BookingNotices::buyer($booking, 'lapsed', (string) $booking->getKey()));

            return true;
        });
    }

    /** Whatever is due by the clock, now. */
    public static function settle(string $id): void
    {
        self::lapse($id) || self::late($id);
    }

    /** The same for everything a business was asked, before its list is shown. */
    public static function settleFor(string $businessId): void
    {
        ServiceBooking::query()->where('business_id', $businessId)->where('state', ServiceBooking::REQUESTED)->where('answer_by', '<=', now())->orderBy('answer_by')->limit(50)->pluck('id')
            ->each(fn ($id) => self::settle((string) $id));
    }

    /** The job, every minute: late answers, times that came, providers that are gone, and the SMS. @return array<string, int> */
    public static function run(): array
    {
        $done = ['late' => 0, 'lapsed' => 0, 'gone' => 0];
        $each = function (string $key, Builder $query, Closure $do) use (&$done): void {
            foreach ($query->orderBy('id')->limit(500)->pluck('id') as $id) {
                try {
                    $done[$key] += $do((string) $id) ? 1 : 0;
                } catch (Throwable $e) {
                    Log::warning('service_bookings.job failed', ['about' => $key, 'booking' => (string) $id, 'error' => $e->getMessage()]);
                }
            }
        };

        $each('lapsed', ServiceBooking::query()->whereIn('state', [ServiceBooking::REQUESTED, ServiceBooking::PICK])->where('starts_at', '<=', now()), self::lapse(...));
        $each('late', ServiceBooking::query()->where('state', ServiceBooking::REQUESTED)->where('answer_by', '<=', now()), self::late(...));
        $each('gone', self::withoutProvider(ServiceBooking::query()->holding()->where('starts_at', '>', now())), self::gone(...));

        return $done + ServiceSmsSender::run();
    }

    /** Providers that said no, did not answer or called off for this very time: not offered again. @return array<string, true> by provider id */
    public static function saidNo(ServiceBooking $booking, string $day, string $slot): array
    {
        return $booking->asks()->where('day', $day)->where('slot', $slot)->whereIn('result', [BookingAsk::DECLINED, BookingAsk::LATE, BookingAsk::CALLED_OFF])->whereNotNull('service_provider_id')
            ->pluck('service_provider_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** The figures of a price as the form sends them back: moved or not. @param array{unit_paisa: ?int, visit_paisa: ?int, estimate_paisa: ?int} $price */
    public static function seen(array $price): string
    {
        return implode('-', array_map(fn (string $k) => (string) ($price[$k] ?? 'x'), ['unit_paisa', 'visit_paisa', 'estimate_paisa']));
    }

    /** Still ahead for this person: they count for open_per_person. */
    public static function openOf(string $userId): Builder
    {
        return ServiceBooking::query()->where('user_id', $userId)->whereIn('state', [ServiceBooking::REQUESTED, ServiceBooking::PICK, ServiceBooking::CONFIRMED])->where('starts_at', '>', now());
    }

    /** M01.05: what is ahead is cancelled, and the person goes out of all of them; the row stays without them. */
    public static function forget(string $userId, string $erased): void
    {
        foreach (self::openOf($userId)->orderBy('id')->pluck('id') as $id) {
            DB::transaction(function () use ($id) {
                $booking = self::lock((string) $id);
                in_array($booking->state, [ServiceBooking::REQUESTED, ServiceBooking::PICK, ServiceBooking::CONFIRMED], true) && self::close($booking, 'account', null);
            });
        }

        $ids = ServiceBooking::query()->where('user_id', $userId)->select('id');
        $photos = DB::table('service_booking_photos')->whereIn('service_booking_id', $ids)->pluck('file_path')->all();
        DB::table('service_booking_photos')->whereIn('service_booking_id', $ids)->delete();
        ServiceSms::query()->whereIn('service_booking_id', $ids)->delete();
        ServiceBooking::query()->where('user_id', $userId)->update(['buyer_name' => $erased, 'buyer_mobile' => '', 'address' => '', 'problem' => null]);
        DB::afterCommit(fn () => BookingPhotos::remove($photos));
    }

    // -------------------------------------------------------------- who and what

    /** The id of this person's own booking. @throws \Illuminate\Database\Eloquent\ModelNotFoundException */
    private static function own(User $user, string $number): string
    {
        return (string) ServiceBooking::query()->where('user_id', $user->getKey())->where('number', $number)->select('id')->firstOrFail()->getKey();
    }

    /** The id of a booking this business was asked for, now or before. @throws \Illuminate\Database\Eloquent\ModelNotFoundException */
    private static function asked(string $businessId, string $number): string
    {
        return (string) ServiceBooking::query()->where('number', $number)->whereHas('asks', fn (Builder $q) => $q->where('business_id', $businessId))->select('id')->firstOrFail()->getKey();
    }

    /** @return array{0: ServiceBooking, 1: BookingAsk} */
    private static function lockAsked(string $businessId, string $number, string $state): array
    {
        $booking = self::lock(self::asked($businessId, $number));
        $ask = self::openAsk($booking);

        // Meanwhile it went to somebody else, or it was too late.
        if ($ask === null || (string) $ask->business_id !== $businessId || (string) $booking->business_id !== $businessId) {
            throw new BookingException('moved_on');
        }

        self::must($booking, [$state]);

        return [$booking, $ask];
    }

    private static function lock(string $id): ServiceBooking
    {
        return ServiceBooking::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private static function lockPerson(string $userId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['service_bookings.'.$userId]);
    }

    private static function lockProvider(Builder $query): Provider
    {
        return $query->lockForUpdate()->first() ?? throw new BookingException('provider_gone', field: 'provider');
    }

    private static function openAsk(ServiceBooking $booking): ?BookingAsk
    {
        return BookingAsk::query()->where('service_booking_id', $booking->getKey())->whereIn('result', BookingAsk::OPEN)->lockForUpdate()->first();
    }

    /** @param list<string> $states */
    private static function must(ServiceBooking $booking, array $states): void
    {
        if (! in_array($booking->state, $states, true)) {
            throw new BookingException($booking->state === ServiceBooking::CANCELLED ? 'was_cancelled' : 'state');
        }
        if ($booking->starts_at->isPast()) {
            throw new BookingException('past');
        }
    }

    // -------------------------------------------------------------- the rules

    private static function mayPick(User $user): void
    {
        if ($user->status !== 'active' || $user->mobile_verified_at === null) {
            throw new BookingException('prove');
        }
        if (! ServiceSettings::get('open')) {
            throw new BookingException('closed');
        }
    }

    private static function mayBook(User $user): void
    {
        self::mayPick($user);
        $id = (string) $user->getKey();

        if (self::openOf($id)->count() >= ($max = (int) BookingRules::get('open_per_person'))) {
            throw new BookingException('many_open', ['count' => Display::number($max)]);
        }
        if (ServiceBooking::query()->where('user_id', $id)->where('created_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->count() >= ($max = (int) BookingRules::get('per_day'))) {
            throw new BookingException('many_today', ['count' => Display::number($max)]);
        }
    }

    private static function option(ServiceItem $item, ?string $id): ?ServiceOption
    {
        if ($item->options->isEmpty()) {
            return null;
        }

        return $item->options->first(fn (ServiceOption $o) => (string) $o->getKey() === (string) $id) ?? throw new BookingException('option_gone', field: 'option');
    }

    /**
     * What this provider asks now, when it takes such work there and is free; under the lock of its row.
     *
     * @return array{unit_paisa: ?int, visit_paisa: ?int, estimate_paisa: ?int}
     */
    private static function price(User $user, Provider $provider, ServiceItem $item, ?ServiceOption $option, int $quantity, string $district, string $upazila, string $day, string $slot, ?string $seen): array
    {
        $no = fn (string $reason, string $field = 'provider') => throw new BookingException($reason, field: $field);

        Provider::query()->bookable()->whereKey($provider->getKey())->exists() || $no('provider_gone');
        $provider->areas()->where('district', $district)->where(fn ($q) => $q->whereNull('upazila')->orWhere('upazila', $upazila))->exists() || $no('provider_area');
        $price = Offers::quote($provider, $item, $option, $quantity) ?? $no('provider_service');
        // Nobody books their own shop.
        Membership::withoutGlobalScope('business')->where('business_id', $provider->business_id)->where('user_id', $user->getKey())->where('status', Membership::ACTIVE)->exists() && $no('own');
        Slots::starts($day, $slot)->lt(now()->addHours((int) ServiceSettings::get('lead_hours'))) && throw new BookingException('soon', ['hours' => Display::number((int) ServiceSettings::get('lead_hours'))], 'slot');
        Availability::isFree($provider, $day, $slot) || $no('taken', 'slot');

        if ($seen !== null && $seen !== self::seen($price)) {
            throw new BookingException('price_moved', ['price' => BookingWords::price($item->price_type, $quantity, $price['unit_paisa'], $price['visit_paisa'], $price['estimate_paisa'])], 'provider');
        }

        return $price;
    }

    // -------------------------------------------------------------- the writing

    /** This provider, this time, at this price, and until when it answers. @param array{unit_paisa: ?int, visit_paisa: ?int, estimate_paisa: ?int} $price */
    private static function give(ServiceBooking $booking, Provider $provider, array $price, string $day, string $slot): void
    {
        $starts = Slots::starts($day, $slot);
        $booking->forceFill($price + [
            'service_provider_id' => $provider->getKey(), 'business_id' => $provider->business_id, 'provider_name' => $provider->name, 'day' => $day, 'slot' => $slot,
            'starts_at' => $starts->utc(), 'ends_at' => Slots::ends($day, $slot)->utc(), 'answer_by' => AnswerTime::by(now(), (int) ServiceSettings::get('confirm_minutes'), $starts),
        ])->save();
    }

    /** @param array{unit_paisa: ?int, visit_paisa: ?int, estimate_paisa: ?int} $price */
    private static function askProvider(ServiceBooking $booking, Provider $provider, array $price): void
    {
        $ask = (new BookingAsk)->forceFill($price + [
            'service_booking_id' => $booking->getKey(), 'service_provider_id' => $provider->getKey(), 'business_id' => $provider->business_id, 'provider_name' => $provider->name,
            'day' => $booking->day, 'slot' => $booking->slot, 'result' => BookingAsk::WAITING, 'asked_at' => now(), 'answer_by' => $booking->answer_by,
        ]);
        $ask->save();

        DB::afterCommit(function () use ($booking, $ask) {
            BookingNotices::provider($booking, 'new', (string) $ask->business_id, (string) $ask->getKey());
            ServiceSmsSender::provider($booking, (string) $ask->getKey());
        });
    }

    /** The provider is out: the buyer picks another, and the slot is free again. */
    private static function back(ServiceBooking $booking, ?BookingAsk $ask, string $result, string $action, ?string $reason, string $side, ?User $by, ?string $auditFor): ServiceBooking
    {
        $ask?->forceFill(['result' => $result, 'reason' => $reason] + ($by === null ? [] : ['answered_at' => now(), 'answered_by' => $by->getKey()]))->save();
        $booking->forceFill(['state' => ServiceBooking::PICK, 'answer_by' => null, 'confirmed_at' => null])->save();
        self::step($booking, $action, $side, $booking->provider_name, $by === null ? null : (string) $by->getKey());

        if ($auditFor !== null) {
            self::audit($booking, $action, $auditFor, ['reason' => $reason]);
        }

        self::tellBuyer($booking, $action, 'pick', (string) ($ask?->getKey() ?? $booking->getKey()));

        return $booking;
    }

    /** The provider left HisabDali, was shut, or its business is closed. */
    private static function gone(string $id): bool
    {
        return DB::transaction(function () use ($id) {
            $booking = self::lock($id);

            if (! in_array($booking->state, ServiceBooking::HOLDS, true) || ! self::withoutProvider(ServiceBooking::query()->whereKey($id))->exists()) {
                return false;
            }

            $ask = self::openAsk($booking);
            self::back($booking, $ask, $ask?->result === BookingAsk::CONFIRMED ? BookingAsk::CALLED_OFF : BookingAsk::DECLINED, 'gone', 'gone', 'system', null, null);

            return true;
        });
    }

    /** Asked of a provider that cannot come: its business is not running, or it was shut before it had confirmed. */
    private static function withoutProvider(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('service_provider_id')->orWhereNull('business_id')
            ->orWhereHas('business', fn (Builder $b) => $b->where('businesses.status', '!=', 'active'))
            ->orWhere(fn (Builder $w) => $w->where('service_bookings.state', ServiceBooking::REQUESTED)->whereHas('provider', fn (Builder $p) => $p->where('service_providers.state', '!=', Provider::ACTIVE))));
    }

    /** Cancelled by the buyer (or with the account). */
    private static function close(ServiceBooking $booking, ?string $reason, ?string $userId): ServiceBooking
    {
        $ask = self::openAsk($booking);
        $ask?->forceFill(['result' => BookingAsk::LEFT])->save();
        $booking->forceFill(['state' => ServiceBooking::CANCELLED, 'answer_by' => null, 'closed_at' => now(), 'closed_by' => 'buyer', 'close_reason' => $reason])->save();
        self::step($booking, 'cancelled', 'buyer', null, $userId);

        if ($ask !== null) {
            DB::afterCommit(fn () => BookingNotices::provider($booking, 'cancelled', (string) $ask->business_id, (string) $ask->getKey()));
        }

        return $booking;
    }

    private static function step(ServiceBooking $booking, string $action, string $side, ?string $note = null, ?string $userId = null): void
    {
        (new BookingStep)->forceFill(['service_booking_id' => $booking->getKey(), 'action' => $action, 'side' => $side, 'note' => $note, 'user_id' => $userId, 'created_at' => now()])->save();
    }

    private static function tellBuyer(ServiceBooking $booking, string $notice, string $sms, string $dedupe): void
    {
        DB::afterCommit(function () use ($booking, $notice, $sms, $dedupe) {
            BookingNotices::buyer($booking, $notice, $dedupe);
            ServiceSmsSender::buyer($booking, $sms, $dedupe);
        });
    }

    /** What the provider's people did stands in the business's log, with the number of the booking and nothing of the buyer. @param array<string, mixed> $meta */
    private static function audit(ServiceBooking $booking, string $what, string $businessId, array $meta = []): void
    {
        Audit::record('commerce.service.booking.'.$what, $booking, summary: __('service_booking.audit.'.$what, ['number' => $booking->number, 'service' => (string) (((array) $booking->service_name)['bn'] ?? '')], 'bn'), meta: $meta, business: $businessId);
    }
}
