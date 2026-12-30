<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceJobs\Support\JobPage;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\OfficePlace;
use App\Modules\ServiceOffices\Models\OfficeRequest;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Offers;
use App\Support\Display;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M81.16 Booking a service for an office. Whoever may approve books at once;
 * for anybody else a request waits inside the office, and no provider hears
 * of it, unless the office has typed a sum up to which nobody is asked.
 * Bookings::place is always the one that books, on the name of the one who
 * asked, with the office, the place and the office's own reference on it.
 *
 * Also asked by others: mayBook() by Bookings::place, forQuote() by Quotes.
 * Locks: the request, then those of Bookings. Refusals are OfficeException
 * or BookingException, both with words for the page. Added by hand (batch 48).
 */
final class OfficeRequests
{
    /** The place a form names, when this person may ask for it. */
    public static function place(?User $user, mixed $placeId): ?OfficePlace
    {
        $place = $user === null || ! is_string($placeId) || ! \Illuminate\Support\Str::isUuid($placeId) ? null : OfficePlace::query()->with(['office', 'contact'])->where('is_active', true)->find($placeId);

        return $place !== null && $place->office->isActive() && OfficeRules::person((string) $user->getKey(), (string) $place->service_office_id)?->may('ask') ? $place : null;
    }

    /** Places this person may book for, of all offices, for the form. @return \Illuminate\Support\Collection<int, OfficePlace> */
    public static function placesOf(?User $user): \Illuminate\Support\Collection
    {
        return $user === null ? collect() : OfficePlace::query()->with('office')->where('is_active', true)->whereHas('office', fn ($q) => $q->where('state', ServiceOffice::ACTIVE)
            ->whereHas('people', fn ($p) => $p->where('user_id', $user->getKey())->where('state', OfficePerson::ACTIVE)->where('can_ask', true)))->orderBy('service_office_id')->orderBy('label')->limit(200)->get();
    }

    /** Must somebody else say yes to such a sum? */
    public static function needs(OfficePerson $person, ServiceOffice $office, int $paisa): bool
    {
        return ! $person->may('approve') && ($office->approval_above_paisa === null || $paisa > $office->approval_above_paisa);
    }

