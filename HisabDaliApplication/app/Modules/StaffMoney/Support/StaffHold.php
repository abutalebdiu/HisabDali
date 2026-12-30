<?php

namespace App\Modules\StaffMoney\Support;

use App\Models\Business;
use App\Modules\Hr\Models\Employee;
use App\Modules\Ledger\Support\BooksLock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M79 One at a time for the money of an employee: everything that pays him,
 * gives or takes back an advance, or undoes a salary holds these rows first,
 * always in this order: the business (BooksLock, as the ledger does), their
 * parties by id (which payroll holds when it approves or undoes a sheet),
 * the employees by id, and the same people on the farm's list of workers,
 * which M07 holds when it pays a wage. Inside a transaction. Added by hand
 * (batch 19).
 */
final class StaffHold
{
    /**
     * @param  list<string>  $employeeIds
     * @return Collection<string, Employee> by employee id, of this business only
     */
    public static function people(Business|string $business, array $employeeIds): Collection
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        BooksLock::take($id); // batch 47: not shared, for entries in the books follow
        // NO KEY: the ledger and the attendance can still point to them.
        DB::table('parties')->where('business_id', $id)->whereIn('id', Employee::query()->withoutGlobalScope('business')->where('business_id', $id)->whereKey($employeeIds)->select('party_id'))->orderBy('id')->lock('for no key update')->pluck('id');
        $people = Employee::query()->withoutGlobalScope('business')->where('business_id', $id)->whereKey($employeeIds)->orderBy('id')->with(['party', 'business', 'membership.role'])->lock('for no key update')->get()
            ->keyBy(fn (Employee $e) => (string) $e->getKey());
        DB::table('labour_workers')->where('business_id', $id)->whereIn('party_id', $people->pluck('party_id')->all())->orderBy('id')->lockForUpdate()->pluck('id');

        return $people;
    }

    /** The next number of a kind in this business (EA-0007), one after the other; the letters do not count, so a series with new letters goes on after its old numbers. */
    public static function nextNumber(Business|string $business, string $table, string $prefix): string
    {
        $id = $business instanceof Business ? (string) $business->getKey() : $business;
        DB::select('select pg_advisory_xact_lock(hashtext(?))', [$table.'.'.$id]);
        $max = (int) DB::table($table)->where('business_id', $id)->selectRaw("max(substring(number from '[0-9]+$')::int) as n")->value('n');

        return $prefix.'-'.str_pad((string) ($max + 1), (int) StaffMoneySettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
