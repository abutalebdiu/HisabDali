<?php

namespace App\Modules\Operations\Tests;

use App\Models\Account;
use App\Models\Schedule;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Loans\Support\Loans;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleJob;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Batch 21: the morning job really tells people (until then it only wrote in
 * the log): a loan's instalment before, on and after its day, once each; a
 * reminder is counted in the line of the day; a loan is not ticked off in the
 * list of tasks. Added by hand.
 */
class ReminderNewsTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Dhaka'));
        $this->seed(UnitSeeder::class);
        $this->owner = $this->signInOwner('farm');
        BusinessBooks::setUp($this->owner['business']);
    }

    private function loan(string $kind): void
    {
        $business = $this->owner['business'];
        $party = new Party;
        $party->forceFill(['business_id' => $business->id, 'name' => 'গ্রাম সমিতি'])->save();

        Loans::create($business, ['loan_kind' => $kind, 'party_id' => $party->id, 'started_on' => '2026-11-20', 'amount_paisa' => 1000000,
            'account_id' => (string) Account::withoutGlobalScope('business')->where('business_id', $business->id)->where('code', '1010')->value('id'),
            'plan' => ['freq' => 'monthly', 'instalment_paisa' => 500000, 'first_due_on' => '2026-11-25', 'count' => 2, 'remind_before_days' => 2]]);
    }

    private function told(string $type): array
    {
        return Notification::withoutGlobalScopes()->where('type', $type)->where('channel', 'in_app')->orderBy('created_at')->pluck('body')->all();
    }

    public function test_a_loan_instalment_is_told_before_on_and_after_its_day_once(): void
    {
        $this->loan('borrowing');

        foreach (['2026-11-22', '2026-11-23', '2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27'] as $day) {
            $this->travelTo(CarbonImmutable::parse($day.' 07:00:00', 'Asia/Dhaka'));
            ScheduleJob::run();
            ReminderJob::run();
        }

        $told = $this->told('loan.due');
        $this->assertCount(3, $told);
        $this->assertStringContainsString('২৫/১১/২০২৬ তারিখে দিতে হবে ৳৫,০০০', $told[0]);
        $this->assertStringContainsString('আজ দিতে হবে', $told[1]);
        $this->assertStringContainsString('দেওয়ার কথা ছিল', $told[2]);
        $this->assertSame([], $this->told('reminder.tasks_today'));
    }

    public function test_money_lent_is_told_as_money_to_come(): void
    {
        $this->loan('lending');
        $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00', 'Asia/Dhaka'));
        ReminderJob::run();

        $this->assertStringContainsString('আজ পাওয়ার কথা', $this->told('loan.due')[0]);
    }

    public function test_reminders_are_counted_in_one_line_and_a_loan_is_opened_not_ticked(): void
    {
        $this->loan('borrowing');

        foreach (['এক', 'দুই'] as $title) {
            $s = new Schedule;
            $s->forceFill(['business_id' => $this->owner['business']->id, 'schedule_type' => 'reminder', 'title' => $title, 'rule' => ['freq' => 'once'],
                'starts_on' => '2026-11-25', 'remind_before_days' => 0, 'attributes' => (object) [], 'status' => 'active'])->save();
            ScheduleEngine::generate($s);
        }

        $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00', 'Asia/Dhaka'));
        ReminderJob::run();
        ReminderJob::run();
        $this->assertSame(['আজ ২টি কাজ দেখার আছে।'], $this->told('reminder.tasks_today'));

        $loan = Schedule::query()->where('schedule_type', 'loan_due')->firstOrFail();
        $this->get(route('panel.tasks.index'))->assertOk()->assertSee(route('panel.loans.show', $loan->getAttribute('attributes')['loan_id'], false));
        $this->post(route('panel.tasks.done', $loan->occurrences()->orderBy('due_on')->firstOrFail()))->assertNotFound();
    }
}
