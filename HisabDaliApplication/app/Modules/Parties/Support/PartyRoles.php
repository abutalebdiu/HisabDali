<?php

namespace App\Modules\Parties\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M10.04 Closing and opening a party's roles (SRS R1 Part 4a FR-M10.04-01
 * to -05, BR-M10.04-01, -03).
 *
 * A role is never deleted: closing sets party_roles.archived_at, so the
 * party leaves that role's pickers and filters and every past entry
 * stays. Closing is refused while
 *  - it is the party's last open role (MSG-M10.04-07),
 *  - the party's balance on an account of that role is not ৳0.00
 *    (MSG-M10.04-03; PartiesSettings role_accounts), or
 *  - the role is still in use (MSG-M10.04-04): a plot held on lease or
 *    borga, a crop cycle not completed, a loan not settled, an active or
 *    paused schedule, a recurring bill (M13.13, when that table exists),
 *    a worker still on the labour list.
 * Opening is allowed at any time.
 */
final class PartyRoles
{
    /** Why the role cannot be closed now, or null when it can. */
    public static function closeRefusal(Party $party, string $role): ?PartyRoleException
    {
        $label = self::label($role);
        $open = PartyRole::query()->where('party_id', $party->getKey())->whereNull('archived_at')->pluck('role_key')->all();

        if (! in_array($role, $open, true)) {
            return null;
        }

        if (count($open) <= 1) {
            return new PartyRoleException('last_role', __('parties.role.last_role'), $role);
        }

        $balances = PartyBalances::byCode((string) $party->business_id, (string) $party->getKey(), PartiesSettings::roleAccounts($role));
        $owed = array_sum(array_map('abs', $balances));

        if ($owed !== 0) {
            return new PartyRoleException('has_balance', __('parties.role.archive_has_balance', [
                'role' => $label, 'name' => $party->name, 'amount' => Money::show($owed),
            ]), $role);
        }

        $uses = self::openUses($party, $role);

        if ($uses !== []) {
            return new PartyRoleException('in_use', __('parties.role.archive_in_use', [
                'name' => $party->name, 'uses' => implode(', ', $uses), 'role' => $label,
            ]), $role);
        }

        return null;
    }

    /**
     * Close a role (FR-M10.04-04).
     *
     * @throws PartyRoleException
     */
    public static function close(Party $party, string $role): void
    {
        DB::transaction(function () use ($party, $role) {
            // One close at a time per party, so two phones can't each close one of the last two roles.
            Party::withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->first();

            if ($refusal = self::closeRefusal($party, $role)) {
                throw $refusal;
            }

            $updated = PartyRole::query()->where('party_id', $party->getKey())->where('role_key', $role)
                ->whereNull('archived_at')->update(['archived_at' => now(), 'updated_at' => now()]);

            if ($updated > 0) {
                Audit::record('core.party.role.archived', $party,
                    summary: __('parties.audit.role_archived', ['name' => $party->name, 'role' => self::label($role, 'bn')], 'bn'),
                    changes: ['role_key' => ['old' => $role, 'new' => null]],
                    business: (string) $party->business_id);
            }
        });
    }

    /** Open a role again, or add it (FR-M10.04-04: at any time). Returns true when something changed. */
    public static function open(Party $party, string $role): bool
    {
        $row = PartyRole::query()->where('party_id', $party->getKey())->where('role_key', $role)->first();

        if ($row !== null && $row->archived_at === null) {
            return false;
        }

        // PartyRole::creating opens a closed row (with its audit event) instead of inserting.
        $party->allRoles()->create(['role_key' => $role]);

        if ($row === null) {
            Audit::record('core.party.role.added', $party,
                summary: __('parties.audit.role_added', ['name' => $party->name, 'role' => self::label($role, 'bn')], 'bn'),
                changes: ['role_key' => ['old' => null, 'new' => $role]],
                business: (string) $party->business_id);
        }

        return true;
    }

