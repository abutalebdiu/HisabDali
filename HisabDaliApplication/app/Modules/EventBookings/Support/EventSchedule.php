<?php

namespace App\Modules\EventBookings\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\Operations\Support\ScheduleEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M68.01 The day of an event as a schedule (M41.03, type event_day), so that
 * the calendar and the list of work show it, as TravelBookings\Support\
 * DueSchedule does it. One day; done when the event is billed, gone when it
 * is called off. Its news are of EventNews: numbers, no names. Added by hand
 * (batch 40).
 */
final class EventSchedule
{
    public const TYPE = 'event_day';

    /** Bring the day in step with the booking; inside a transaction that has its lock. */
    public static function sync(EventBooking $booking): void
    {
        $schedule = $booking->schedule_id ? Schedule::withoutGlobalScope('business')->find($booking->schedule_id) : null;

        if (! $booking->isStanding() || $booking->state === EventBooking::CANCELLED) {
            $schedule === null || self::stop($schedule);

            return;
        }

        $day = $booking->event_on->toDateString();
        $done = $booking->state === EventBooking::DONE;
        $today = EventBooking::today();
        $schedule ??= (new Schedule)->forceFill(['business_id' => $booking->business_id, 'schedule_type' => self::TYPE, 'party_id' => $booking->party_id, 'attributes' => ['generate_from' => $day, 'booking_id' => (string) $booking->getKey()], 'created_by' => $booking->created_by]);
        $schedule->forceFill([
            'title' => mb_substr(__('event_bookings.schedule_title', ['title' => $booking->title, 'code' => $booking->code()], 'bn'), 0, 120), 'rule' => ['freq' => 'once', 'interval' => 1], 'starts_on' => $day,
            'remind_before_days' => EventSettings::of($booking->relationLoaded('business') ? $booking->business : Business::query()->findOrFail($booking->business_id))['remind_days'], 'status' => $done ? Schedule::COMPLETED : Schedule::ACTIVE,
        ]);
        $schedule->exists && $schedule->isDirty() && $schedule->forceFill(['version' => (int) $schedule->version + 1]);
        $schedule->save();
        $booking->schedule_id === $schedule->getKey() || $booking->forceFill(['schedule_id' => $schedule->getKey()])->save();

        DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->where('due_on', '!=', $day)->delete();
        $status = $done ? ScheduleOccurrence::DONE : ScheduleEngine::reopenStatus($day, $today);
        $have = DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->first(['id', 'status']);

        if ($have === null) {
            DB::table('schedule_occurrences')->insertOrIgnore(['id' => (string) Str::uuid(), 'business_id' => $schedule->business_id, 'schedule_id' => $schedule->getKey(), 'due_on' => $day, 'status' => $status, 'done_on' => $done ? $today : null, 'created_at' => now(), 'updated_at' => now()]);
        } elseif (($have->status === ScheduleOccurrence::DONE) !== $done) {
            DB::table('schedule_occurrences')->where('id', $have->id)->update(['status' => $status, 'done_on' => $done ? $today : null, 'updated_at' => now()]);
        }

        ScheduleEngine::refreshNextDue($schedule);
    }

    /** Called off: the day is nobody's work any more. */
    private static function stop(Schedule $schedule): void
    {
        $schedule->status === Schedule::CANCELLED || $schedule->forceFill(['status' => Schedule::CANCELLED, 'version' => (int) $schedule->version + 1])->save();
        DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey())->where('status', '!=', ScheduleOccurrence::DONE)->delete();
        ScheduleEngine::refreshNextDue($schedule);
    }
}
