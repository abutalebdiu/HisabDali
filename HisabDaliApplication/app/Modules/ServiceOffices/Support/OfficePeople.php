<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\User;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\OfficePlace;
use App\Modules\ServiceOffices\Models\OfficeRequest;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Support\Access\StaffAccounts;
use App\Support\Display;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M81.16 The only place that writes who belongs to an office.
 *
 *  - Invited by mobile number, only somebody with an account: whether there is
 *    one is all that is said, no name. No number is kept here.
 *  - They say yes themselves; they can leave, or be taken off, at once.
 *  - There is always somebody who manages, until the office is closed.
 *  - Whoever goes sees nothing more: their bookings for the office go on to
 *    somebody who manages it (user_id), and so do the bills and what hangs on
 *    them; who had asked stays written (office_asked_by).
 *
 * Added by hand (batch 48).
 */
final class OfficePeople
{
    /** Rows with a user_id beside a booking that go along with it. */
    private const ALONG = ['service_bills', 'service_warranty_claims', 'service_compensations', 'complaints'];

    /** @param list<string> $rights @throws OfficeException */
    public static function invite(User $by, ServiceOffice $office, ?string $mobile, array $rights): OfficePerson
    {
        return DB::transaction(function () use ($by, $office, $mobile, $rights) {
            $row = Offices::managed($by, $office);
            $mobile = StaffAccounts::normalise($mobile) ?? throw new OfficeException('mobile', field: 'mobile');
            $today = OfficePerson::query()->where('service_office_id', $row->getKey())->where('invited_at', '>=', Carbon::now('Asia/Dhaka')->startOfDay()->utc())->whereNotNull('invited_by')->count();
            // Asked before the number is looked up: nobody tries out numbers here.
            $today < ($max = (int) OfficeRules::get('invites_per_day')) || throw new OfficeException('invites_per_day', ['max' => Display::number($max)], 'mobile');
            $user = User::query()->where('mobile', $mobile)->where('status', 'active')->first() ?? throw new OfficeException('no_account', field: 'mobile');
            OfficePerson::query()->where('service_office_id', $row->getKey())->where('user_id', $user->getKey())->where('state', OfficePerson::INVITED)->where('expires_at', '<=', now())->update(['state' => OfficePerson::REMOVED, 'ended_at' => now()]);

            if (OfficePerson::query()->where('service_office_id', $row->getKey())->where('user_id', $user->getKey())->whereIn('state', [OfficePerson::ACTIVE, OfficePerson::INVITED])->exists()) {
                throw new OfficeException('already', field: 'mobile');
            }
            if (OfficePerson::query()->where('service_office_id', $row->getKey())->whereIn('state', [OfficePerson::ACTIVE, OfficePerson::INVITED])->count() >= ($max = (int) OfficeRules::get('people_max'))) {
                throw new OfficeException('people_max', ['max' => Display::number($max)], 'mobile');
            }

            $person = (new OfficePerson)->forceFill(self::columns($rights) + ['service_office_id' => $row->getKey(), 'user_id' => $user->getKey(), 'state' => OfficePerson::INVITED, 'invited_by' => $by->getKey(), 'invited_at' => now(), 'expires_at' => now()->addDays((int) OfficeRules::get('invite_days'))]);
            $person->save();
            Offices::audit($row, 'invited', ['rights' => $person->rights()]);
            OfficeNotices::users([(string) $user->getKey()], $row, 'invited', (string) $person->getKey(), url: route('account.service_offices.index', absolute: false));

            return $person;
        });
    }

    /** The invited person says yes or no. @throws OfficeException */
    public static function answer(User $user, string $personId, bool $yes): OfficePerson
    {
        return DB::transaction(function () use ($user, $personId, $yes) {
            $person = OfficePerson::query()->whereKey($personId)->where('user_id', $user->getKey())->firstOrFail();
            $office = OfficeRules::lock((string) $person->service_office_id);
            $person->refresh();

            if ($yes && $person->state === OfficePerson::ACTIVE) {
                return $person;
            }
            if ($person->state !== OfficePerson::INVITED || ($yes && ($person->expires_at?->isPast() || $office->state === ServiceOffice::CLOSED))) {
                throw new OfficeException('invite_gone');
            }

            $person->forceFill($yes ? ['state' => OfficePerson::ACTIVE, 'joined_at' => now()] : ['state' => OfficePerson::REMOVED, 'ended_at' => now()])->save();
            Offices::audit($office, $yes ? 'joined' : 'said_no');
            $person->invited_by === null || OfficeNotices::users([(string) $person->invited_by], $office, $yes ? 'joined' : 'said_no', (string) $person->getKey(), url: route('account.service_offices.people.index', $office, absolute: false));

            return $person;
        });
    }

