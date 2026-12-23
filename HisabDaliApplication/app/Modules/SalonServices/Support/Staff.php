<?php

namespace App\Modules\SalonServices\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Support\Fields\CustomFields;
use App\Modules\Hr\Models\Employee;
use App\Modules\HrLeave\Models\HrLeaveDay;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Modules\SalonServices\Models\SalonStaffOff;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M42.01 The only writer of salon_staff, salon_staff_services and
 * salon_staff_offs.
 *
 *  - Somebody of the staff is a party with the role "worker": a mobile that
 *    a party already has means that party; when the name typed is another
 *    one, the person has to say that it is the same.
 *  - While M79 is on, an employee is taken over with one press; the same
 *    party is never there twice.
 *  - Nobody is deleted: visits, bills and commission stay with the name.
 *
 * Added by hand (batch 26).
 */
final class Staff
{
    /** Who works there now, in the order of the list. @return Collection<int, SalonStaff> */
    public static function active(Business $business): Collection
    {
        return self::all($business)->where('active', true)->values();
    }

    /** Also those who are gone. @return Collection<int, SalonStaff> */
    public static function all(Business $business): Collection
    {
        return SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['services', 'employee'])->get()
            ->sortBy(fn (SalonStaff $s) => [$s->active ? 0 : 1, $s->sort, $s->name])->values();
    }

    /** May this person be given this service? A package: when one does all parts, or the package itself is ticked. */
    public static function can(SalonStaff $staff, SalonService $service): bool
    {
        if ($staff->all_services) {
            return true;
        }

        $own = $staff->services->modelKeys();

        return in_array($service->getKey(), $own, true)
            || ($service->is_package && $service->parts->isNotEmpty() && $service->parts->every(fn (SalonService $p) => in_array($p->getKey(), $own, true)));
    }

    /**
     * When this person works on a day ("2026-12-24"), in the opening hours of the salon and without breaks, days off and
     * approved leave. Empty = off. Active or not is not asked here.
     *
     * @return list<array{from: string, to: string}> "HH:MM", in order, not touching each other
     */
    public static function times(SalonStaff $staff, string $day): array
    {
        $business = Business::query()->findOrFail($staff->business_id);

        return self::timesOf($business, collect([$staff]), $day)[(string) $staff->getKey()];
    }

    /**
     * times() of everybody (or those given) at once, for a page of a whole day.
     *
     * @param  Collection<int, SalonStaff>|null  $staff
     * @return array<string, list<array{from: string, to: string}>> staff id => times
     */
    public static function timesOf(Business $business, ?Collection $staff, string $day): array
    {
        $staff ??= self::active($business);
        $open = SalonSettings::open($business, $day);
        $ids = $staff->map(fn (SalonStaff $s) => (string) $s->getKey())->all();
        $out = array_fill_keys($ids, []);

        if ($open === null || $ids === []) {
            return $out;
        }

        $off = SalonStaffOff::query()->withoutGlobalScope('business')->whereIn('staff_id', $ids)->where('from_on', '<=', $day)->where('to_on', '>=', $day)->pluck('staff_id')->all();
        $employees = in_array('M79', CustomFields::modulesOn($business), true) ? $staff->pluck('employee_id')->filter()->all() : [];
        $leave = $employees === [] ? [] : HrLeaveDay::query()->withoutGlobalScope('business')->whereIn('employee_id', $employees)->where('day', $day)->where('live', true)->with(['leave' => fn ($q) => $q->withoutGlobalScope('business')])->get()->keyBy('employee_id')->all();
        $weekday = CarbonImmutable::parse($day, 'Asia/Dhaka')->dayOfWeek;

        foreach ($staff as $one) {
            $id = (string) $one->getKey();
            $row = $one->hours[$weekday] ?? ['off' => false] + $open;

            if (in_array($id, $off, true) || $row['off'] || ($employees !== [] && $one->employee !== null && ! $one->employee->wasThereOn($day))) {
                continue;
            }

            $span = [max($row['from'], $open['from']), min($row['to'], $open['to'])];
            $free = $one->employee_id === null ? null : ($leave[$one->employee_id] ?? null);

            if ($free !== null) {
                if ((int) $free->halves >= 2) {
                    continue;
                }

                // Half a day of leave: the first or the second half of the own hours.
                $middle = self::clock(intdiv(self::minutes($row['from']) + self::minutes($row['to']), 2));
                $span = $free->leave?->half_part === 'second' ? [$span[0], min($span[1], $middle)] : [max($span[0], $middle), $span[1]];
            }

            $spans = filled($row['break_from'] ?? null) && filled($row['break_to'] ?? null)
                ? [[$span[0], min($span[1], $row['break_from'])], [max($span[0], $row['break_to']), $span[1]]] : [$span];

            foreach ($spans as [$from, $to]) {
                if ($from < $to) {
                    $out[$id][] = ['from' => $from, 'to' => $to];
                }
            }
        }

        return $out;
    }

    /** "HH:MM" as minutes since midnight. */
    public static function minutes(string $clock): int
    {
        return (int) substr($clock, 0, 2) * 60 + (int) substr($clock, 3, 2);
    }

    public static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** The staff member behind a login: by the employee's login, or the one written here. Null when there is none or the person is gone. */
    public static function behind(?Membership $membership): ?SalonStaff
    {
        return $membership === null ? null : SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $membership->business_id)->where('active', true)
            ->where(fn ($q) => $q->where('membership_id', $membership->getKey())->orWhereIn('employee_id', Employee::query()->withoutGlobalScope('business')->where('membership_id', $membership->getKey())->select('id')))
            ->orderBy('created_at')->first();
    }

    /** The login of a staff member, or null. */
    public static function login(SalonStaff $staff): ?Membership
    {
        return $staff->membership ?? $staff->employee?->membership;
    }

    /**
     * @param  array<string, mixed>  $data  name, mobile, colour, all_services, services (ids), hours (7 rows or null), sort, membership_id
     *
     * @throws SalonException already, same_person, name_there, mobile_used, services, login_used
     */
    public static function create(Business $business, array $data, string $userId, bool $samePerson = false): SalonStaff
    {
        return DB::transaction(function () use ($business, $data, $userId, $samePerson) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $party = self::partyWith($business, $data['mobile'] ?? null);

            // Without a number the name is all there is: the same one twice is a form sent twice, or two people nobody could tell apart.
            if (blank($data['mobile'] ?? null) && self::active($business)->contains(fn (SalonStaff $s) => self::flat($s->name) === self::flat((string) $data['name']))) {
                throw new SalonException('name_there', ['name' => $data['name']], 'name');
            }

            if ($party === null) {
                $party = new Party(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('hr.audit.party_created', ['name' => $party->name], 'bn'), meta: ['roles' => ['worker']], business: $business);
            } elseif (! $samePerson && self::flat($party->name) !== self::flat((string) $data['name'])) {
                throw new SalonException('same_person', ['name' => $party->name], 'same_person');
            }

            return self::add($business, $party, $data, $userId);
        });
    }

    /** An employee (M79.01) becomes staff of the salon, or is linked when the same person is there already. @throws SalonException employee_left */
    public static function takeOver(Business $business, Employee $employee, string $userId): SalonStaff
    {
        return DB::transaction(function () use ($business, $employee, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $employee = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($employee->getKey());

            if ($employee->isLeft()) {
                throw new SalonException('employee_left', ['name' => $employee->displayName()]);
            }

            $have = SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $employee->party_id)->first();

            if ($have === null) {
                return self::add($business, Party::query()->withoutGlobalScope('business')->findOrFail($employee->party_id), [], $userId);
            }

            if ($have->employee_id !== $employee->getKey() || ! $have->active) {
                $have->forceFill(['employee_id' => $employee->getKey(), 'membership_id' => null, 'active' => true])->save();
                Audit::record('service.salon.staff.linked', $have, summary: __('salon_services.audit.staff_linked', ['name' => $have->name], 'bn'), business: $business);
            }

            return $have->load('employee');
        });
    }

    /** @param array<string, mixed> $data as create() @throws SalonException mobile_used, services, login_used */
    public static function change(SalonStaff $staff, array $data): SalonStaff
    {
        return DB::transaction(function () use ($staff, $data) {
            $business = Business::query()->whereKey($staff->business_id)->lockForUpdate()->firstOrFail();
            $row = SalonStaff::query()->withoutGlobalScope('business')->findOrFail($staff->getKey());
            $party = Party::query()->withoutGlobalScope('business')->whereKey($row->party_id)->lockForUpdate()->firstOrFail();
            $other = self::partyWith($business, $data['mobile'] ?? null);

            if ($other !== null && ! $other->is($party)) {
                throw new SalonException('mobile_used', ['name' => $other->name], 'mobile');
            }

            $before = self::facts($row);
            $party->fill(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null])->save();

            if ($party->wasChanged()) {
                Audit::record('core.party.party.updated', $party, changes: Audit::diff($party), business: $business);
            }

            $row->setRelation('party', $party);
            self::fill($business, $row, $data);
            $changes = Audit::compare($before, self::facts($row));

            if ($changes !== []) {
                Audit::record('service.salon.staff.updated', $row, summary: __('salon_services.audit.staff_updated', ['name' => $row->name], 'bn'), changes: $changes, business: $business);
            }

            return $row;
        });
    }

    /** Works here no more, or again. Visits and bills written so far stay. */
    public static function setActive(SalonStaff $staff, bool $on): void
    {
        DB::transaction(function () use ($staff, $on) {
            $row = SalonStaff::query()->withoutGlobalScope('business')->whereKey($staff->getKey())->lockForUpdate()->firstOrFail();

            if ($row->active !== $on) {
                $row->forceFill(['active' => $on])->save();
                $on && PartyRoles::open($row->party, 'worker');
                Audit::record('service.salon.staff.'.($on ? 'restored' : 'archived'), $row, summary: __('salon_services.audit.'.($on ? 'staff_restored' : 'staff_archived'), ['name' => $row->name], 'bn'), business: (string) $row->business_id);
                $staff->setRawAttributes($row->getAttributes(), true);
            }
        });
    }

    /** Days on which somebody does not come; days that touch an entry already there are refused. @throws SalonException off_there */
    public static function dayOff(SalonStaff $staff, string $from, string $to, string $userId): SalonStaffOff
    {
        return DB::transaction(function () use ($staff, $from, $to, $userId) {
            $row = SalonStaff::query()->withoutGlobalScope('business')->whereKey($staff->getKey())->lockForUpdate()->firstOrFail();

            if ($row->offs()->where('from_on', '<=', $to)->where('to_on', '>=', $from)->exists()) {
                throw new SalonException('off_there', ['name' => $row->name], 'from_on');
            }

            $off = new SalonStaffOff;
            $off->forceFill(['business_id' => $row->business_id, 'staff_id' => $row->getKey(), 'from_on' => $from, 'to_on' => $to, 'created_by' => $userId])->save();
            Audit::record('service.salon.staff.off', $row, summary: __('salon_services.audit.staff_off', ['name' => $row->name], 'bn'), meta: ['from' => $from, 'to' => $to], business: (string) $row->business_id);

            return $off;
        });
    }

    public static function dropOff(SalonStaffOff $off): void
    {
        DB::transaction(function () use ($off) {
            $row = SalonStaffOff::query()->withoutGlobalScope('business')->whereKey($off->getKey())->lockForUpdate()->first();

            if ($row !== null) {
                $row->delete();
                Audit::record('service.salon.staff.off_removed', $row->staff, summary: __('salon_services.audit.staff_off_removed', ['name' => $row->staff->name], 'bn'), meta: ['from' => $row->from_on->toDateString(), 'to' => $row->to_on->toDateString()], business: (string) $row->business_id);
            }
        });
    }

    /** Employees who are not staff of the salon yet, while M79 is on. @return Collection<int, Employee> */
    public static function employeesToTake(Business $business): Collection
    {
        if (! in_array('M79', CustomFields::modulesOn($business), true)) {
            return collect();
        }

        return Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', '!=', Employee::LEFT)->with(['party', 'post'])
            ->whereNotIn('id', SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('employee_id')->select('employee_id'))
            ->get()->sortBy(fn (Employee $e) => $e->displayName())->values();
    }

    /** Logins of the business that belong to no staff member and no employee yet (and the one given): id => name. @return array<string, string> */
    public static function freeLogins(Business $business, ?string $keep = null): array
    {
        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('role')
            ->where(fn ($q) => $q->where(fn ($f) => $f->where('status', Membership::ACTIVE)
                ->whereNotIn('id', SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('membership_id')->select('membership_id'))
                ->whereNotIn('id', Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('membership_id')->select('membership_id')))
                ->when($keep, fn ($k) => $k->orWhere('id', $keep)))
            ->orderBy('name')->get()->mapWithKeys(fn (Membership $m) => [(string) $m->getKey() => $m->name.' ('.$m->role?->optionLabel().')'])->all();
    }

    /** An account is deleted (M01.05): the salon keeps its staff list, without the link to the login. */
    public static function forget(string $userId): void
    {
        DB::table('salon_staff')->whereIn('membership_id', DB::table('memberships')->where('user_id', $userId)->select('id'))->update(['membership_id' => null, 'updated_at' => now()]);
    }

    /** @param array<string, mixed> $data */
    private static function add(Business $business, Party $party, array $data, string $userId): SalonStaff
    {
        $have = SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->first();

        if ($have !== null) {
            throw new SalonException($have->active ? 'already' : 'already_gone', ['name' => $have->name], 'mobile');
        }

        PartyRoles::open($party, 'worker');
        $count = SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->count();
        $colours = (array) SalonSettings::get('colours');
        $employee = in_array('M79', CustomFields::modulesOn($business), true)
            ? Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->where('state', '!=', Employee::LEFT)->first() : null;
        $row = new SalonStaff;
        $row->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'employee_id' => $employee?->getKey(), 'created_by' => $userId, 'colour' => $colours[$count % count($colours)], 'sort' => $count + 1])->setRelation('party', $party);
        self::fill($business, $row, $data);
        Audit::record('service.salon.staff.created', $row, summary: __('salon_services.audit.staff_created', ['name' => $party->name], 'bn'), business: $business);

        return $row;
    }

    /** @param array<string, mixed> $data */
    private static function fill(Business $business, SalonStaff $row, array $data): void
    {
        $row->forceFill(array_intersect_key($data, array_flip(['colour', 'all_services', 'hours', 'sort', 'membership_id'])));

        if ($row->employee_id !== null) {
            // The login of an employee is written on the employee's own page.
            $row->membership_id = null;
        }

        if ($row->membership_id !== null && $row->isDirty('membership_id') && ! array_key_exists((string) $row->membership_id, self::freeLogins($business))) {
            throw new SalonException('login_used', [], 'membership_id');
        }

        $row->save();

        if ($row->all_services) {
            DB::table('salon_staff_services')->where('staff_id', $row->getKey())->delete();
        } elseif (array_key_exists('services', $data)) {
            $ids = SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', (array) $data['services'])->pluck('id')->all();

            if ($ids === []) {
                throw new SalonException('services', [], 'services');
            }

            $row->services()->sync($ids);
        }

        $row->load(['services', 'employee']);
    }

    private static function partyWith(Business $business, ?string $mobile): ?Party
    {
        return blank($mobile) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('mobile', $mobile)->where('status', Party::ACTIVE)->first();
    }

    /** What the change log compares; no mobile. @return array<string, mixed> */
    private static function facts(SalonStaff $row): array
    {
        return ['name' => $row->name, 'colour' => $row->colour, 'all_services' => $row->all_services, 'sort' => $row->sort, 'login' => $row->membership_id !== null,
            'services' => $row->all_services ? null : $row->services()->get()->map(fn (SalonService $s) => $s->name_bn)->sort()->implode(', '),
            'hours' => $row->hours === null ? null : json_encode($row->hours)];
    }

    private static function flat(string $name): string
    {
        return mb_strtolower(preg_replace('/[\s.\-]+/u', '', $name) ?? $name);
    }
}
