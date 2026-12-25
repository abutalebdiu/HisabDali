<?php

namespace App\Modules\RecurringBills\Support;

use App\Models\Business;
use App\Modules\Billing\Support\Subscriptions;
use App\Modules\Home\Support\Home;
use App\Modules\Notifications\Support\Notify;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M13.13 The daily bill job (BR-M13.13-01 to -03), 06:00 Asia/Dhaka.
 * Added by hand. Register in routes/console.php:
 *
 *     Schedule::call(fn () => \App\Modules\RecurringBills\Support\BillScheduler::run())
 *         ->dailyAt('06:00')->timezone('Asia/Dhaka')->name('recurring-bills')->withoutOverlapping();
 *
 * 1. Runs: for every active bill, one recurring_bill_runs row per due date
 *    up to today that has no run yet (unique bill + date, so a second run
 *    of the job, or the same month, never makes another). A bill started in
 *    the past makes only its latest catch_up_max runs. A `payable` bill with
 *    a fixed amount posts its EX voucher due to the party at once
 *    (origin system); a variable one waits for the amount.
 * 2. Status: open runs are read again from their vouchers; the day after
 *    the last date a run turns overdue.
 * 3. Reminders in the app and on the phone (Notify, M22.02) to the people who
 *    may see bills: remind_before_days before the last date (MSG-M13.13-01),
 *    again on the last date, and when it is overdue (MSG-M13.13-02), each once
 *    and stamped on the run. Until batch 21 these were only written in the log.
 *
 * One bill that fails (a closed heading, a locked period ...) is logged
 * and skipped; the others go on.
 */
final class BillScheduler
{
    /** @return array{runs: int, bills_posted: int, failed: int, reminders: int, overdue: int} */
    public static function run(?string $today = null): array
    {
        $today ??= BillSettings::today();
        $counts = ['runs' => 0, 'bills_posted' => 0, 'failed' => 0, 'reminders' => 0, 'overdue' => 0];

        RecurringBill::withoutGlobalScope('business')->where('active', true)
            // Batch 34: a bill that is made ahead of its date (ahead_days) comes before that day.
            ->whereRaw('starts_on <= ?::date + ahead_days', [$today])
            // Batch 11 (M32.06): no new entries for a limited business; its latest bills are made the morning after it pays.
            ->whereNotIn('business_id', Subscriptions::limitedIds())
            ->orderBy('business_id')->orderBy('id')
            ->chunkById(200, function ($bills) use ($today, &$counts) {
                foreach ($bills as $bill) {
                    $made = self::makeRuns($bill, $today);
                    foreach (['runs', 'bills_posted', 'failed'] as $k) {
                        $counts[$k] += $made[$k];
                    }
                }
            });

        $reminded = self::remind($today);
        $counts['reminders'] = $reminded['reminders'];
        $counts['overdue'] = $reminded['overdue'];

        Log::info('recurring_bills.job', ['date' => $today] + $counts);

        return $counts;
    }

    /**
     * The runs of one bill due up to today (also called right after a bill
     * is saved, so a bill due today shows at once).
     *
     * @return array{runs: int, bills_posted: int, failed: int}
     */
    public static function makeRuns(RecurringBill $bill, ?string $today = null): array
    {
        $today ??= BillSettings::today();
        $out = ['runs' => 0, 'bills_posted' => 0, 'failed' => 0];

        if (! $bill->active) {
            return $out;
        }

        $last = RecurringBillRun::withoutGlobalScope('business')->where('recurring_bill_id', $bill->getKey())->max('bill_date');
        $last = $last ? CarbonImmutable::parse((string) $last)->toDateString() : null;
        $dates = BillDates::between(self::schedule($bill), $last, CarbonImmutable::parse($today)->addDays((int) $bill->ahead_days)->toDateString());
        $dates = array_slice($dates, -max(1, (int) BillSettings::get('catch_up_max')));

        foreach ($dates as $date) {
            try {
                $run = DB::transaction(function () use ($bill, $date) {
                    $existing = RecurringBillRun::withoutGlobalScope('business')
                        ->where('recurring_bill_id', $bill->getKey())->where('bill_date', $date)->first();

                    if ($existing) {
                        return null;
                    }

                    $billDate = CarbonImmutable::parse($date);
                    $lastDate = $billDate->addDays((int) $bill->due_after_days);

                    $run = new RecurringBillRun;
                    $run->forceFill([
                        'business_id' => $bill->business_id,
                        'recurring_bill_id' => $bill->getKey(),
                        'name' => $bill->name,
                        'auto_create' => $bill->auto_create,
                        'bill_date' => $date,
                        'last_date' => $lastDate->toDateString(),
                        'remind_on' => $lastDate->subDays((int) $bill->remind_before_days + (int) $bill->ahead_days)->toDateString(),
                        'amount_paisa' => $bill->runAmount(),
                        'status' => RecurringBillRun::DUE,
                        'meta' => array_filter(['estimated_paisa' => $bill->estimated_paisa, 'template_version' => $bill->version]),
                    ])->save();

                    return $run;
                });
            } catch (\Throwable $e) {
                $out['failed']++;
                Log::warning('recurring_bills.run_failed', ['bill_id' => $bill->getKey(), 'date' => $date, 'error' => $e->getMessage()]);

                continue;
            }

            if ($run === null) {
                continue;
            }

            $out['runs']++;

            if ($bill->isPayable() && $bill->isFixed()) {
                try {
                    Bills::postBill($run, (int) $bill->amount_paisa, $bill->created_by, 'system');
                    $out['bills_posted']++;
                } catch (\Throwable $e) {
                    // The run stays due; the person can post it from the bills page.
                    $out['failed']++;
                    Log::warning('recurring_bills.post_failed', ['run_id' => $run->getKey(), 'error' => $e->getMessage()]);
                }
            }
        }

        return $out;
    }