    /** @param list<string> $rights @throws OfficeException */
    public static function setRights(User $by, ServiceOffice $office, string $personId, array $rights): OfficePerson
    {
        return DB::transaction(function () use ($by, $office, $personId, $rights) {
            $row = Offices::managed($by, $office);
            $person = self::one($row, $personId);
            in_array('manage', $rights, true) || self::notTheLast($row, $person);
            $person->forceFill(self::columns($rights));

            if ($person->isDirty()) {
                $person->save();
                Offices::audit($row, 'rights', ['rights' => $person->rights()]);
            }

            return $person;
        });
    }

    /** Taken off by somebody who manages; an invite is taken back. @throws OfficeException */
    public static function remove(User $by, ServiceOffice $office, string $personId): void
    {
        DB::transaction(function () use ($by, $office, $personId) {
            $row = Offices::managed($by, $office, open: false);
            $person = self::one($row, $personId);
            self::notTheLast($row, $person);
            self::end($row, $person, OfficePerson::REMOVED, (string) $by->getKey());
        });
    }

    /** @throws OfficeException */
    public static function leave(User $user, ServiceOffice $office): void
    {
        DB::transaction(function () use ($user, $office) {
            $row = OfficeRules::lock((string) $office->getKey());
            $person = OfficeRules::person((string) $user->getKey(), (string) $row->getKey()) ?? throw new OfficeException('no_right');
            self::notTheLast($row, $person);
            self::end($row, $person, OfficePerson::LEFT, null);
        });
    }

    /** M01.05 Why this account cannot be deleted now: an open office nobody else manages. */
    public static function whyNot(User $user): ?string
    {
        $offices = ServiceOffice::query()->where('state', '!=', ServiceOffice::CLOSED)->whereHas('people', fn ($q) => $q->where('user_id', $user->getKey())->where('state', OfficePerson::ACTIVE)->where('can_manage', true))
            ->whereDoesntHave('people', fn ($q) => $q->where('user_id', '!=', $user->getKey())->where('state', OfficePerson::ACTIVE)->where('can_manage', true))->orderBy('name')->pluck('name');

        return $offices->isEmpty() ? null : (string) __('service_offices.errors.last_account', ['offices' => $offices->implode(', ')]);
    }

    /** M01.05 The account goes: out of every office, before Bookings::forget, so that the bookings of an office stay with it. */
    public static function forget(string $userId): void
    {
        foreach (OfficePerson::query()->where('user_id', $userId)->whereIn('state', [OfficePerson::ACTIVE, OfficePerson::INVITED])->orderBy('service_office_id')->get() as $person) {
            DB::transaction(function () use ($person) {
                $office = OfficeRules::lock((string) $person->service_office_id);
                self::end($office, $person->refresh(), OfficePerson::LEFT, null);
            });
        }

        // Who stood at the door of a booking somebody else made goes out of it for good.
        self::offTheDoor((string) User::query()->whereKey($userId)->value('mobile'));
        // Offices closed long ago with nobody left: nothing of a person stays in them.
        OfficeRequest::query()->where('asked_by', $userId)->update(['problem' => null, 'asked_by' => null]);
        OfficePerson::query()->where('user_id', $userId)->update(['user_id' => null]);
        ServiceBooking::query()->where('office_asked_by', $userId)->update(['office_asked_by' => null]);

        foreach (ServiceOffice::query()->where('state', ServiceOffice::CLOSED)->whereDoesntHave('people', fn ($q) => $q->where('state', OfficePerson::ACTIVE))->where(fn ($q) => $q->where('created_by', $userId)->orWhere('contact_user_id', $userId))->get() as $office) {
            OfficePapers::wipe($office);
            OfficePlace::query()->where('service_office_id', $office->getKey())->update(['address_line' => '', 'contact_user_id' => null]);
        }
    }

    // -------------------------------------------------------------- inside

    private static function one(ServiceOffice $office, string $personId): OfficePerson
    {
        return OfficePerson::query()->where('service_office_id', $office->getKey())->whereIn('state', [OfficePerson::ACTIVE, OfficePerson::INVITED])->whereKey($personId)->firstOrFail();
    }

