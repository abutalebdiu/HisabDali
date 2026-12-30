<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\User;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\BuyerEntries\Support\BuyerEntries;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\OfficePlace;
use App\Modules\ServiceOffices\Models\OfficeRequest;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M81.16 The only place that writes service_offices and their places. Who
 * may do it is asked here, under the lock of the office. The audit log says
 * which office and which place, never an address or a number. Added by hand
 * (batch 48).
 */
final class Offices
{
    /** @param array{name: string, kind: string, registration_no: ?string, bin: ?string, approval_above_paisa: ?int} $data @throws OfficeException */
    public static function create(User $user, array $data): ServiceOffice
    {
        return DB::transaction(function () use ($user, $data) {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();
            $max = (int) OfficeRules::get('per_person');

            if (ServiceOffice::query()->where('created_by', $user->getKey())->where('state', '!=', ServiceOffice::CLOSED)->count() >= $max) {
                throw new OfficeException('per_person', ['max' => Display::number($max)]);
            }

            $office = (new ServiceOffice)->forceFill($data + ['contact_user_id' => $user->getKey(), 'created_by' => $user->getKey()]);
            $office->save();
            (new OfficePerson)->forceFill(['service_office_id' => $office->getKey(), 'user_id' => $user->getKey(), 'can_ask' => true, 'can_approve' => true, 'can_pay' => true, 'can_manage' => true,
                'state' => OfficePerson::ACTIVE, 'invited_at' => now(), 'joined_at' => now()])->save();
            self::audit($office, 'created');

            return $office;
        });
    }

    /** @param array<string, mixed> $data as create(), and contact_user_id @throws OfficeException */
    public static function update(User $user, ServiceOffice $office, array $data): ServiceOffice
    {
        return DB::transaction(function () use ($user, $office, $data) {
            $row = self::managed($user, $office);
            isset($data['contact_user_id']) && self::ofOffice($row, $data['contact_user_id'], 'contact_user_id');

            $same = fn (string $key) => ! array_key_exists($key, $data) || preg_replace('/\s+/u', ' ', (string) $data[$key]) === preg_replace('/\s+/u', ' ', (string) $row->{$key});
            if ($row->paper_state === 'passed' && ! ($same('registration_no') && $same('name'))) {
                // Another number is another paper, and the paper was looked at for this name: the mark goes until somebody has looked again.
                $row->paper_state = $row->paper_path === null ? 'none' : 'waiting';
            }

            $row->forceFill($data);
            $changed = array_keys($row->getDirty());

            if ($changed !== []) {
                $row->save();
                self::audit($row, 'updated', ['fields' => $changed]);
            }

            return $row;
        });
    }

    /** Businesses of this person whose books can take an expense. @return array<string, string> id => name */
    public static function businesses(User $user): array
    {
        return array_map(fn (array $b) => $b['name'], array_filter(BuyerEntries::choices($user), fn (array $b) => in_array(BuyerEntry::EXPENSE, $b['kinds'], true)));
    }

    /** Tie it to an own business, or to none. @throws OfficeException */
    public static function tie(User $user, ServiceOffice $office, ?string $businessId): void
    {
        DB::transaction(function () use ($user, $office, $businessId) {
            $row = self::managed($user, $office);
            // What stands there already may stay, also when somebody else tied it.
            $businessId === null || $businessId === (string) $row->business_id || isset(self::businesses($user)[$businessId]) || throw new OfficeException('not_yours', field: 'business_id');

            if ($businessId !== ($row->business_id === null ? null : (string) $row->business_id)) {
                $row->forceFill(['business_id' => $businessId])->save();
                self::audit($row, $businessId === null ? 'untied' : 'tied');
            }
        });
    }

    /** No new bookings; what was done stays to be read and paid. @throws OfficeException */
    public static function close(User $user, ServiceOffice $office): void
    {
        DB::transaction(function () use ($user, $office) {
            $row = self::managed($user, $office, open: false);

            if ($row->state === ServiceOffice::CLOSED) {
                return;
            }
            if (ServiceBooking::query()->where('service_office_id', $row->getKey())->whereIn('state', [ServiceBooking::REQUESTED, ServiceBooking::PICK, ...ServiceBooking::GOING_ON])->exists()) {
                throw new OfficeException('bookings_open');
            }

            // Batch 51: nobody could book the visits of a yearly contract any more, so it ends first.
            $contract = ServiceContract::query()->where('service_office_id', $row->getKey())->where(fn ($q) => $q->where('state', ServiceContract::ASKED)
                ->orWhere(fn ($w) => $w->where('state', ServiceContract::ACTIVE)->where('ends_on', '>=', now('Asia/Dhaka')->toDateString())))->orderBy('number')->first();

            if ($contract !== null) {
                throw new OfficeException($contract->isActive() ? 'contract_runs' : 'contract_asked', ['number' => Display::digits((string) $contract->number), 'provider' => (string) $contract->provider_name] + ($contract->isActive() ? ['date' => Display::date($contract->ends_on)] : []));
            }

            foreach (OfficeRequest::query()->where('service_office_id', $row->getKey())->where('state', OfficeRequest::WAITING)->orderBy('id')->lockForUpdate()->get() as $request) {
                OfficeRequests::end($request, OfficeRequest::LAPSED, null);
            }

            OfficePerson::query()->where('service_office_id', $row->getKey())->where('state', OfficePerson::INVITED)->update(['state' => OfficePerson::REMOVED, 'ended_at' => now()]);
            $row->forceFill(['state' => ServiceOffice::CLOSED, 'closed_at' => now()])->save();
            self::audit($row, 'closed');
        });
    }

