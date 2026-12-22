<?php

namespace App\Modules\CropCycles\Tests;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Crop;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\CropCycles\Database\Seeders\CropTaskTemplateSeeder;
use App\Modules\CropCycles\Models\CropTaskTemplate;
use App\Modules\CropCycles\Support\CropCalendar;
use App\Modules\CropCycles\Support\CropSeasons;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Operations\Support\ActivityRecorder;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M06.01 crop cycles and M06.04 crop calendar: crop year (BR-M06.01-02),
 * area over the plot refused and overlap confirmed (BR-M06.01-03), code
 * CC-YY-SRV0-NNNN, applying the potato list late (BR-M06.04-04), moving
 * the sowing date (BR-M06.04-05), the pages, delete only while nothing
 * refers to the cycle. Written by hand, not run yet (no vendor/ in the
 * build box). Needs the agri.crop_cycle permission rows (SHARED CHANGES).
 */
class CropCycleTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    private Asset $plot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Dhaka'));
        $this->seed(UnitSeeder::class);
        $this->seed(EntityTypeSeeder::class);
        $this->seed(AssetTypeSeeder::class);
        $this->seed(CropSeeder::class);
        $this->seed(CropTaskTemplateSeeder::class);
        $this->owner = $this->signInOwner('farm');
        $this->plot = AssetRegister::create('land', ['name' => 'উত্তরের জমি', 'ownership' => 'own', 'area_value' => 33, 'area_unit' => 'decimal'], [], $this->owner['business']);
    }

    private function potatoId(): string
    {
        return (string) Crop::query()->where('key', 'potato')->value('id');
    }

    private function store(array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.crop_cycles.store'), array_replace([
            'asset_id' => $this->plot->getKey(),
            'crop_id' => $this->potatoId(),
            'season_key' => 'rabi',
            'planned_start_on' => '2026-11-20',
            'planned_end_on' => '2027-02-28',
            'area_value' => '৩৩',
            'area_unit' => 'decimal',
            'planned_amount' => '৪০০০০',
        ], $changes));
    }

    private function cycle(): Operation
    {
        return Operation::withoutGlobalScope('business')->where('operation_type', 'crop_cycle')->latest('created_at')->latest('id')->firstOrFail();
    }

    private function recordSowing(Operation $cycle, string $on): Activity
    {
        return ActivityRecorder::record($cycle, ['activity_type' => 'sowing', 'done_on' => $on, 'asset_id' => $cycle->asset_id, 'qty' => '33', 'unit' => 'decimal'], null, [], (string) $this->owner['user']->getKey());
    }

    /** @return list<string> pending dates of the list-made schedule with this title */
    private function pending(Operation $cycle, string $title): array
    {
        $schedule = Schedule::withoutGlobalScope('business')->where('operation_id', $cycle->getKey())->where('title', $title)->firstOrFail();

        return ScheduleOccurrence::withoutGlobalScope('business')->where('schedule_id', $schedule->getKey())
            ->where('status', 'pending')->orderBy('due_on')->get()
            ->map(fn ($o) => $o->due_on->toDateString())->all();
    }

    public function test_crop_year_follows_the_nearest_window_of_the_season(): void
    {
        $this->assertSame(2026, CropSeasons::cropYear('kharif2', '2026-07-05'));
        $this->assertSame(2026, CropSeasons::cropYear('rabi', '2026-11-20'));
        $this->assertSame(2026, CropSeasons::cropYear('rabi', '2027-01-10'));
        $this->assertSame(2026, CropSeasons::cropYear('kharif2', '2026-10-20'));
        $this->assertSame('kharif1', CropSeasons::suggest('2026-07-05'));
        $this->assertSame(2025, CropSeasons::cropYear('kharif1', '2026-07-05'));
    }

    public function test_a_cycle_is_saved_with_its_code_name_and_crop_year(): void
    {
        $this->store()->assertSessionHasNoErrors()->assertRedirect();

        $cycle = $this->cycle();
        $this->assertMatchesRegularExpression('/^CC-26-SRV0-0001$/', $cycle->code);
        $this->assertSame('planned', $cycle->status);
        $this->assertSame(2026, (int) $cycle->crop_year);
        $this->assertSame(4000000, (int) $cycle->planned_amount_paisa);
        $this->assertEqualsWithDelta(33.0, (float) $cycle->area_dec, 0.0001);
        $this->assertStringContainsString('আলু', $cycle->title);
    }

    public function test_more_area_than_the_plot_is_refused(): void
    {
        $this->store(['area_value' => '৩৫'])->assertSessionHasErrors('area_value');
        $this->assertSame(0, Operation::withoutGlobalScope('business')->count());
    }

    public function test_overlapping_cycles_over_the_plot_ask_first_and_are_audited(): void
    {
        $this->store()->assertSessionHasNoErrors();

        $lentil = (string) Crop::query()->where('key', 'lentil')->value('id');
        $this->store(['crop_id' => $lentil, 'planned_start_on' => '2026-12-12', 'title' => 'মসুর মিশ্র'])
            ->assertSessionHas('warnings');
        $this->assertSame(1, Operation::withoutGlobalScope('business')->count());

        $this->store(['crop_id' => $lentil, 'planned_start_on' => '2026-12-12', 'title' => 'মসুর মিশ্র', 'confirm_warnings' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, Operation::withoutGlobalScope('business')->count());
        $this->assertTrue(AuditLog::query()->where('event', 'like', '%area_overlap_saved')->exists());
    }

    public function test_applying_the_potato_list_late_leaves_out_past_dates(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $cycle = $this->cycle();
        $this->recordSowing($cycle, '2026-11-20');

        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Dhaka'));
        $template = CropTaskTemplate::query()->where('name', 'আলু – রবি')->firstOrFail();
        $result = CropCalendar::apply($cycle->refresh(), $template, null, '2026-12-09');

        $this->assertSame(2, $result['left_out']);
        $this->assertSame(5, $result['created']);

        $irrigation = Schedule::withoutGlobalScope('business')->where('operation_id', $cycle->getKey())->where('title', 'সেচ দিন')->firstOrFail();
        $this->assertSame('2026-12-10', $irrigation->starts_on->toDateString());
        $this->assertSame(9, (int) $irrigation->rule['count']);
        $this->assertSame(20, (int) $irrigation->rule['anchor_offset_days']);

        $pest = Schedule::withoutGlobalScope('business')->where('operation_id', $cycle->getKey())->where('title', 'বালাইনাশক দেখুন')->firstOrFail();
        $this->assertSame('2026-12-12', $pest->starts_on->toDateString());
        $this->assertSame(7, (int) $pest->rule['count']);
        $this->assertSame(22, (int) $pest->rule['anchor_offset_days']);

        $this->assertSame(['2026-12-15'], $this->pending($cycle, 'ইউরিয়া দিন ও মাটি তুলুন'));
        $this->assertSame('2027-02-13', Schedule::withoutGlobalScope('business')->where('operation_id', $cycle->getKey())->where('title', 'তোলার আগে গাছ কেটে দিন')->value('starts_on')?->toDateString());

        // Applying again adds nothing (MSG-M06.04-14).
        $this->assertTrue(CropCalendar::apply($cycle, $template, null, '2026-12-09')['already']);
    }

    public function test_a_corrected_sowing_date_moves_pending_tasks(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $cycle = $this->cycle();
        $sowing = $this->recordSowing($cycle, '2026-11-20');
        $template = CropTaskTemplate::query()->where('name', 'আলু – রবি')->firstOrFail();
        CropCalendar::apply($cycle->refresh(), $template, null, '2026-11-20');

        // Irrigation of 30/11 is done.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00', 'Asia/Dhaka'));
        $first = ScheduleOccurrence::withoutGlobalScope('business')->whereDate('due_on', '2026-11-30')->firstOrFail();
        ActivityRecorder::record($cycle->refresh(), ['activity_type' => 'irrigation', 'done_on' => '2026-11-30', 'asset_id' => $cycle->asset_id], $first->getKey(), [], (string) $this->owner['user']->getKey());

        // Sowing corrected to 23/11 (d = +3).
        $sowing->forceFill(['done_on' => '2026-11-23'])->save();
        CropCalendar::reanchor($cycle->refresh(), '2026-12-01');

        $irrigation = Schedule::withoutGlobalScope('business')->where('operation_id', $cycle->getKey())->where('title', 'সেচ দিন')->firstOrFail();
        $this->assertSame('2026-12-13', $irrigation->starts_on->toDateString());
        $this->assertSame(9, (int) $irrigation->rule['count']);
        $this->assertSame(20, (int) $irrigation->rule['anchor_offset_days']);
        $this->assertSame(['2026-12-13', '2026-12-23', '2027-01-02', '2027-01-12', '2027-01-22'], array_slice($this->pending($cycle, 'সেচ দিন'), 0, 5));
        $this->assertSame('done', $first->refresh()->status);
    }

    public function test_the_list_page_plan_view_and_detail_tabs_open(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $cycle = $this->cycle();

        $this->get(route('panel.crop_cycles.index'))->assertOk()->assertSee($cycle->code);
        $this->get(route('panel.crop_cycles.index', ['view' => 'plan']))->assertOk()->assertSee($this->plot->name);
        $this->get(route('panel.crop_cycles.create', ['asset_id' => $this->plot->getKey(), 'crop_id' => $this->potatoId()]))->assertOk()->assertSee('আলু – রবি');

        foreach (['summary', 'work', 'calendar', 'plan'] as $tab) {
            $this->get(route('panel.crop_cycles.show', ['cycle' => $cycle, 'tab' => $tab]))->assertOk();
        }
    }

    public function test_the_list_chosen_on_the_form_is_applied_with_the_cycle(): void
    {
        $template = CropTaskTemplate::query()->where('name', 'আলু – রবি')->firstOrFail();
        $lines = $template->lines()->orderBy('line_no')->limit(2)->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->store(['template_id' => $template->getKey(), 'lines_shown' => '1', 'lines' => $lines])
            ->assertSessionHasNoErrors()->assertSessionHas('info');

        $this->assertSame(2, Schedule::withoutGlobalScope('business')->where('operation_id', $this->cycle()->getKey())->count());
    }

    public function test_start_harvest_complete_and_reopen_by_the_owner(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $cycle = $this->cycle();

        $this->post(route('panel.crop_cycles.transition', $cycle), ['to' => 'active', 'on' => '2026-11-20'])->assertSessionHasNoErrors();
        $this->assertSame('active', $cycle->refresh()->status);
        $this->assertSame('2026-11-20', $cycle->starts_on->toDateString());

        $this->post(route('panel.crop_cycles.transition', $cycle), ['to' => 'completed', 'on' => '2026-11-21'])->assertSessionHas('error');
        $this->post(route('panel.crop_cycles.transition', $cycle), ['to' => 'harvesting', 'on' => '2026-11-20'])->assertSessionHasNoErrors();
        $this->post(route('panel.crop_cycles.transition', $cycle), ['to' => 'completed', 'on' => '2026-11-20'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $cycle->refresh()->status);
        $this->assertSame(1, (int) $cycle->completion_count);

        // Closed: no edit, no new work until reopened with a reason.
        $this->get(route('panel.crop_cycles.edit', $cycle))->assertRedirect(route('panel.crop_cycles.show', $cycle));
        $this->post(route('panel.crop_cycles.transition', $cycle), ['to' => 'active'])->assertSessionHasErrors('reason');
        $this->post(route('panel.crop_cycles.transition', $cycle), ['to' => 'active', 'reason' => 'ভুল করে শেষ করা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame('active', $cycle->refresh()->status);
        $this->assertNull($cycle->ends_on);
    }

    public function test_a_planned_cycle_without_entries_can_be_deleted_but_not_one_with_work(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $cycle = $this->cycle();
        $this->recordSowing($cycle, '2026-11-20');

        $this->delete(route('panel.crop_cycles.destroy', $cycle))->assertSessionHas('error');
        $this->assertNotSoftDeleted($cycle);

        $this->store(['planned_start_on' => '2027-03-20', 'planned_end_on' => '2027-06-20', 'season_key' => 'kharif1', 'area_value' => '১০'])->assertSessionHasNoErrors();
        $second = $this->cycle();
        $this->delete(route('panel.crop_cycles.destroy', $second))->assertRedirect(route('panel.crop_cycles.index'));
        $this->assertSoftDeleted($second);
    }

    public function test_another_business_cannot_open_the_cycle(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $cycle = $this->cycle();

        $this->signInOwner('farm');
        $this->get(route('panel.crop_cycles.show', $cycle))->assertNotFound();
    }
}