    /**
     * @param  array<string, mixed>  $data  what Bookings::place() takes, and at_door (me or place) and reference
     * @param  list<UploadedFile>  $files
     *
     * @throws OfficeException|BookingException
     */
    public static function ask(User $user, OfficePlace $place, ServiceItem $item, array $data, array $files = []): ServiceBooking|OfficeRequest
    {
        $office = $place->office()->firstOrFail();
        $person = OfficeRules::must($user, (string) $office->getKey(), 'ask');
        $office->isActive() || throw new OfficeException('not_active');
        // Pressed twice, before or after it was approved.
        $have = OfficeRequest::query()->where('form_key', $data['form_key'])->first();

        if ($have !== null) {
            return (string) $have->asked_by === (string) $user->getKey() ? $have : throw new BookingException('again');
        }

        $option = $item->options->first(fn ($o) => (string) $o->getKey() === (string) ($data['option'] ?? ''));
        $provider = Provider::query()->bookable()->where('slug', $data['provider'])->first() ?? throw new BookingException('provider_gone', field: 'provider');
        $price = Offers::quote($provider, $item, $option, (int) $data['quantity']) ?? throw new BookingException('provider_service', field: 'provider');
        $data = ['district' => $place->district, 'upazila' => $place->upazila, 'address' => $place->address_line] + $data + ['option' => null];

        if (! self::needs($person, $office, (int) ($price['estimate_paisa'] ?? $price['visit_paisa'] ?? 0))) {
            return Bookings::place($user, $item, $data + ['office' => self::columns($place, $user, $data['reference'] ?? null)], $files);
        }

        OfficeRules::who((string) $office->getKey(), 'approve') !== [] || throw new OfficeException('no_approver');
        $starts = Slots::starts($data['day'], $data['slot']);
        $starts->lt(now()->addHours((int) ServiceSettings::get('lead_hours'))) && throw new BookingException('soon', ['hours' => Display::number((int) ServiceSettings::get('lead_hours'))], 'slot');
        ServiceSettings::get('open') || throw new BookingException('closed');
        $paths = BookingPhotos::store($files);
        $made = false;

        try {
            return DB::transaction(function () use ($user, $office, $place, $item, $option, $provider, $price, $data, $starts, $paths, &$made) {
                OfficeRules::lock((string) $office->getKey())->isActive() || throw new OfficeException('not_active');
                OfficeRequest::query()->where('service_office_id', $office->getKey())->where('state', OfficeRequest::WAITING)->count() < ($max = (int) OfficeRules::get('waiting_max')) || throw new OfficeException('waiting_max', ['max' => Display::number($max)]);

                if (($have = OfficeRequest::query()->where('form_key', $data['form_key'])->first()) !== null) {
                    return $have;
                }

                $row = (new OfficeRequest)->forceFill([
                    'service_office_id' => $office->getKey(), 'service_office_place_id' => $place->getKey(), 'asked_by' => $user->getKey(), 'service_item_id' => $item->getKey(), 'service_option_id' => $option?->getKey(),
                    'service_provider_id' => $provider->getKey(), 'provider_name' => $provider->name, 'quantity' => (int) $data['quantity'], 'day' => $data['day'], 'slot' => $data['slot'], 'starts_at' => $starts->utc(),
                    'problem' => blank($data['problem'] ?? null) ? null : $data['problem'], 'payment' => $data['payment'], 'reference' => blank($data['reference'] ?? null) ? null : $data['reference'], 'at_door' => ($data['at_door'] ?? null) === 'me' ? 'me' : 'place',
                    'estimate_paisa' => $price['estimate_paisa'], 'visit_paisa' => $price['visit_paisa'], 'photos' => $paths, 'form_key' => $data['form_key'],
                ]);
                $row->save();
                $made = true;
                Offices::audit($office, 'asked', ['place' => $place->label]);
                OfficeNotices::people($office, 'approve', 'asked', (string) $row->getKey(), self::fill($row), self::url($row));

                return $row;
            });
        } finally {
            $made || BookingPhotos::remove($paths);
        }
    }

    /**
     * Yes: now the provider is asked, at the price the page showed.
     *
     * @throws OfficeException|BookingException
     */
    public static function approve(User $by, string $requestId, ?string $seen = null): ServiceBooking
    {
        return DB::transaction(function () use ($by, $requestId, $seen) {
            $row = self::locked($requestId);
            OfficeRules::must($by, (string) $row->service_office_id, 'approve');

            if ($row->state === OfficeRequest::BOOKED && $row->booking !== null) {
                return $row->booking;
            }

            $row->state === OfficeRequest::WAITING || throw new OfficeException('request_done');
            $row->office->isActive() || throw new OfficeException('not_active');
            $asker = $row->asker;
            OfficeRules::person($asker === null ? null : (string) $asker->getKey(), (string) $row->service_office_id) !== null || throw new OfficeException('request_done');
            $item = ServiceItem::query()->open()->with(['category', 'options' => fn ($q) => $q->where('is_active', true)])->find($row->service_item_id) ?? throw new BookingException('service_closed');
            $place = $row->place;
            $door = $row->at_door === 'place' && $place->contact !== null ? $place->contact : $asker;
            $booking = Bookings::place($asker, $item, [
                'option' => $row->service_option_id === null ? null : (string) $row->service_option_id, 'quantity' => $row->quantity, 'district' => $place->district, 'upazila' => $place->upazila, 'address' => $place->address_line,
                'day' => $row->day->toDateString(), 'slot' => $row->slot, 'provider' => (string) $row->provider?->slug, 'seen' => $seen, 'problem' => $row->problem, 'name' => $door->name, 'mobile' => $door->mobile,
                'payment' => $row->payment, 'form_key' => (string) $row->form_key, 'office' => self::columns($place, $asker, $row->reference),
            ]);
            BookingPhotos::attach($booking, (array) $row->photos);
            // The pictures are the booking's now.
            $row->forceFill(['photos' => [], 'service_booking_id' => $booking->getKey()]);
            self::end($row, OfficeRequest::BOOKED, $by);

            return $booking;
        });
    }

