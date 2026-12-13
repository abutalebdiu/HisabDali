<?php

namespace App\Modules\Operations\Tests;

use App\Models\Account;
use App\Models\Activity;
use App\Models\Asset;
use App\Models\Crop;
use App\Models\JournalLine;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\CropCycles\Support\CropCycleService;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Operations\Support\ScheduleJob;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M41.02 field work and M41.03 tasks: the first work starts a planned cycle
 * (MSG-M41.02-05), a paid cost posts Dr the activity's head / Cr cash with
 * the cycle and plot as dimensions, an unpaid cost posts nothing, cancel
 * reverses and frees the task date, own entries of today only for
 * data_entry, the work outside the cycle's plot is refused (seedbed
 * excepted), a reminder makes its dates, the daily job marks missed dates,
 * the task page shows today's and coming dates. Written by hand, not run
 * yet (no vendor/ in the build box). Needs the agri.crop_cycle and
 * core.operation permission rows (SHARED CHANGES).
 */
class ActivityAndScheduleTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    private Asset $plot;

    private Operation $cycle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Dhaka'));
        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        $this->seed(AssetTypeSeeder::class);
        $this->seed(CropSeeder::class);
        $this->owner = $this->signInOwner('farm');
        $business = $this->owner['business'];
        $this->plot = AssetRegister::create('land', ['name' => 'উত্তরের জমি', 'ownership' => 'own', 'area_value' => 33, 'area_unit' => 'decimal'], [], $business);
        $this->cycle = CropCycleService::save($business, [
            'asset_id' => $this->plot->getKey(),
            'crop_id' => (string) Crop::query()->where('key', 'potato')->value('id'),
            'season_key' => 'rabi',
            'planned_start_on' => '2026-11-20',
            'area_value' => '33',
            'area_unit' => 'decimal',
        ], null, (string) $this->owner['user']->getKey());
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')
            ->where('business_id', $this->owner['business']->getKey())->where('code', $code)->value('id');
    }

    private function net(string $code): int
    {
        $q = JournalLine::withoutGlobalScope('business')->where('account_id', $this->account($code));

        return (int) (clone $q)->sum('debit') - (int) $q->sum('credit');
    }

    private function record(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.activities.store'), array_replace([
            'operation_id' => $this->cycle->getKey(),
            'activity_type' => 'land_preparation',
            'done_on' => '2026-11-20',
            'cost' => '১৫০০',
            'pay' => '1',
        ], $changes));
    }

    public function test_the_first_work_starts_the_cycle_and_a_paid_cost_posts(): void
    {
        $this->record()->assertSessionHasNoErrors()->assertRedirect()->assertSessionHas('info');

        $this->assertSame('active', $this->cycle->refresh()->status);
        $this->assertSame('2026-11-20', $this->cycle->starts_on->toDateString());

        $activity = Activity::withoutGlobalScope('business')->firstOrFail();
        $this->assertNotNull($activity->entry_id);
        $this->assertSame(150000, $this->net('5160'));
        $this->assertSame(-150000, $this->net('1010'));
        $this->assertSame(2, JournalLine::withoutGlobalScope('business')->where('operation_id', $this->cycle->getKey())->where('asset_id', $this->plot->getKey())->count());
    }

    public function test_a_cost_not_paid_now_is_information_only(): void
    {
        $this->record(['pay' => null])->assertSessionHasNoErrors();

        $activity = Activity::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame(150000, (int) $activity->cost_paisa);
        $this->assertNull($activity->entry_id);
        $this->assertSame(0, $this->net('5160'));
    }

    public function test_paid_without_an_amount_is_refused(): void
    {
        $this->record(['cost' => ''])->assertSessionHasErrors('cost');
    }

    public function test_cancel_reverses_the_entry_and_frees_the_task_date(): void
    {
        $schedule = new Schedule;
        $schedule->forceFill([
            'business_id' => $this->owner['business']->getKey(), 'schedule_type' => 'crop_task', 'title' => 'জমি চাষ',
            'operation_id' => $this->cycle->getKey(), 'activity_type' => 'land_preparation',
            'rule' => ['freq' => 'once'], 'starts_on' => '2026-11-20', 'status' => 'active',
            'attributes' => ['generate_from' => '2026-11-20'],
        ])->save();
        ScheduleEngine::generate($schedule);
        $occurrence = ScheduleOccurrence::withoutGlobalScope('business')->firstOrFail();

        $this->record(['schedule_occurrence_id' => $occurrence->getKey()])->assertSessionHasNoErrors();
        $this->assertSame('done', $occurrence->refresh()->status);
        $activity = Activity::withoutGlobalScope('business')->firstOrFail();

        $this->post(route('panel.activities.cancel', $activity), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('panel.activities.cancel', $activity), ['reason' => 'ভুল চক্রে লেখা হয়েছিল'])->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $activity->refresh()->status);
        $this->assertSame(0, $this->net('5160'));
        $this->assertSame('pending', $occurrence->refresh()->status);
        $this->assertNull($occurrence->done_activity_id);
    }

    public function test_work_on_another_plot_is_refused_except_a_seedbed(): void
    {
        $other = AssetRegister::create('land', ['name' => 'বীজতলার জমি', 'ownership' => 'own', 'area_value' => 5, 'area_unit' => 'decimal'], [], $this->owner['business']);

        $this->record(['activity_type' => 'weeding', 'asset_id' => $other->getKey(), 'pay' => null])->assertSessionHasErrors('asset_id');
        $this->record(['activity_type' => 'seedbed', 'asset_id' => $other->getKey(), 'qty' => '২', 'unit' => 'decimal', 'pay' => null])->assertSessionHasNoErrors();
    }

    public function test_irrigation_hours_over_the_warning_ask_first(): void
    {
        $this->record(['activity_type' => 'irrigation', 'qty' => '30', 'unit' => 'hour', 'pay' => null])->assertSessionHas('warnings');
        $this->assertSame(0, Activity::withoutGlobalScope('business')->count());

        $this->record(['activity_type' => 'irrigation', 'qty' => '30', 'unit' => 'hour', 'pay' => null, 'confirm_checks' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, Activity::withoutGlobalScope('business')->count());
    }

    public function test_data_entry_edits_only_its_own_entries_of_today_and_cannot_cancel(): void
    {
        $clerk = $this->signInStaff($this->owner['business'], 'data_entry');
        $this->record(['pay' => null])->assertSessionHasNoErrors();
        $activity = Activity::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame((string) $clerk->getKey(), (string) $activity->created_by);

        $this->get(route('panel.activities.edit', $activity))->assertOk();
        $this->post(route('panel.activities.cancel', $activity), ['reason' => 'ভুল চক্রে লেখা হয়েছিল'])->assertForbidden();

        $this->travelTo(CarbonImmutable::parse('2026-11-21 10:00:00', 'Asia/Dhaka'));
        $this->get(route('panel.activities.edit', $activity))->assertRedirect(route('panel.activities.show', $activity));
    }

    public function test_a_weekly_reminder_makes_its_dates_and_the_jobs_run(): void
    {
        $this->post(route('panel.schedules.store'), [
            'schedule_type' => 'reminder',
            'title' => 'পাম্পের ডিজেল কিনুন',
            'freq' => 'weekly',
            'interval' => '১',
            'by_weekday' => ['sat'],
            'starts_on' => '2026-11-20',
            'remind_before_days' => '১',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $schedule = Schedule::withoutGlobalScope('business')->where('schedule_type', 'reminder')->firstOrFail();
        $this->assertSame('2026-11-21', $schedule->next_due_on->toDateString());
        $this->assertGreaterThanOrEqual(8, ScheduleOccurrence::withoutGlobalScope('business')->where('schedule_id', $schedule->getKey())->count());

        $this->get(route('panel.tasks.index'))->assertOk()->assertSee('পাম্পের ডিজেল কিনুন');

        // Five days on, the 21/11 date is still open; after the missed days it is missed.
        $this->travelTo(CarbonImmutable::parse('2026-11-26 02:00:00', 'Asia/Dhaka'));
        ScheduleJob::run();
        $this->assertSame('missed', ScheduleOccurrence::withoutGlobalScope('business')->whereDate('due_on', '2026-11-21')->value('status'));

        // The reminder stand-in stamps today's dates once.
        $this->travelTo(CarbonImmutable::parse('2026-11-28 07:00:00', 'Asia/Dhaka'));
        ReminderJob::run();
        $this->assertNotNull(ScheduleOccurrence::withoutGlobalScope('business')->whereDate('due_on', '2026-11-28')->value('notified_at'));

        $this->post(route('panel.schedules.status', $schedule), ['to' => 'paused'])->assertSessionHasNoErrors();
        $this->assertSame('paused', $schedule->refresh()->status);
    }

    public function test_a_crop_task_done_from_the_task_page_opens_the_work_form(): void
    {
        $this->post(route('panel.schedules.store'), [
            'schedule_type' => 'crop_task',
            'title' => 'সেচ দিন',
            'operation_id' => $this->cycle->getKey(),
            'activity_type' => 'irrigation',
            'freq' => 'daily',
            'interval' => '10',
            'count' => '3',
            'starts_on' => '2026-11-20',
        ])->assertSessionHasNoErrors();

        $occurrence = ScheduleOccurrence::withoutGlobalScope('business')->orderBy('due_on')->firstOrFail();
        $this->post(route('panel.tasks.done', $occurrence))
            ->assertRedirect(route('panel.activities.create', ['operation_id' => $this->cycle->getKey(), 'activity_type' => 'irrigation', 'occurrence' => $occurrence->getKey()]));

        $this->get(route('panel.activities.create', ['operation_id' => $this->cycle->getKey(), 'activity_type' => 'irrigation', 'occurrence' => $occurrence->getKey()]))
            ->assertOk()->assertSee('সেচ দিন');
    }
}