    /**
     * The party form's role list: open the wanted roles and close the
     * others. Every close is checked first; if one is refused nothing
     * changes and the refusals are thrown together.
     *
     * @param  list<string>  $wanted
     *
     * @throws PartyRoleException
     */
    public static function sync(Party $party, array $wanted): void
    {
        $wanted = array_values(array_unique($wanted));

        DB::transaction(function () use ($party, $wanted) {
            Party::withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->first();

            foreach ($wanted as $role) {
                self::open($party, $role);
            }

            $open = PartyRole::query()->where('party_id', $party->getKey())->whereNull('archived_at')->pluck('role_key')->all();
            $refusals = [];

            foreach (array_diff($open, $wanted) as $role) {
                if ($refusal = self::closeRefusal($party, $role)) {
                    $refusals[] = $refusal->getMessage();
                }
            }

            if ($refusals !== []) {
                throw new PartyRoleException('sync', implode(' ', $refusals));
            }

            foreach (array_diff($open, $wanted) as $role) {
                self::close($party, $role);
            }
        });

        $party->unsetRelation('roles')->unsetRelation('allRoles');
    }

    /** Roles from a form or a phone, without the private ones the person may not see; those the party has stay as they are (batch 29, M48.01). @param list<string> $wanted @return list<string> */
    public static function wanted(array $wanted, ?Party $party): array
    {
        $hidden = Party::hiddenRoles();

        return [...array_diff($wanted, $hidden), ...($party === null ? [] : array_intersect($party->roles()->pluck('role_key')->all(), $hidden))];
    }

