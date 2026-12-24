<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Controllers\TaskController;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleLinks;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Support\Access\Access;
use Carbon\CarbonImmutable;

/**
 * M52.01 "সামনে যা আছে": bills to pay (M13.13) and dated reminders (M41.03;
 * savings and money lent or borrowed too, once they have a schedule) of the
 * next days, late ones first, each only for who may see it. Reads only.
 * Added by hand (batch 32).
 */
final class SoonList
{
    /** @return list<array{day: string, title: string, sum: ?string, late: bool, url: ?string}> */
    public static function of(Business $business): array
    {
        $today = LedgerReport::today();
        $days = (int) HomeMoneySettings::get('soon_days');
        $out = [];

        if (Access::allows('core.ledger.bill.view')) {
            foreach (RecurringBillRun::withoutGlobalScope('business')->where('business_id', $business->getKey())->open()
                ->where('last_date', '<=', CarbonImmutable::parse($today)->addDays($days)->toDateString())->orderBy('last_date')->limit((int) HomeMoneySettings::get('soon_max'))->get() as $run) {
                $day = $run->last_date->format('Y-m-d');
                $out[] = ['day' => $day, 'title' => (string) $run->name, 'sum' => $run->amount_paisa ? Money::show(max(0, $run->amount_paisa - $run->paid_paisa)) : null, 'late' => $day < $today,
                    'url' => Access::allows('core.ledger.bill.pay') ? route('panel.recurring_bills.runs.pay', $run) : route('panel.recurring_bills.show', $run->recurring_bill_id)];
            }
        }

        $types = TaskController::visibleTypes();
        $board = $types === [] ? ['today' => [], 'upcoming' => []] : ScheduleEngine::taskBoard((string) $business->getKey(), $days, ['schedule_types' => $types]);

        foreach ([...$board['today'], ...$board['upcoming']] as $item) {
            $out[] = ['day' => $item['due_on'], 'title' => (string) $item['schedule']->title, 'sum' => null, 'late' => $item['due_on'] < $today, 'url' => ScheduleLinks::url($item['schedule'])];
        }

        usort($out, fn (array $a, array $b) => $a['day'] <=> $b['day']);

        return array_slice($out, 0, (int) HomeMoneySettings::get('soon_max'));
    }
}
