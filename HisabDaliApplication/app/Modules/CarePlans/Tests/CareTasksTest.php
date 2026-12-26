<?php

namespace App\Modules\CarePlans\Tests;

use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Modules\CarePlans\Models\CarePlan;
use App\Modules\CarePlans\Models\CareTask;
use App\Modules\CarePlans\Support\CareException;
use App\Modules\CarePlans\Support\CareNews;
use App\Modules\CarePlans\Support\CarePlans;
use App\Modules\CarePlans\Support\CareTasks;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Tests\LivestockSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M57.03 The days of a plan: made, given, moved, left out, taken back, and at rest. Added by hand (batch 35). */
class CareTasksTest extends TestCase
{
    use LivestockSetup;
    use RefreshDatabase;

    protected function farmType(): string
    {
        return str_contains($this->name(), 'cow') ? 'dairy' : 'poultry';
    }

    /** @param list<array<string, mixed>> $steps @param array<string, mixed> $data */
    private function plan(array $steps, string $for = 'other', array $data = []): CarePlan
    {
        return CarePlans::save($this->business, null, $data + ['name' => 'আমার তালিকা', 'used_for' => $for, 'is_usual' => false, 'steps' => array_map(fn ($s) => $s + ['kind' => 'vaccine'], $steps)], (string) $this->user->id);
    }

    /** @return list<string> "name day state" */
    private function days(): array
    {
        return CareTask::query()->orderBy('due_on')->orderBy('name')->get()->map(fn (CareTask $t) => $t->name.' '.$t->due_on->toDateString().' '.$t->state.($t->rests ? ' rests' : ''))->all();
    }

    private function why(\Closure $do): ?string
    {
        try {
            $do();
        } catch (CareException $e) {
            $this->assertStringNotContainsString('care_plans.', $e->userMessage());

            return $e->reason;
        }

        return null;
    }

    /** @param array<string, mixed> $data */
    private function give(Collection $tasks, Collection $units, $batch = null, array $data = []): Collection
    {
        return CareTasks::give($tasks, $units, $batch, $data + ['form_key' => (string) Str::uuid(), 'kind' => 'vaccine', 'name' => $tasks->first()?->name ?? 'ক্ষুরা রোগ', 'done_on' => '2026-12-22', 'source' => 'none'], (string) $this->user->id);
    }

    public function test_a_plan_gives_a_flock_its_days_once_and_leaves_out_what_is_over(): void
    {
        // Came on 1 December at 10 days of age, so today it lives its 31st day.
        $flock = $this->hens(100);
        $plan = $this->plan([['name' => 'ক', 'at_age' => 5], ['name' => 'খ', 'at_age' => 31], ['name' => 'গ', 'at_age' => 6, 'at_unit' => 'week'], ['name' => 'ঘ', 'at_age' => 20, 'every' => 7]]);
        CarePlans::start($flock, (string) $plan->id, (string) $this->user->id);
        CarePlans::start($flock, (string) $plan->id, (string) $this->user->id);
        // Born on 22 November: six weeks are over on 3 January; the 20th day was 11 December, then every 7 days.
        $this->assertSame(['খ 2026-12-22 open', 'ঘ 2026-12-25 open', 'গ 2027-01-03 open'], $this->days());
        $this->assertSame(31, $flock->load('operation')->ageOn('2026-12-22'));
        $task = CareTask::query()->where('name', 'গ')->sole();
        $schedule = Schedule::query()->findOrFail($task->schedule_id);
        $this->assertSame(['care_task', 'গ', 'active', (string) $flock->operation_id, 1], [$schedule->schedule_type, $schedule->title, $schedule->status, (string) $schedule->operation_id, (int) $schedule->remind_before_days]);
        $this->assertSame(['2027-01-03'], ScheduleOccurrence::query()->where('schedule_id', $schedule->id)->pluck('due_on')->map(fn ($d) => substr((string) $d, 0, 10))->all());

        // None chosen: nothing without a usual plan, and nothing when he says so.
        $other = $this->hens(50, ['name' => 'দ্বিতীয় শেড']);
        CarePlans::start($other, null, null);
        CarePlans::start($other, CarePlans::NONE, null);
        $this->assertSame(0, CareTask::query()->where('livestock_batch_id', $other->id)->count());
        $this->plan([['name' => 'চ', 'at_age' => 40]], 'other', ['is_usual' => true, 'name' => 'সাধারণ']);
        CarePlans::start($other, null, null);
        $this->assertSame(['2026-12-31'], CareTask::query()->where('livestock_batch_id', $other->id)->get()->map(fn ($t) => $t->due_on->toDateString())->all());
        $this->assertSame('plan', $this->why(fn () => CarePlans::start($other, (string) Str::uuid(), null)));
        $this->assertSame(['সাধারণ', 'আমার তালিকা'], array_values(CarePlans::options($this->business, 'broiler')));
    }