    /** @throws OfficeException */
    public static function refuse(User $by, string $requestId, ?string $why): OfficeRequest
    {
        return DB::transaction(function () use ($by, $requestId, $why) {
            $row = self::locked($requestId);
            OfficeRules::must($by, (string) $row->service_office_id, 'approve');

            return $row->state === OfficeRequest::REFUSED ? $row : self::end(self::waits($row), OfficeRequest::REFUSED, $by, $why);
        });
    }

    /** By the one who asked. @throws OfficeException */
    public static function takeBack(User $user, string $requestId): OfficeRequest
    {
        return DB::transaction(function () use ($user, $requestId) {
            $row = self::locked($requestId);
            (string) $row->asked_by === (string) $user->getKey() || throw new OfficeException('no_right');

            return $row->state === OfficeRequest::TAKEN_BACK ? $row : self::end(self::waits($row), OfficeRequest::TAKEN_BACK, $user);
        });
    }

    /** The job, every quarter of an hour: nobody answered, and its time is here. @return int requests */
    public static function run(): int
    {
        $done = 0;

        foreach (OfficeRequest::query()->where('state', OfficeRequest::WAITING)->where('starts_at', '<=', now()->addHours((int) ServiceSettings::get('lead_hours')))->orderBy('id')->limit(500)->pluck('id') as $id) {
            $done += DB::transaction(function () use ($id) {
                $row = self::locked((string) $id);

                return $row->state === OfficeRequest::WAITING && self::end($row, OfficeRequest::LAPSED, null) !== null ? 1 : 0;
            });
        }

        return $done;
    }

    /** The end of a request, whatever it is; the row (or its office) is locked by the caller. */
    public static function end(OfficeRequest $row, string $state, ?User $by, ?string $why = null): OfficeRequest
    {
        $photos = (array) $row->photos;
        $row->forceFill(['state' => $state, 'photos' => [], 'answered_at' => now(), 'answered_by' => $by?->getKey(), 'answer_why' => blank($why) ? null : mb_substr((string) $why, 0, 250)])->save();
        $photos === [] || DB::afterCommit(fn () => BookingPhotos::remove($photos));
        Offices::audit($row->office, 'request_'.$state);

        if ($row->asked_by !== null && (string) $row->asked_by !== (string) $by?->getKey()) {
            OfficeNotices::users([(string) $row->asked_by], $row->office, 'request_'.$state, (string) $row->getKey(), self::fill($row), self::url($row));
        }

        return $row;
    }