    /**
     * Overdue turns and reminders of every open run.
     *
     * @return array{reminders: int, overdue: int}
     */
    public static function remind(string $today): array
    {
        $counts = ['reminders' => 0, 'overdue' => 0];

        RecurringBillRun::withoutGlobalScope('business')->open()
            ->where('remind_on', '<=', $today)
            ->orderBy('id')
            ->chunkById(200, function ($runs) use ($today, &$counts) {
                foreach ($runs as $run) {
                    $wasOverdue = $run->overdue_at !== null;
                    Bills::sync($run, null, $today);

                    if (! $run->isOpen()) {
                        continue;
                    }

                    $last = $run->last_date->toDateString();
                    $stamp = [];

                    if ($run->status === RecurringBillRun::OVERDUE && ! $wasOverdue) {
                        self::notify($run, 'recurring_bills.msg.overdue', $today);
                        $counts['overdue']++;
                    } elseif ($last === $today && $run->last_day_reminded_at === null) {
                        self::notify($run, 'recurring_bills.msg.due_soon', $today);
                        $stamp['last_day_reminded_at'] = now();
                        $counts['reminders']++;
                    } elseif ($last > $today && $run->reminded_at === null) {
                        self::notify($run, 'recurring_bills.msg.due_soon', $today);
                        $stamp['reminded_at'] = now();
                        $counts['reminders']++;
                    }

                    if ($stamp !== []) {
                        $run->forceFill($stamp)->save();
                    }
                }
            });

        return $counts;
    }

    /** The people who may see bills hear of it in the app and on the phone (M22.02); each date of a bill once for each kind of news. */
    private static function notify(RecurringBillRun $run, string $key, string $today): void
    {
        $business = Business::query()->find($run->business_id);

        if ($business === null) {
            return;
        }

        // Batch 32: at home the name of a bill can say "hospital" or "loan of Rahim"; the notice says only the day.
        $home = Home::isPrivate($business);

        Notify::send($business, null, 'bill.due', [
            'title_key' => 'recurring_bills.msg.title', 'body_key' => $home ? $key.'_home' : $key,
            ...($home ? [] : ['name' => $run->name]), 'date' => $run->last_date,
            '_dedupe' => $run->getKey().':'.($key === 'recurring_bills.msg.overdue' ? 'late' : ($run->last_date->toDateString() === $today ? 'today' : 'before')),
            '_push_dedupe' => $run->business_id.':bills:'.$today,
            '_subject_type' => 'recurring_bill_run',
            '_subject_id' => (string) $run->getKey(),
        ], $business->type === 'assistant' // batch 34 (M56.01): the simple page
            ? route('panel.my_bills.show', $run->recurring_bill_id, false) : route('panel.recurring_bills.show', $run->recurring_bill_id, false));
    }

    /** The schedule fields BillDates reads. */
    public static function schedule(RecurringBill $bill): array
    {
        return [
            'frequency' => $bill->frequency,
            'starts_on' => $bill->starts_on->toDateString(),
            'ends_on' => $bill->ends_on?->toDateString(),
            'day_of_month' => $bill->day_of_month,
            'month_of_year' => $bill->month_of_year,
            'interval_days' => $bill->interval_days,
        ];
    }
}