    public function test_given_moves_on_and_the_record_taken_back_opens_the_day_again(): void
    {
        $flock = $this->hens(100);
        CarePlans::start($flock, (string) $this->plan([['name' => 'রাণীক্ষেত', 'at_age' => 31, 'every' => 6, 'every_unit' => 'month']])->id, null);
        $task = CareTask::query()->sole();
        $key = (string) Str::uuid();
        $data = ['form_key' => $key, 'source' => 'bought', 'cost_paisa' => 35000, 'pay' => 'now', 'payment_account_id' => $this->account('1010'), 'wait' => ['eggs' => 3]];
        $this->give(collect([$task]), collect([$flock->unit]), $flock, $data);
        $this->give(collect([$task]), collect([$flock->unit]), $flock, $data);
        $this->assertSame(['রাণীক্ষেত 2026-12-22 done', 'রাণীক্ষেত 2027-06-22 open'], $this->days());
        $this->assertSame([35000, 35000], [$this->balance('5982', null, (string) $flock->operation_id), $this->balance('5982')]);
        $this->assertSame('2026-12-25', Records::waiting($flock->unit, $flock)['eggs']['until']);
        $this->assertSame('completed', Schedule::query()->findOrFail($task->refresh()->schedule_id)->status);
        $this->assertSame('not_open', $this->why(fn () => $this->give(collect([$task]), collect([$flock->unit]), $flock)));

        // Taken back on the common page of the record.
        $record = LivestockRecord::query()->where('kind', 'vaccine')->sole();
        $this->post(route('panel.livestock.records.cancel', $record), ['reason' => 'ভুল ব্যাচে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame(['রাণীক্ষেত 2026-12-22 open'], $this->days());
        $this->assertSame(0, $this->balance('5982'));
        $this->assertSame(['active', 1], [Schedule::query()->findOrFail($task->refresh()->schedule_id)->status, ScheduleOccurrence::query()->whereIn('status', ['pending', 'missed'])->count()]);
        $this->give(collect([$task]), collect([$flock->unit]), $flock);
        $this->assertSame(['রাণীক্ষেত 2026-12-22 done', 'রাণীক্ষেত 2027-06-22 open'], $this->days());
    }

    public function test_a_course_moves_drops_and_rests_with_its_flock(): void
    {
        $flock = $this->hens(100);
        $add = fn (array $data) => CareTasks::add(collect([$flock->unit]), $flock, $data + ['form_key' => (string) Str::uuid(), 'kind' => 'medicine', 'name' => 'ওষুধ', 'due_on' => '2026-12-22'], null);
        $key = (string) Str::uuid();
        $this->assertSame([5, 0], [$add(['days' => 5, 'form_key' => $key]), $add(['days' => 5, 'form_key' => $key])]);
        $this->assertSame('course_repeat', $this->why(fn () => $add(['days' => 3, 'every' => 7])));
        $tasks = CareTask::query()->orderBy('due_on')->get();
        $this->assertSame(3, CareTasks::move($tasks[2], '2026-12-26', true));
        $this->assertSame(1, CareTasks::move($tasks[0], '2026-12-24'));
        $this->assertSame(['ওষুধ 2026-12-23 open', 'ওষুধ 2026-12-24 open', 'ওষুধ 2026-12-26 open', 'ওষুধ 2026-12-27 open', 'ওষুধ 2026-12-28 open'], $this->days());
        CareTasks::drop($tasks[4], false, null);
        $this->assertSame('not_open', $this->why(fn () => CareTasks::drop($tasks[4], false, null)));
        CareTasks::restore($tasks[4]);

        $add(['name' => 'কৃমি', 'kind' => 'worming', 'every' => 2, 'every_unit' => 'month']);
        $worm = CareTask::query()->where('name', 'কৃমি')->sole();
        CareTasks::drop($worm, false, null);
        $this->assertSame(['2026-12-22 dropped', '2027-02-22 open'], CareTask::query()->where('name', 'কৃমি')->orderBy('due_on')->get()->map(fn ($t) => $t->due_on->toDateString().' '.$t->state)->all());
        CareTasks::drop(CareTask::query()->where('name', 'কৃমি')->where('state', 'open')->sole(), true, null);
        $this->assertSame(0, CareTask::query()->where('name', 'কৃমি')->where('state', 'open')->count());

        // The flock is finished: nothing is due, nothing in the list of tasks; open again brings the days back.
        Batches::finish($flock->load('unit'), '2026-12-22', 'সব বিক্রি হয়ে গেছে', null);
        $this->assertCount(0, CareTasks::due($this->business, '2027-12-31'));
        $this->assertSame(0, ScheduleOccurrence::query()->whereIn('status', ['pending', 'missed'])->count());
        $this->assertSame(5, CareTask::query()->where('rests', true)->count());
        Batches::reopen($flock->load('unit'), 'আসলে শেষ হয়নি', null);
        $this->assertCount(5, CareTasks::due($this->business, '2027-12-31'));
        $this->assertSame(5, ScheduleOccurrence::query()->whereIn('status', ['pending', 'missed'])->count());
    }

    public function test_one_vaccine_for_all_cows_is_one_cost_shared_to_the_paisa(): void
    {
        $cows = collect(['লালী', 'কালী', 'ধলী'])->map(fn ($n) => $this->cow(['name' => $n, 'tag' => $n]));
        $plan = $this->plan([['name' => 'ক্ষুরা রোগ', 'every' => 4, 'every_unit' => 'month']], 'cow');
        $cows->each(fn (LivestockUnit $c) => CarePlans::start($c, (string) $plan->id, null));
        $this->assertCount(1, $due = CareTasks::due($this->business, '2026-12-31'));
        $this->assertSame([3, '৩টা গরু'], [$due[0]->n, $due[0]->who]);

        $records = $this->give($due[0]->tasks, $cows, null, ['source' => 'bought', 'cost_paisa' => 10000, 'pay' => 'due', 'party_id' => (string) $this->party('ডা. করিম')->id, 'wait' => ['milk' => 2]]);
        $this->assertSame([3334, 3333, 3333], $records->map(fn ($r) => $r->cost_paisa)->all());
        $this->assertSame([1, 10000, -10000], [$records->pluck('voucher_id')->unique()->count(), $this->balance('5982'), $this->balance('2010')]);
        foreach ($records as $r) {
            $this->assertSame($r->cost_paisa, $this->balance('5982', (string) $r->unitRow->asset_id));
        }
        $this->assertSame(['ক্ষুরা রোগ 2027-04-22 open'], array_values(array_unique(array_filter($this->days(), fn ($d) => str_contains($d, 'open')))));
        $this->assertCount(3, Records::waitingMany($cows->pluck("id")->all()));

        // One of them is taken back: all go, with the one voucher.
        $this->get(route('panel.livestock.records.show', $records[1]))->assertOk()->assertSee('একসাথে ৩টা পশুর জন্য লেখা');
        $this->post(route('panel.livestock.records.cancel', $records[1]), ['reason' => 'ভুল দিনে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0, 3], [$this->balance('5982'), $this->balance('2010'), LivestockRecord::query()->standing()->where('kind', 'vaccine')->count(), CareTask::query()->where('state', 'open')->count()]);
        $this->assertSame('cancelled', $this->refused(fn () => Records::cancel($records[0]->refresh(), 'আবার একবার', null)));
        $this->assertSame(3, CareTask::query()->count());

        // A cow that died is not asked for any more and comes back with her.
        $death = $this->record($cows[0], 'death', ['heads' => 1, 'done_on' => '2026-12-22']);
        $this->assertSame(2, CareTasks::due($this->business, '2026-12-31')[0]->n);
        $this->assertSame('gone_one', $this->refused(fn () => Records::writeMany($cows, 'feed', ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'name' => 'খড়', 'source' => 'none'], null, null)));
        Records::cancel($death, 'ভুল করে লেখা', null);
        $this->assertSame([1, 3], [Heads::of($cows[0])->alive, CareTasks::due($this->business, '2026-12-31')[0]->n]);
    }

    public function test_out_of_the_store_for_many_cows_agrees_with_stock_and_books(): void
    {
        $cows = collect(['লালী', 'কালী', 'ধলী'])->map(fn ($n) => $this->cow(['name' => $n, 'tag' => $n]));
        $item = $this->feed('ভুসি', '100', '50');
        $data = ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-22', 'name' => 'ভুসি', 'source' => 'stock', 'item_id' => (string) $item->id, 'stock_location_id' => $this->store(), 'qty' => '10'];
        $records = Records::writeMany($cows, 'feed', $data, null, (string) $this->user->id);
        $this->assertSame([3.334, 3.333, 3.333], $records->map(fn ($r) => (float) $r->refresh()->qty)->all());
        $this->assertSame(90.0, $this->stock($item));
        $this->assertSame([50000, 50000], [(int) $records->sum('cost_paisa'), $this->balance('5981')]);
        foreach ($records as $r) {
            $this->assertSame($r->cost_paisa, $this->balance('5981', (string) $r->unitRow->asset_id));
        }
        $this->assertCount(3, Records::writeMany($cows, 'feed', $data, null, null));
        $this->get(route('panel.vouchers.show', $records[0]->voucher_id))->assertOk()->assertSee('৩টা পশু');
        $this->get(route('panel.livestock_books.one', 'u-'.$cows[0]->id))->assertOk();
        $this->assertSame(90.0, $this->stock($item));

        // By a weight he gives; who has none gets nothing.
        $by = Records::writeMany($cows, 'feed', ['form_key' => (string) Str::uuid(), 'qty' => '9'] + $data, [(string) $cows[0]->id => 2, (string) $cows[1]->id => 1], null);
        $this->assertEqualsCanonicalizing([6.0, 3.0], $by->map(fn ($r) => (float) $r->refresh()->qty)->all());
        Records::cancel($by[0], 'ভুল ওজন ছিল', null);
        Records::cancel($records[2], 'ভুল দিন ছিল', null);
        $this->assertSame([100.0, 0], [$this->stock($item), $this->balance('5981')]);
        $this->assertSame('stock_line', $this->refused(fn () => Records::writeMany($cows, 'feed', ['form_key' => (string) Str::uuid(), 'qty' => '0.002'] + $data, null, null)));
    }

    public function test_a_cow_begins_from_what_was_given_before_or_from_her_age(): void
    {
        $plan = $this->plan([['name' => 'তড়কা', 'at_age' => 6, 'at_unit' => 'month', 'every' => 12, 'every_unit' => 'month']], 'cow');
        $calf = $this->cow(['name' => 'ছোটন', 'born_on' => '2026-10-15']);
        $given = $this->cow(['name' => 'লালী']);
        $new = $this->cow(['name' => 'কালী', 'born_on' => '2022-01-01']);
        $this->record($given, 'vaccine', ['name' => ' তড়কা ', 'done_on' => '2026-12-10']);
        foreach ([$calf, $given, $new] as $cow) {
            CarePlans::start($cow, (string) $plan->id, null);
        }
        $this->assertSame(['2027-04-15', '2027-12-10', '2026-12-22'], collect([$calf, $given, $new])->map(fn ($c) => CareTask::query()->where('livestock_unit_id', $c->id)->sole()->due_on->toDateString())->all());

        // Written without pressing on the day: the open day of the same name is answered; wanted again without a day, a row begins.
        $this->give(collect(), collect([$new]), null, ['name' => 'তড়কা']);
        $this->assertSame(['done', 'open'], CareTask::query()->where('livestock_unit_id', $new->id)->orderBy('due_on')->pluck('state')->all());
        $record = $this->give(collect(), collect([$new]), null, ['name' => 'বাদলা', 'every' => 6, 'every_unit' => 'month'])->sole();
        $this->assertSame('2027-06-22', CareTask::query()->where('name', 'বাদলা')->where('state', 'open')->sole()->due_on->toDateString());
        Records::cancel($record, 'ভুল করে লেখা', null);
        $this->assertSame(0, CareTask::query()->where('name', 'বাদলা')->count());
    }

    public function test_one_notice_a_day_for_a_cow_farm(): void
    {
        foreach (['লালী', 'কালী', 'ধলী'] as $n) {
            CareTasks::add(collect([$this->cow(['name' => $n])]), null, ['form_key' => (string) Str::uuid(), 'kind' => 'vaccine', 'name' => 'ক্ষুরা রোগ', 'due_on' => '2026-12-23', 'remind_days' => 1], null);
        }
        $told = fn () => DB::table('notifications')->where('type', 'livestock.care')->where('channel', 'in_app')->orderBy('created_at')->pluck('body')->all();
        $this->assertSame([1, 0], [CareNews::run(), CareNews::run()]);
        $this->assertCount(1, $told());
        $this->assertStringContainsString('ক্ষুরা রোগ (৩টা গরু)', $told()[0]);
        \App\Modules\Operations\Support\ReminderJob::run('2026-12-23');
        $this->assertSame(0, DB::table('notifications')->where('type', 'reminder.tasks_today')->count());
        $this->clockAt('2026-12-24 08:00');
        CareNews::run();
        $this->assertStringContainsString('গতকাল', $told()[1]);
        $this->clockAt('2026-12-25 08:00');
        $this->assertSame(0, CareNews::run());
        $this->get(route('panel.tasks.index'))->assertOk()->assertSee('ক্ষুরা রোগ');
    }
}
