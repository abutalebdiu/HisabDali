<?php

namespace App\Modules\Home\Tests;

use App\Modules\Budgets\Support\Alerts;
use App\Modules\Budgets\Support\Budgets;
use App\Modules\Loans\Support\Loans;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleJob;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Batch 33: the log and the notices of a mess (M54) and a landlord (M55) name no sum, no person and no bill either, and still reach who runs it. Added by hand (batch 33). */
class PrivateTypesQuietTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    public function test_a_mess(): void
    {
        $this->quiet('mess');
    }

    public function test_a_landlord(): void
    {
        $this->quiet('landlord');
    }

    /** Batch 34 (M56). */
    public function test_an_assistant(): void
    {
        $this->quiet('assistant');
    }

    private function quiet(string $type): void
    {
        $this->setUpHome($type);
        Budgets::save($this->home, '2026-12', null, [$this->homeAccount('5130') => 7531_00], null, $this->homeUserId);
        $this->homeEntry('expense', '5130', 7642_00);
        Alerts::run();
        Bills::save($this->home, null, ['name' => 'কিডনি হাসপাতাল', 'bill_kind' => 'other', 'expense_account_id' => $this->homeAccount('5290'), 'frequency' => 'monthly', 'day_of_month' => 24,
            'starts_on' => '2026-12-24', 'amount_kind' => 'fixed', 'amount_paisa' => 5432_00, 'due_after_days' => 2, 'remind_before_days' => 2, 'auto_create' => 'draft'], $this->homeUserId);
        BillScheduler::run('2026-12-24');
        BillScheduler::remind('2026-12-24');
        Loans::create($this->home, ['loan_kind' => 'borrowing', 'party_id' => $this->homeParty('জমিরুদ্দিন')->id, 'name' => 'হৃদরোগের ঋণ', 'started_on' => '2026-12-01', 'amount_paisa' => 9876_00, 'account_id' => $this->homeAccount('1010'), 'due_on' => '2026-12-24',
            'plan' => ['freq' => 'once', 'first_due_on' => '2026-12-24', 'instalment_paisa' => 9876_00, 'remind_before_days' => 3]], $this->homeUserId);
        ScheduleJob::run();
        ReminderJob::run();

        foreach (['budget.over', 'bill.due', 'loan.due'] as $notice) {
            $rows = DB::table('notifications')->where('business_id', $this->home->getKey())->where('type', $notice)->get();
            $this->assertNotEmpty($rows, $notice);
            // The page behind it opens for who gets it.
            $this->get(url((string) $rows->firstWhere('channel', 'in_app')->url))->assertOk();
        }
        foreach (['notifications', 'schedules', 'audit_logs'] as $table) {
            $all = Ids::without(json_encode(DB::table($table)->where('business_id', $this->home->getKey())->get(), JSON_UNESCAPED_UNICODE));

            foreach (['কিডনি', 'জমিরুদ্দিন', 'হৃদরোগ', '7531', '৭,৫৩১', '7,531', '7642', '৭,৬৪২', '7,642', '5432', '৫,৪৩২', '9876', '৯,৮৭৬', '৳ ', 'schedules.news', 'budgets.notice'] as $word) {
                $this->assertStringNotContainsString($word, $all, $table.': '.$word);
            }
        }
    }
}