    /** Asked by Bookings::place for a booking of an office, under the lock of the person. @throws BookingException */
    public static function mayBook(string $officeId): void
    {
        $rows = fn () => ServiceBooking::query()->where('service_office_id', $officeId)->whereNull('parent_id');
        ServiceOffice::query()->whereKey($officeId)->where('state', ServiceOffice::ACTIVE)->exists() || throw new BookingException('service_offices.errors.not_active');
        $rows()->whereIn('state', [ServiceBooking::PICK, ...Bookings::NOT_BEGUN])->where('starts_at', '>', now())->count() < ($max = (int) OfficeRules::get('open_per_office')) || throw new BookingException('service_offices.errors.many_open', ['max' => Display::number($max)]);
        $rows()->where('created_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->count() < ($max = (int) OfficeRules::get('per_day')) || throw new BookingException('service_offices.errors.many_today', ['max' => Display::number($max)]);
        // The charge of a late cancel is paid first, as for a person, unless it stands on an account that is paid monthly.
        $owed = ServiceBill::query()->with('booking')->where('kind', ServiceBill::CANCEL)->whereIn('state', ServiceBill::OPEN)->where(fn ($q) => $q->whereNull('pay_by')->orWhere('pay_by', '<', now('Asia/Dhaka')->toDateString()))
            ->whereHas('booking', fn ($q) => $q->where('service_office_id', $officeId))->orderBy('issued_at')->get();
        $owed->isEmpty() || throw new BookingException('service_changes.errors.owes', ['amount' => Money::show((int) $owed->sum(fn (ServiceBill $b) => $b->left())), 'number' => (string) $owed->first()->booking?->number]);
    }

    /**
     * Asked by Bookings::pick, when the first provider could not come: another one at more than what was approved needs a new request.
     *
     * @param  array{unit_paisa: ?int, visit_paisa: ?int, estimate_paisa: ?int}  $price
     *
     * @throws BookingException
     */
    public static function mayPick(User $user, ServiceBooking $booking, array $price): void
    {
        if ($booking->service_office_id === null) {
            return;
        }

        $sum = fn ($p) => (int) ($p['estimate_paisa'] ?? $p['visit_paisa'] ?? 0);
        $person = OfficeRules::person((string) $user->getKey(), (string) $booking->service_office_id) ?? throw new BookingException('service_offices.errors.not_active');
        $first = $booking->asks()->first();

        if (self::needs($person, $booking->office()->firstOrFail(), $sum($price)) && ($first === null || $sum($price) > $sum($first))) {
            throw new BookingException('service_offices.errors.pick_approval', field: 'provider');
        }
    }

    /**
     * Asked by Quotes when a quote is answered: the id of the booking, when this person may. For a booking of an office a yes above the
     * limit is for somebody who approves; a no is also for the one who asked.
     *
     * @throws BookingException|\Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public static function forQuote(User $user, string $number, string $quoteId, bool $yes): string
    {
        $booking = ServiceBooking::query()->where('number', $number)->firstOrFail();

        if ($booking->service_office_id === null) {
            return Bookings::own($user, $number);
        }

        $person = OfficeRules::person((string) $user->getKey(), (string) $booking->service_office_id);

        if ($person === null || (! $person->may('approve') && (string) $booking->user_id !== (string) $user->getKey())) {
            abort(404);
        }
        if ($yes && ! self::mayApproveQuote($person, $booking, $booking->quotes()->with('lines')->find($quoteId))) {
            throw new BookingException('service_offices.errors.quote_approval', field: 'quote');
        }

        return (string) $booking->getKey();
    }

    /** May the person who opened the page say yes to this quote? True for every booking that is no office's. */
    public static function mayQuote(ServiceBooking $booking, ServiceQuote $quote, ?User $user): bool
    {
        return $booking->service_office_id === null || (($person = OfficeRules::person($user === null ? null : (string) $user->getKey(), (string) $booking->service_office_id)) !== null && self::mayApproveQuote($person, $booking, $quote));
    }

    private static function mayApproveQuote(OfficePerson $person, ServiceBooking $booking, ?ServiceQuote $quote): bool
    {
        return $quote === null || $quote->state !== ServiceQuote::SENT || ! self::needs($person, $booking->office()->firstOrFail(), (int) JobPage::after($booking, $quote)['total']);
    }

    /** What stands in the notices of a request, in each language. @return callable(): array<string, string> */
    private static function fill(OfficeRequest $row): callable
    {
        $row->loadMissing(['item', 'place', 'asker']);

        return fn () => ['service' => (string) $row->item?->label(), 'place' => (string) $row->place?->label, 'when' => \App\Modules\ServiceBookings\Support\BookingWords::when($row->day, $row->slot), 'why' => (string) $row->answer_why];
    }

    private static function url(OfficeRequest $row): string
    {
        return route('account.service_offices.requests.show', [$row->service_office_id, $row->getKey()], absolute: false);
    }

    /** @return array<string, mixed> */
    private static function columns(OfficePlace $place, User $asker, ?string $reference): array
    {
        return ['service_office_id' => $place->service_office_id, 'office_place_id' => $place->getKey(), 'office_asked_by' => $asker->getKey(), 'office_reference' => blank($reference) ? null : mb_substr((string) $reference, 0, 60)];
    }

    private static function locked(string $id): OfficeRequest
    {
        // The office first, as everywhere here.
        OfficeRules::lock((string) OfficeRequest::query()->whereKey($id)->valueOrFail('service_office_id'));

        return OfficeRequest::query()->with(['office', 'place.contact', 'asker', 'provider', 'booking'])->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private static function waits(OfficeRequest $row): OfficeRequest
    {
        return $row->state === OfficeRequest::WAITING ? $row : throw new OfficeException('request_done');
    }
}
