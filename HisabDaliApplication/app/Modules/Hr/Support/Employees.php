<?php

namespace App\Modules\Hr\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\EmployeeStep;
use App\Modules\Hr\Models\HrAttendance;
use App\Modules\Labour\Models\Attendance as LabourRow;
use App\Modules\Labour\Models\Worker;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M79.01 The only writer of employees and employee_steps.
 *
 *  - An employee is a party of the business with the role "worker" (শ্রমিক;
 *    offered only while M07 or M79 is on): a mobile that a party already has
 *    means that party, so nobody is made twice. When the name typed is
 *    another one, the person has to say that it is the same man or woman.
 *  - A worker of the farm's list (M07) is taken over with one press: same
 *    party, so wages, dues and attendance written so far stay his own.
 *  - The login (Membership) is only a link: leaving a job does not close it,
 *    the page says so.
 *  - What is said about pay is only the kind; amounts are M79.04.
 *
 * Added by hand (batch 18).
 */
final class Employees
{
    /** The party of the business with this mobile ("+8801…"), or null. */
    public static function partyWith(Business $business, ?string $mobile): ?Party
    {
        return blank($mobile) ? null : Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('mobile', $mobile)->where('status', Party::ACTIVE)->first();
    }

    /**
     * @param  array<string, mixed>  $data  as EmployeeRequest::details()
     *
     * @throws HrException already, same_person, nid_used, login_used, photo
     */
    public static function create(Business $business, array $data, ?UploadedFile $photo, string $userId, bool $samePerson = false): Employee
    {
        return self::withPhoto($photo, $business, fn (?string $path) => DB::transaction(function () use ($business, $data, $path, $userId, $samePerson) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $party = self::partyWith($business, $data['mobile'] ?? null);

            if ($party === null) {
                $party = new Party(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null]);
                $party->forceFill(['business_id' => $business->getKey()])->save();
                Audit::record('core.party.party.created', $party, summary: __('hr.audit.party_created', ['name' => $party->name], 'bn'), meta: ['roles' => ['worker']], business: $business);
            } elseif (! $samePerson && self::plain($party->name) !== self::plain((string) $data['name'])) {
                throw new HrException('same_person', ['name' => $party->name], 'same_person');
            }

            return self::add($business, $party, $data, $path, $userId);
        }));
    }

    /**
     * A worker of the farm's list becomes an employee; from the first day he worked, paid by the day.
     *
     * @throws HrException already
     */
    public static function takeOver(Business $business, Worker $worker, string $userId): Employee
    {
        return DB::transaction(function () use ($business, $worker, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $first = LabourRow::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $worker->party_id)->where('status', LabourRow::DONE)->min('worked_on');
            $party = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->findOrFail($worker->party_id);

            return self::add($business, $party, ['pay_kind' => 'daily', 'joined_on' => $first ? Carbon::parse($first)->toDateString() : self::today()], null, $userId, 'taken_over');
        });
    }

    /**
     * Somebody who is in the list of parties already becomes an employee: a worker added on a page of wages (batch 42, WorkWages\Support\People). One who is stays as he is.
     *
     * @throws HrException already_left
     */
    public static function ofParty(Business $business, Party $party, string $payKind, string $userId): Employee
    {
        return DB::transaction(function () use ($business, $party, $payKind, $userId) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            $have = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->first();

            return $have !== null && ! $have->isLeft() ? $have : self::add($business, $party, ['pay_kind' => $payKind, 'joined_on' => self::today()], null, $userId);
        });
    }

    /**
     * @param  array<string, mixed>  $data  as EmployeeRequest::details(); without nid or emergency_mobile the saved one stays
     *
     * @throws HrException mobile_taken, joined_after_work, nid_used, login_used, photo
     */
    public static function change(Employee $employee, array $data, ?UploadedFile $photo): Employee
    {
        return self::withPhoto($photo, $employee->business, fn (?string $path) => self::under($employee, function (Employee $row) use ($data, $path) {
            $party = Party::query()->withoutGlobalScope('business')->whereKey($row->party_id)->lockForUpdate()->firstOrFail();
            $other = self::partyWith($row->business, $data['mobile'] ?? null);

            if ($other !== null && ! $other->is($party)) {
                throw new HrException('mobile_taken', ['name' => $other->name], 'mobile');
            }

            $first = HrAttendance::query()->withoutGlobalScope('business')->where('employee_id', $row->getKey())->min('day');

            if ($first !== null && (string) $data['joined_on'] > Carbon::parse($first)->toDateString()) {
                throw new HrException('joined_after_work', ['day' => Display::date(Carbon::parse($first))], 'joined_on');
            }

            $party->fill(['name' => $data['name'], 'mobile' => $data['mobile'] ?? null])->save();

            if ($party->wasChanged()) {
                Audit::record('core.party.party.updated', $party, changes: Audit::diff($party), business: (string) $row->business_id);
            }

            $old = $row->photo_path;
            self::fill($row, $data, $path);
            $row->save();
            $row->setRelation('party', $party);

            if ($row->wasChanged()) {
                Audit::record('hr.employee.updated', $row, summary: __('hr.audit.updated', ['name' => $row->auditLabel()], 'bn'), changes: Audit::diff($row), business: (string) $row->business_id);
            }

            if ($path !== null && $old !== null) {
                DB::afterCommit(fn () => HrPhotos::remove($old));
            }

            return $row;
        }));
    }

    public static function removePhoto(Employee $employee): void
    {
        self::under($employee, function (Employee $row) {
            $old = $row->photo_path;

            if ($old !== null) {
                $row->forceFill(['photo_path' => null])->save();
                Audit::record('hr.employee.photo_removed', $row, summary: __('hr.audit.photo_removed', ['name' => $row->auditLabel()], 'bn'), business: (string) $row->business_id);
                DB::afterCommit(fn () => HrPhotos::remove($old));
            }
        });
    }

    /**
     * leave (on leave for now), back, left (with the last day and why), again (works here again).
     *
     * @throws HrException state, left_before_joined, left_before_work, again_before_left
     */
    public static function move(Employee $employee, string $action, string $day, ?string $note, string $userId): Employee
    {
        [$from, $to] = [
            'leave' => [[Employee::WORKING], Employee::ON_LEAVE],
            'back' => [[Employee::ON_LEAVE], Employee::WORKING],
            'left' => [[Employee::WORKING, Employee::ON_LEAVE], Employee::LEFT],
            'again' => [[Employee::LEFT], Employee::WORKING],
        ][$action];

        return self::under($employee, function (Employee $row) use ($action, $from, $to, $day, $note, $userId) {
            if (! in_array($row->state, $from, true)) {
                throw new HrException('state', ['state' => $row->stateLabel()], 'action');
            }

            $was = $row->state;

            if ($action === 'left') {
                if ($day < $row->joined_on->toDateString()) {
                    throw new HrException('left_before_joined', ['day' => Display::date($row->joined_on)], 'day');
                }

                // Batch 19 (M79.03): leave after the last day falls away.
                \App\Modules\HrLeave\Support\Leaves::left($row, $day, $userId);
                $last = HrAttendance::query()->withoutGlobalScope('business')->where('employee_id', $row->getKey())->whereIn('mark', HrAttendance::CAME)->max('day');

                if ($last !== null && Carbon::parse($last)->toDateString() > $day) {
                    throw new HrException('left_before_work', ['day' => Display::date(Carbon::parse($last))], 'day');
                }
            }

            if ($action === 'again') {
                if ($day <= $row->left_on->toDateString()) {
                    throw new HrException('again_before_left', ['day' => Display::date($row->left_on)], 'day');
                }

                $gone = [$row->left_on->copy()->addDay()->toDateString(), Carbon::parse($day)->subDay()->toDateString()];
                $gone[0] > $gone[1] || $row->away = [...(array) $row->away, $gone];
            }

            $row->forceFill(['state' => $to, 'left_on' => $to === Employee::LEFT ? $day : null, 'left_reason' => $to === Employee::LEFT ? $note : null])->save();
            self::step($row, $action, $day, $note, $userId);
            Audit::record('hr.employee.'.$action, $row, summary: __('hr.audit.'.$action, ['name' => $row->auditLabel()], 'bn'), changes: ['state' => [$was, $to]], meta: array_filter(['day' => $day, 'reason' => $note]), business: (string) $row->business_id);

            return $row;
        });
    }

    /** Workers of the farm's list (M07) who are not employees yet. @return \Illuminate\Support\Collection<int, Worker> */
    public static function workersToTake(Business $business): \Illuminate\Support\Collection
    {
        return Worker::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->with('party')
            ->whereNotIn('party_id', Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->select('party_id'))
            ->get()->sortBy(fn (Worker $w) => $w->name())->values();
    }

    /** Logins of this business that belong to no employee yet (and the one given): id => name. @return array<string, string> */
    public static function freeLogins(Business $business, ?string $keep = null): array
    {
        return Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('role')
            ->where(fn ($q) => $q->where('status', Membership::ACTIVE)
                ->whereNotIn('id', Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereNotNull('membership_id')->select('membership_id'))
                ->when($keep, fn ($k) => $k->orWhere('id', $keep)))
            ->orderBy('name')->get()->mapWithKeys(fn (Membership $m) => [(string) $m->getKey() => $m->name.' ('.$m->role?->optionLabel().')'])->all();
    }

    /** M79.04 (batch 19): how somebody is paid follows the pay written for them (Payroll\Support\Structures, which holds the employee's row). */
    public static function payKind(Employee $employee, string $kind): void
    {
        if ($employee->pay_kind !== $kind) {
            $employee->forceFill(['pay_kind' => $kind])->save();
            Audit::record('hr.employee.updated', $employee, summary: __('hr.audit.updated', ['name' => $employee->auditLabel()], 'bn'), changes: Audit::diff($employee), business: (string) $employee->business_id);
        }
    }

    /** The employee behind a login, or null. */
    public static function behind(?Membership $membership): ?Employee
    {
        return $membership === null ? null : Employee::query()->withoutGlobalScope('business')->where('business_id', $membership->business_id)->where('membership_id', $membership->getKey())->first();
    }

    /** An account is deleted (M01.05): the employer's record stays, without the link to the login. */
    public static function forget(string $userId): void
    {
        DB::table('employees')->whereIn('membership_id', DB::table('memberships')->where('user_id', $userId)->select('id'))->update(['membership_id' => null, 'updated_at' => now()]);
    }

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    /** Inside a transaction that holds the business row. @param array<string, mixed> $data */
    private static function add(Business $business, Party $party, array $data, ?string $photo, string $userId, string $action = 'joined'): Employee
    {
        $have = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey())->first();

        if ($have !== null) {
            throw new HrException($have->isLeft() ? 'already_left' : 'already', ['name' => $have->auditLabel()], 'mobile');
        }

        // Opens a closed role too; the form offers the role only while HR or labour is on, and this page only opens while HR is.
        PartyRoles::open($party, 'worker');

        $row = new Employee;
        $row->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'number' => self::nextNumber($business), 'created_by' => $userId]);
        self::fill($row, $data, $photo);
        $row->save();
        $row->setRelation('party', $party);
        self::step($row, $action, $row->joined_on->toDateString(), null, $userId);
        Audit::record('hr.employee.created', $row, summary: __('hr.audit.'.($action === 'joined' ? 'created' : 'taken_over'), ['name' => $row->auditLabel()], 'bn'), meta: ['pay_kind' => $row->pay_kind], business: $business);

        return $row;
    }

    /** @param array<string, mixed> $data */
    private static function fill(Employee $row, array $data, ?string $photo): void
    {
        foreach (['post_id', 'section_id', 'shift_id', 'joined_on', 'pay_kind', 'emergency_name', 'emergency_relation', 'note', 'membership_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $row->setAttribute($field, $data[$field]);
            }
        }

        foreach (['nid', 'emergency_mobile'] as $field) {
            if (array_key_exists($field, $data)) {
                $row->setAttribute($field, $data[$field]);
            }
        }

        if ($photo !== null) {
            $row->photo_path = $photo;
        }

        $others = fn () => Employee::query()->withoutGlobalScope('business')->where('business_id', $row->business_id)->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))->with('party');

        if (filled($data['nid'] ?? null) && ($same = $others()->where('nid_hash', $row->getAttributes()['nid_hash'])->first()) !== null) {
            throw new HrException('nid_used', ['name' => $same->auditLabel()], 'nid');
        }

        if (filled($data['membership_id'] ?? null) && ($same = $others()->where('membership_id', $data['membership_id'])->first()) !== null) {
            throw new HrException('login_used', ['name' => $same->auditLabel()], 'membership_id');
        }
    }

    private static function step(Employee $row, string $action, string $day, ?string $note, string $userId): void
    {
        (new EmployeeStep)->forceFill(['business_id' => $row->business_id, 'employee_id' => $row->getKey(), 'action' => $action, 'on_day' => $day, 'note' => $note, 'user_id' => $userId, 'created_at' => now()])->save();
    }

    private static function nextNumber(Business $business): string
    {
        $stem = HrSettings::get('number_prefix').'-';
        $max = Employee::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pluck('number')
            ->map(fn ($n) => preg_match('/-(\d+)$/', (string) $n, $m) ? (int) $m[1] : 0)->max() ?? 0;

        return $stem.str_pad((string) ($max + 1), (int) HrSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }

    /** Run on the locked row; the caller's model gets the new values. */
    private static function under(Employee $employee, Closure $do): Employee
    {
        return DB::transaction(function () use ($employee, $do) {
            Business::query()->whereKey($employee->business_id)->lockForUpdate()->first();
            $row = Employee::query()->withoutGlobalScope('business')->whereKey($employee->getKey())->with(['party', 'business'])->lockForUpdate()->firstOrFail();
            $do($row);
            $employee->setRawAttributes($row->getAttributes(), true)->setRelations($row->getRelations());

            return $employee;
        });
    }

    /** The photo is written before the row; when the row is refused the file goes again. */
    private static function withPhoto(?UploadedFile $photo, Business $business, Closure $do): Employee
    {
        $path = $photo === null ? null : HrPhotos::store($photo, (string) $business->getKey());

        try {
            return $do($path);
        } catch (\Throwable $e) {
            HrPhotos::remove($path);

            throw $e;
        }
    }

    private static function plain(string $name): string
    {
        return mb_strtolower(preg_replace('/[\s.\-]+/u', '', $name) ?? $name);
    }
}
