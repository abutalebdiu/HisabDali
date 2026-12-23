<?php

namespace App\Modules\TravelBookings\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\TravelBookings\Models\TravelBooking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M44.03 The instalments of a booking as a schedule (M41.03, type
 * travel_due), so that the calendar and the list of work show its days, as
 * M13.10 does it. The sums and days are agreed one by one, so the days are
 * written here and not made from a rule; the rule names only the first one.
 * A day is done when its instalment is paid, and open again when the money is
 * taken back. The schedule does not name the operation: that one ends with
 * the journey, while a customer may still owe. Added by hand (batch 27).
 */
final class DueSchedule
{
    public const TYPE = 'travel_due';

    /** Bring the days in step with the plan and the money. */
    public static function sync(TravelBooking $booking): void
    {
        $schedule = $booking->schedule_id ? Schedule::withoutGlobalScope('business')->find($booking->schedule_id) : null;
        $money = Payments::of($booking);

        // Nothing to come: a waiting booking pays nothing yet, a cancelled one nothing more.
        if ($money['left'] <= 0 || ! in_array($booking->state, TravelBooking::SEATED, true)) {
            $schedule === null || self::stop($schedule, $booking->state === TravelBooking::CANCELLED ? Schedule::CANCELLED : Schedule::COMPLETED);

            return;
        }

        $days = [];

        foreach ($money['rows'] as $row) {
            $days[$row['due_on']] = $row['left'] <= 0;
        }

        $first = array_key_first($days);
        $remind = BookingSettings::of($booking->relationLoaded('business') ? $booking->business : Business::query()->findOrFail($booking->business_id))['booking_remind_days'];
        $schedule ??= (new Schedule)->forceFill(['business_id' => $booking->business_id, 'schedule_type' => self::TYPE, 'party_id' => $booking->party_id, 'attributes' => ['generate_from' => $first, 'booking_id' => (string) $booking->getKey()], 'created_by' => $booking->created_by]);
        $schedule->forceFill([
            'title' => mb_substr(__('travel_bookings.schedule_title', ['name' => (string) $booking->party?->name, 'code' => $booking->number()], 'bn'), 0, 120),
            'rule' => ['freq' => 'once', 'interval' => 1], 'starts_on' => $first, 'remind_before_days' => $remind, 'status' => Schedule::ACTIVE,
        ]);
        $schedule->exists && $schedule->isDirty() && $schedule->forceFill(['version' => (int) $schedule->version + 1]);
        $schedule->save();
        $booking->schedule_id === $schedule->getKey() || $booking->forceFill(['schedule_id' => $schedule->getKey()])->save();

        $today = BookingSettings::today();
        $have = DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->get(['id', 'due_on', 'status'])->keyBy(fn (object $o) => substr((string) $o->due_on, 0, 10));

        foreach ($have as $day => $row) {
            if (! isset($days[$day])) {
                DB::table('schedule_occurrences')->where('id', $row->id)->delete();
            } elseif ($days[$day] && $row->status !== ScheduleOccurrence::DONE) {
                DB::table('schedule_occurrences')->where('id', $row->id)->update(['status' => ScheduleOccurrence::DONE, 'done_on' => $today, 'updated_at' => now()]);
            } elseif (! $days[$day] && ! in_array($row->status, [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED], true)) {
                DB::table('schedule_occurrences')->where('id', $row->id)->update(['status' => ScheduleEngine::reopenStatus($day, $today), 'done_on' => null, 'updated_at' => now()]);
            }
        }

        $new = array_diff(array_keys($days), $have->keys()->all());
        $new === [] || DB::table('schedule_occurrences')->insertOrIgnore(array_map(fn (string $day) => [
            'id' => (string) Str::uuid(), 'business_id' => $schedule->business_id, 'schedule_id' => $schedule->getKey(), 'due_on' => $day,
            'status' => $days[$day] ? ScheduleOccurrence::DONE : ScheduleEngine::reopenStatus($day, $today), 'done_on' => $days[$day] ? $today : null, 'created_at' => now(), 'updated_at' => now(),
        ], array_values($new)));
        ScheduleEngine::refreshNextDue($schedule);
    }

    /** All is paid, or the booking is cancelled: days that are not done are nobody's work any more. */
    private static function stop(Schedule $schedule, string $status): void
    {
        if (! in_array($schedule->status, [Schedule::ACTIVE, Schedule::PAUSED], true)) {
            return;
        }

        $schedule->forceFill(['status' => $status, 'version' => (int) $schedule->version + 1])->save();

        if ($status === Schedule::COMPLETED) {
            DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->where('due_on', '<=', BookingSettings::today())->where('status', '!=', ScheduleOccurrence::DONE)
                ->update(['status' => ScheduleOccurrence::DONE, 'done_on' => BookingSettings::today(), 'updated_at' => now()]);
        }

        DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->where('status', '!=', ScheduleOccurrence::DONE)->delete();
        ScheduleEngine::refreshNextDue($schedule);
    }
}