    /** @param list<string> $rights @return array<string, bool> */
    private static function columns(array $rights): array
    {
        $rights = array_values(array_intersect(OfficePerson::RIGHTS, $rights));
        $rights !== [] || throw new OfficeException('rights', field: 'rights');

        return collect(OfficePerson::RIGHTS)->mapWithKeys(fn (string $r) => ['can_'.$r => in_array($r, $rights, true)])->all();
    }

    private static function notTheLast(ServiceOffice $office, OfficePerson $person): void
    {
        if ($person->state !== OfficePerson::ACTIVE || ! $person->can_manage) {
            return;
        }
        if (! OfficePerson::query()->where('service_office_id', $office->getKey())->where('state', OfficePerson::ACTIVE)->where('can_manage', true)->whereKeyNot($person->getKey())->exists()) {
            throw new OfficeException('last_manager');
        }
    }

    private static function end(ServiceOffice $office, OfficePerson $person, string $state, ?string $by): void
    {
        $was = $person->state;
        $person->forceFill(['state' => $state, 'ended_at' => now()])->save();
        Offices::audit($office, $was === OfficePerson::INVITED ? 'invite_back' : $state);

        if ($was !== OfficePerson::ACTIVE) {
            return;
        }

        $userId = (string) $person->user_id;
        $next = $by ?? OfficePerson::query()->where('service_office_id', $office->getKey())->where('state', OfficePerson::ACTIVE)->orderByDesc('can_manage')->orderBy('joined_at')->value('user_id');
        $office->contact_user_id !== null && (string) $office->contact_user_id === $userId && $office->forceFill(['contact_user_id' => $next])->save();
        OfficePlace::query()->where('service_office_id', $office->getKey())->where('contact_user_id', $userId)->update(['contact_user_id' => null]);

        foreach (OfficeRequest::query()->where('service_office_id', $office->getKey())->where('asked_by', $userId)->where('state', OfficeRequest::WAITING)->orderBy('id')->lockForUpdate()->get() as $request) {
            OfficeRequests::end($request, OfficeRequest::TAKEN_BACK, null);
        }

        self::offTheDoor((string) $person->user?->mobile, $office);
        $next !== null && self::handOver($office, $userId, User::query()->findOrFail($next));
        $by !== null && OfficeNotices::users([$userId], $office, 'removed', (string) $person->getKey(), url: route('account.service_offices.index', absolute: false));
    }

    /** Bookings of others with this person at the door: whoever booked stands there. @param ServiceOffice|null $office only what is ahead or goes on there; null = everywhere, also what is done */
    private static function offTheDoor(string $mobile, ?ServiceOffice $office = null): void
    {
        $mobile === '' || ServiceBooking::query()->with('user')->whereNotNull('service_office_id')->where('buyer_mobile', $mobile)
            ->when($office, fn ($q) => $q->where('service_office_id', $office->getKey())->whereIn('state', [ServiceBooking::REQUESTED, ServiceBooking::PICK, ...ServiceBooking::GOING_ON]))
            ->orderBy('id')->get()->each(fn (ServiceBooking $b) => $b->user?->mobile === $mobile ? null : ServiceBooking::query()->whereKey($b->getKey())->update(['buyer_name' => (string) $b->user?->name, 'buyer_mobile' => (string) $b->user?->mobile]));
    }

    /** Everything this person had booked for the office goes on to somebody else of it. */
    private static function handOver(ServiceOffice $office, string $from, User $to): void
    {
        \App\Modules\ServicePlans\Support\Contracts::handOver((string) $office->getKey(), $from, (string) $to->getKey());
        $mine = fn (): Closure => fn ($q) => $q->select('id')->from('service_bookings')->where('service_office_id', $office->getKey())->where('user_id', $from);
        // The locks of the bookings first, in their order, as every step of a booking does.
        $ids = ServiceBooking::query()->where('service_office_id', $office->getKey())->where('user_id', $from)->orderBy('id')->lockForUpdate()->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        foreach (self::ALONG as $table) {
            DB::table($table)->where('user_id', $from)->whereIn('service_booking_id', $mine())->update(['user_id' => $to->getKey()]);
        }

        // Who stands at the door must be somebody of the office.
        $mobile = User::query()->whereKey($from)->value('mobile');
        ServiceBooking::query()->whereIn('id', $mine())->where('buyer_mobile', $mobile)->update(['buyer_name' => $to->name, 'buyer_mobile' => $to->mobile]);
        ServiceBooking::query()->whereIn('id', $mine())->update(['user_id' => $to->getKey()]);
    }
}
