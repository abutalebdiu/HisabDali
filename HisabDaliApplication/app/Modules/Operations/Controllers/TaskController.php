<?php

namespace App\Modules\Operations\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleLinks;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M41.03 "আজকের কাজ / সামনের কাজ" (PG-A24 list view): open tasks and
 * reminders due today or overdue, and those of the next days, with "কাজ
 * লিখুন" (crop tasks open the field work form prefilled), "হয়ে গেছে"
 * (reminders) and "বাদ দিন". Written by hand. Each schedule type is shown
 * only to holders of its view key (FR-M06.04-10). No push is sent (the
 * Notifier stand-in, ReminderJob).
 */
class TaskController extends Controller
{
    /** Schedule type => view key. */
    public const VIEW_KEYS = [
        'crop_task' => 'agri.crop_cycle.schedule.view',
        'reminder' => 'core.operation.reminder.view',
        'lease_due' => 'agri.farm.lease.view',
        'loan_due' => 'core.ledger.loan.view',
        // Batch 21 (M13.10, M33.03): settled on their own pages (ScheduleLinks).
        'instalment_due' => 'core.ledger.instalment.view',
        'asset_service' => 'core.asset.service.view',
        'animal_care' => 'agri.livestock.unit.view',
        'care_task' => 'agri.livestock.plan.view',
        'dairy_breeding' => 'agri.livestock.unit.view',
        'travel_due' => 'service.travel.booking.view',
        'event_day' => 'service.events.booking.view', // batch 40 (M68.01)
        'vet_vaccine' => 'health.vet.vaccine.view', // batch 45 (M78.03)
        'garage_service' => 'service.garage.reminder.view', // batch 47 (M84.05)
        'home_saving_pay' => 'home.personal.saving.view',
        'home_saving_end' => 'home.personal.saving.view',
    ];

    /** Schedule type => key to act on its dates. */
    public const UPDATE_KEYS = [
        'crop_task' => 'agri.crop_cycle.schedule.update',
        'reminder' => 'core.operation.reminder.update',
        'lease_due' => 'agri.farm.lease.update',
        'loan_due' => 'core.ledger.loan.update',
        'instalment_due' => 'core.ledger.instalment.pay',
        'asset_service' => 'core.asset.service.record',
        'animal_care' => 'agri.livestock.record.create',
        'care_task' => 'agri.livestock.record.create',
        'dairy_breeding' => 'agri.livestock.record.create',
        'travel_due' => 'service.travel.money.receive',
        'event_day' => 'service.events.money.manage', // batch 40 (M68.01)
        'vet_vaccine' => 'health.vet.vaccine.record', // batch 45 (M78.03)
        'garage_service' => 'service.garage.reminder.manage', // batch 47 (M84.05)
        'home_saving_pay' => 'home.personal.saving.manage',
        'home_saving_end' => 'home.personal.saving.manage',
    ];

    public function index(Request $request): View
    {
        $types = self::visibleTypes();
        $days = max(1, min(60, (int) $request->query('days', 14)));
        $board = $types === [] ? ['today' => [], 'upcoming' => []] : ScheduleEngine::taskBoard((string) CurrentBusiness::id(), $days, ['schedule_types' => $types]);
        // Batch 47: a plot and a leased pond are one type with two keys.
        $board = array_map(fn (array $items) => array_values(array_filter($items, fn (array $i) => $i['schedule']->schedule_type !== 'lease_due' || Access::allows(self::keyOf($i['schedule'])))), $board);

        return view('operations::tasks.index', ['board' => $board, 'days' => $days]);
    }

    public function skip(Request $request, ScheduleOccurrence $occurrence): RedirectResponse
    {
        $schedule = $this->authorizeAct($occurrence);
        $reason = BanglaInput::text($request->input('reason'));

        try {
            ScheduleEngine::skip($occurrence, is_string($reason) ? $reason : null);
        } catch (OperationException $e) {
            return back()->with('error', $e->text());
        }

        return back()->with('success', __('schedules.msg.skipped', ['title' => $schedule->title, 'date' => Display::date($occurrence->due_on)]));
    }

    public function done(ScheduleOccurrence $occurrence): RedirectResponse
    {
        $schedule = $this->authorizeAct($occurrence);

        // A crop task is done by recording the work, so the cycle's history has it (FR-M41.02-04).
        if ($schedule->isCropTask() && $schedule->operation_id) {
            return redirect()->route('panel.activities.create', ['operation_id' => $schedule->operation_id, 'activity_type' => $schedule->activity_type, 'occurrence' => $occurrence->getKey()]);
        }

        try {
            ScheduleEngine::markDone($occurrence);
        } catch (OperationException $e) {
            return back()->with('error', $e->text());
        }

        return back()->with('success', __('schedules.msg.marked_done', ['title' => $schedule->title, 'date' => Display::date($occurrence->due_on)]));
    }

    /** @return list<string> */
    public static function visibleTypes(): array
    {
        return array_keys(array_filter(self::VIEW_KEYS, fn (string $key, string $type) => Access::allows($key) || ($type === 'lease_due' && Access::allows('agri.fishery.lease.view')), ARRAY_FILTER_USE_BOTH));
    }

    /** The key to see a schedule, or to act on its dates. */
    public static function keyOf(Schedule $schedule, bool $act = false): string
    {
        return match (true) {
            ScheduleLinks::isFishLease($schedule) => $act ? 'agri.fishery.lease.manage' : 'agri.fishery.lease.view',
            $act => self::UPDATE_KEYS[$schedule->schedule_type] ?? 'core.operation.reminder.update',
            default => self::VIEW_KEYS[$schedule->schedule_type] ?? 'core.operation.reminder.view',
        };
    }

    private function authorizeAct(ScheduleOccurrence $occurrence): Schedule
    {
        $schedule = $occurrence->schedule;
        abort_if($schedule === null, 404);
        abort_unless(Access::allows(self::keyOf($schedule, true)), 403);
        // Batch 21: a loan or an instalment is over when it is paid, a service when it is written down, never by a tick here.
        abort_if(ScheduleLinks::ownPage($schedule->schedule_type, $schedule), 404);

        return $schedule;
    }
}