    /** By an admin, with a reason the office reads; or on again. */
    public static function pause(ServiceOffice $office, ?string $why): void
    {
        DB::transaction(function () use ($office, $why) {
            $row = OfficeRules::lock((string) $office->getKey());
            [$from, $to] = $why === null ? [ServiceOffice::PAUSED, ServiceOffice::ACTIVE] : [ServiceOffice::ACTIVE, ServiceOffice::PAUSED];

            if ($row->state === $from) {
                $row->forceFill(['state' => $to, 'state_why' => $why])->save();
                self::audit($row, $why === null ? 'resumed' : 'paused', $why === null ? [] : ['reason' => $why], 'admin.service_office.');
                OfficeNotices::people($row, 'manage', $why === null ? 'resumed' : 'paused', (string) $row->updated_at, fn () => ['why' => (string) $why]);
            }
        });
    }

    // -------------------------------------------------------------- places

    /** @param array{label: string, district: string, upazila: string, address_line: string, contact_user_id: ?string} $data @throws OfficeException */
    public static function savePlace(User $user, ServiceOffice $office, array $data, ?OfficePlace $place = null): OfficePlace
    {
        return DB::transaction(function () use ($user, $office, $data, $place) {
            $row = self::managed($user, $office);
            isset($data['contact_user_id']) && self::ofOffice($row, $data['contact_user_id'], 'contact_user_id');

            if ($place === null) {
                $max = (int) OfficeRules::get('places_max');
                OfficePlace::query()->where('service_office_id', $row->getKey())->where('is_active', true)->count() < $max || throw new OfficeException('places_max', ['max' => Display::number($max)]);
                $place = (new OfficePlace)->forceFill(['service_office_id' => $row->getKey()]);
            } else {
                $place = self::place($row, (string) $place->getKey());
            }

            $new = ! $place->exists;
            $place->forceFill($data)->save();
            ($new || $place->wasChanged()) && self::audit($row, $new ? 'place_added' : 'place_changed', ['place' => $place->label]);

            return $place;
        });
    }

    /** Off the list; bookings of it keep it. @throws OfficeException */
    public static function dropPlace(User $user, ServiceOffice $office, OfficePlace $place): void
    {
        DB::transaction(function () use ($user, $office, $place) {
            $row = self::managed($user, $office);
            $place = self::place($row, (string) $place->getKey());

            if (OfficeRequest::query()->where('service_office_place_id', $place->getKey())->where('state', OfficeRequest::WAITING)->exists()) {
                throw new OfficeException('place_waits');
            }

            $place->forceFill(['is_active' => false])->save();
            self::audit($row, 'place_dropped', ['place' => $place->label]);
        });
    }

    /** A place that is on the list of this office. @throws \Illuminate\Database\Eloquent\ModelNotFoundException */
    public static function place(ServiceOffice $office, string $id): OfficePlace
    {
        return OfficePlace::query()->where('service_office_id', $office->getKey())->where('is_active', true)->whereKey($id)->firstOrFail();
    }

    // -------------------------------------------------------------- inside

    /** The office locked, and this person may manage it. @throws OfficeException */
    public static function managed(User $user, ServiceOffice $office, bool $open = true): ServiceOffice
    {
        $row = OfficeRules::lock((string) $office->getKey());
        OfficeRules::must($user, (string) $row->getKey(), 'manage');
        $open && $row->state === ServiceOffice::CLOSED && throw new OfficeException('closed');

        return $row;
    }

    private static function ofOffice(ServiceOffice $office, string $userId, string $field): void
    {
        OfficeRules::person($userId, (string) $office->getKey()) !== null || throw new OfficeException('not_of_office', field: $field);
    }

    /** @param array<string, mixed> $meta */
    public static function audit(ServiceOffice $office, string $what, array $meta = [], string $prefix = 'commerce.service_office.'): void
    {
        Audit::record($prefix.$what, $office, summary: __('service_offices.audit.'.$what, ['office' => $office->name], 'bn'), meta: $meta, business: false);
    }
}
