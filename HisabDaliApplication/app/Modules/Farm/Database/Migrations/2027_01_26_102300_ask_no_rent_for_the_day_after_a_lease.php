<?php

use App\Models\Schedule;
use App\Modules\Operations\Support\ScheduleEngine;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M05.03 Rent paid ahead was asked for once more on the day after the lease
 * of a plot. Reminders that run lose that one day; a plot whose only date it
 * is (all of the lease is paid) keeps it, as the next term's rent. Dates that
 * are done or past stay, and no money is touched. The lease of ponds has days
 * of its own and never had that one. Added by hand (batch 51).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $days = DB::table('schedules as s')->join('assets as a', 'a.id', '=', 's.asset_id')->where('s.schedule_type', 'lease_due')->whereIn('s.status', ['active', 'paused'])->whereColumn('s.starts_on', '<', 's.ends_on')
            ->whereRaw("s.attributes->>'fish_lease_id' IS NULL AND coalesce(a.attributes->>'rent_timing', 'advance') = 'advance' AND a.attributes->>'lease_to' = to_char(s.ends_on - 1, 'YYYY-MM-DD')")->orderBy('s.id')->pluck('s.ends_on', 's.id');

        foreach ($days as $id => $day) {
            DB::transaction(function () use ($id, $day) {
                DB::table('schedule_occurrences')->where('schedule_id', $id)->where('status', 'pending')->where('due_on', $day)->where('due_on', '>=', now('Asia/Dhaka')->toDateString())->delete();
                DB::table('schedules')->where('id', $id)->update(['ends_on' => DB::raw('ends_on - 1'), 'updated_at' => now()]);
                ScheduleEngine::refreshNextDue(Schedule::query()->withoutGlobalScope('business')->findOrFail($id));
            });
        }
    }

    public function down(): void
    {
        // The day after a lease was a fault: it is not asked for again.
    }
};
