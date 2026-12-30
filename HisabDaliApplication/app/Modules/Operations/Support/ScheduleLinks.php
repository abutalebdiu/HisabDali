<?php

namespace App\Modules\Operations\Support;

use App\Models\Schedule;
use Illuminate\Support\Facades\Route;

/**
 * M41.03 Where a schedule is looked at and settled. Plans and reminders have
 * the Operations pages; an instalment, a lease or a service of an asset
 * belongs to its own record, which the module that made the schedule names
 * in "attributes" (loan_id, plan_id, service_id) or by asset_id. Added by
 * hand (batch 21).
 */
final class ScheduleLinks
{
    /** schedule type => [route, name in attributes, or null for the schedule's asset] */
    private const PAGES = [
        'loan_due' => ['panel.loans.show', 'loan_id'],
        'instalment_due' => ['panel.instalments.show', 'plan_id'],
        'asset_service' => ['panel.asset_services.show', 'service_id'],
        'lease_due' => ['panel.plots.show', null],
        // Batch 25 (M30.02): the record that named the next day.
        'animal_care' => ['panel.livestock.records.show', 'livestock_record_id'],
        // Batch 35 (M57.03): a day of a vaccine plan.
        'care_task' => ['panel.care_plans.tasks.show', 'care_task_id'],
        // Batch 35 (M58.03): the days of a cow.
        'dairy_breeding' => ['panel.dairy_breeding.show', 'livestock_unit_id'],
        // Batch 27 (M44.03): the instalments of a journey.
        'travel_due' => ['panel.travel_bookings.show', 'booking_id'],
        // Batch 40 (M68.01): the day of an event.
        'event_day' => ['panel.event_bookings.show', 'booking_id'],
        // Batch 45 (M78.03): the next day of a vaccine at a vet clinic.
        'vet_vaccine' => ['panel.vet_vaccines.show', 'vet_vaccine_id'],
        // Batch 47 (M84.05): the next service of a customer's vehicle.
        'garage_service' => ['panel.garage_reminders.show', 'garage_reminder_id'],
        // Batch 32 (M52.03): savings of a home.
        'home_saving_pay' => ['panel.home_savings.show', 'saving_id'],
        'home_saving_end' => ['panel.home_savings.show', 'saving_id'],
        // Batch 34 (M56.03): regular work of the to-do list.
        'my_task' => ['panel.my_tasks.show', 'my_task_id'],
    ];

    /** Path of the page (no host), or null when there is none. */
    public static function url(Schedule $schedule): ?string
    {
        [$route, $key] = self::PAGES[$schedule->schedule_type] ?? ['panel.schedules.show', false];
        // Batch 32 (M52.04): a home has pages of its own for money lent and borrowed.
        $schedule->schedule_type === 'loan_due' && \App\Modules\Home\Support\Home::is((string) $schedule->business_id) && $route = 'panel.home_lending.show';
        // Batch 47 (M85.01): the lease of a pond has a page of its own.
        self::isFishLease($schedule) && [$route, $key] = ['panel.fish_leases.show', 'fish_lease_id'];
        $id = match ($key) {
            false => $schedule->getKey(),
            null => $schedule->asset_id,
            default => ((array) $schedule->getAttribute('attributes'))[$key] ?? null,
        };

        return $id && Route::has($route) ? route($route, $id, false) : null;
    }

    /** Batch 47 (M85.01): is this the money of a leased pond? It is seen and written with keys of its own (agri.fishery.lease.*), unlike the rent of a plot. */
    public static function isFishLease(Schedule $schedule): bool
    {
        return $schedule->schedule_type === 'lease_due' && isset(((array) $schedule->getAttribute('attributes'))['fish_lease_id']);
    }

    /** Is a date of this type settled on its own page (paid, serviced), so that nobody ticks it off in the list? */
    public static function ownPage(string $type, ?Schedule $schedule = null): bool
    {
        return ($schedule !== null && self::isFishLease($schedule)) || in_array($type, (array) OperationSettings::get('schedule.own_page'), true);
    }

    /** Types that are nobody's task and send no news (the daily target of a driver). @return list<string> */
    public static function quiet(): array
    {
        return array_values((array) OperationSettings::get('schedule.quiet_types'));
    }
}