    /**
     * Open uses of a role that block closing it (BR-M10.04-03), as short
     * names for MSG-M10.04-04. Tables of modules that are not installed
     * are skipped.
     *
     * @return list<string>
     */
    public static function openUses(Party $party, string $role): array
    {
        $businessId = (string) $party->business_id;
        $partyId = (string) $party->getKey();
        $uses = [];

        if ($role === 'landlord') {
            if (Schema::hasTable('assets')) {
                foreach (DB::table('assets')->where('business_id', $businessId)->where('owner_party_id', $partyId)
                    ->where('status', 'active')->whereIn('ownership', ['lease', 'borga'])->orderBy('code')->limit(5)->get(['code', 'name']) as $plot) {
                    $uses[] = $plot->code.' '.$plot->name;
                }
            }
            if (Schema::hasTable('operations')) {
                foreach (DB::table('operations')->where('business_id', $businessId)->where('party_id', $partyId)
                    ->where('operation_type', 'crop_cycle')->whereNotIn('status', ['completed', 'abandoned'])
                    ->whereNull('deleted_at')->orderBy('code')->limit(5)->pluck('code') as $code) {
                    $uses[] = $code;
                }
            }
        }

        if (in_array($role, ['lender', 'borrower'], true) && Schema::hasTable('loans')) {
            $kinds = $role === 'lender' ? ['borrowing', 'dadan_taken'] : ['lending', 'dadan_given'];
            foreach (DB::table('loans')->where('business_id', $businessId)->where('party_id', $partyId)
                ->where('status', 'active')->whereIn('loan_kind', $kinds)->orderBy('code')->limit(5)->pluck('code') as $code) {
                $uses[] = $code;
            }
        }

        if (in_array($role, ['customer', 'supplier'], true) && Schema::hasTable('schedules')) {
            foreach (DB::table('schedules')->where('business_id', $businessId)->where('party_id', $partyId)
                ->whereIn('status', ['active', 'paused'])->orderBy('title')->limit(5)->pluck('title') as $title) {
                $uses[] = $title;
            }
        }

        // M13.13 recurring bills (built in the same batch): a bill paid to this supplier or landlord.
        if (in_array($role, ['supplier', 'landlord'], true) && Schema::hasTable('recurring_bills')
            && Schema::hasColumn('recurring_bills', 'party_id') && Schema::hasColumn('recurring_bills', 'status')) {
            $name = Schema::hasColumn('recurring_bills', 'name') ? 'name' : (Schema::hasColumn('recurring_bills', 'title') ? 'title' : null);
            $bills = DB::table('recurring_bills')->where('business_id', $businessId)->where('party_id', $partyId)
                ->whereIn('status', ['active', 'paused'])->limit(5)->get();
            foreach ($bills as $bill) {
                $uses[] = $name ? (string) $bill->{$name} : __('parties.role.recurring_bill');
            }
        }

        if ($role === 'worker' && Schema::hasTable('labour_workers')
            && DB::table('labour_workers')->where('business_id', $businessId)->where('party_id', $partyId)->whereNull('archived_at')->exists()) {
            $uses[] = __('parties.role.labour_list');
        }

        // Batch 18 (M79.01): somebody still on the list of employees.
        if ($role === 'worker' && Schema::hasTable('employees')
            && DB::table('employees')->where('business_id', $businessId)->where('party_id', $partyId)->where('state', '!=', 'left')->exists()) {
            $uses[] = __('hr.nav.employees');
        }

        // Batch 26 (M42.01): somebody still on the staff of the salon.
        if ($role === 'worker' && Schema::hasTable('salon_staff')
            && DB::table('salon_staff')->where('business_id', $businessId)->where('party_id', $partyId)->where('active', true)->exists()) {
            $uses[] = __('salon_services.staff.title');
        }

        // Batch 47 (M84.04): a supplier who takes work by the job in a garage.
        if ($role === 'supplier' && \App\Modules\GarageMechanics\Support\Mechanics::holds($businessId, $partyId)) {
            $uses[] = (string) __('garage_mechanics.title');
        }

        // Batch 21 (M37.02): somebody who still drives, or stands guarantee for a driver.
        if ($role === 'driver' && Schema::hasTable('drivers')
            && DB::table('drivers')->where('business_id', $businessId)->where('party_id', $partyId)->where('status', 'active')->exists()) {
            $uses[] = __('drivers.errors.list');
        }
        if ($role === 'guarantor' && Schema::hasTable('driver_guarantors')
            && DB::table('driver_guarantors')->join('drivers', 'drivers.id', '=', 'driver_guarantors.driver_id')->where('driver_guarantors.business_id', $businessId)->where('driver_guarantors.party_id', $partyId)->where('drivers.status', 'active')->exists()) {
            $uses[] = __('drivers.parts.guarantors');
        }

        // Batch 30 (M49.01): a member of an association with savings, shares, a loan or a saving that runs, as on its own page.
        if ($role === 'member') {
            foreach (array_keys(\App\Modules\CoopMembers\Support\Leaving::open($party)) as $what) {
                $uses[] = (string) __('coop_members.open.'.$what);
            }

            // Batch 33 (M54.01): somebody who lives in the mess now.
            if (\App\Modules\MessPeople\Support\Members::lives($partyId)) {
                $uses[] = (string) __('mess_people.members.now');
            }
        }

        // Batch 33 (M55.01): a tenant who lives in a unit now.
        if ($role === 'tenant' && Schema::hasTable('rent_tenancies')) {
            $uses = [...$uses, ...\App\Modules\Tenants\Support\Tenancies::holding($businessId, $partyId)];
        }

        // Batch 43 (M73.01, M74.02): a guardian whose children are students now: class and roll, never a name.
        if ($role === 'guardian' && Schema::hasTable('edu_students')) {
            $uses = [...$uses, ...\App\Modules\EduStudents\Support\Students::holding($businessId, $partyId)];
        }

        return array_values(array_unique($uses));
    }

    /** "ক্রেতা" for customer, in the page language (or the one given). */
    public static function label(string $role, ?string $locale = null): string
    {
        return (string) __('parties.roles.'.$role, [], $locale);
    }

    /** Roles of the party whose module is off now (FR-M10.04-02, MSG-M10.04-06). @return list<string> */
    public static function moduleOff(Party $party, Business $business): array
    {
        $offered = Party::offeredRoles($business);

        return array_values(array_filter($party->roleKeys(), fn ($r) => ! in_array($r, $offered, true)));
    }
}
