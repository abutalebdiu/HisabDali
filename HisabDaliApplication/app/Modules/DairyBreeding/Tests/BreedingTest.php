<?php

namespace App\Modules\DairyBreeding\Tests;

use App\Models\Schedule;
use App\Models\Voucher;
use App\Modules\DairyBreeding\Models\DairyBreeding;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\DairyBreeding\Support\BreedingException;
use App\Modules\DairyBreeding\Support\BreedingList;
use App\Modules\DairyBreeding\Support\BreedingNews;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Tests\TradeSetup;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Operations\Support\ReminderJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M58.03 From heat to calving, the days that come, taking back, refusals, notices. Added by hand (batch 35). */
class BreedingTest extends TestCase
{
    use RefreshDatabase;
    use TradeSetup;

    protected function farmType(): string
    {
        return 'dairy';
    }

    public function test_from_heat_to_a_calf_with_every_day_worked_out(): void
    {
        $cow = $this->milker();
        $this->assertSame(['state' => 'none', 'since' => null, 'due' => null, 'served_on' => null], Breeding::state($cow));
        $this->go($cow, 'heat', '2026-02-01');
        $this->assertSame(['open', '2026-02-01', ['2026-02-22']], [Breeding::state($cow)['state'], Breeding::state($cow)['since'], $this->open()]);
        $this->go($cow, 'serve', '2026-02-02', ['way' => 'ai', 'semen' => 'ফ্রিজিয়ান ১২৩', 'source' => 'bought', 'cost_paisa' => 50000, 'payment_account_id' => $this->account('1010')]);
        $row = Breeding::latest($cow);
        $this->assertSame([1, '2026-02-01', '2026-02-02', 50000], [$row->turn, $row->heat_on->toDateString(), $row->served_on->toDateString(), $this->balance('5982', (string) $cow->asset_id)]);
        $this->assertSame(['state' => 'served', 'since' => '2026-02-02', 'due' => '2026-03-09', 'served_on' => '2026-02-02'], Breeding::state($cow));

        // She is in heat again: the first service did not take.
        $this->go($cow, 'serve', '2026-02-24', ['way' => 'bull', 'semen' => 'কালু']);
        $this->assertSame([DairyBreeding::EMPTY, 2], [$row->refresh()->result, Breeding::latest($cow)->turn]);
        $this->go($cow, 'check', '2026-04-05', ['yes' => true]);
        $row = Breeding::latest($cow);
        $this->assertSame(['pregnant', '2026-12-03', '2026-10-04'], [$row->result, $row->expected_on->toDateString(), $row->dry_on->toDateString()]);
        $this->assertSame(['2026-10-04', '2026-12-03'], $this->open());
        $this->go($cow, 'dry', '2026-10-06');
        $this->assertSame(['dry', '2026-10-06', 'dry'], [Breeding::state($cow)['state'], Breeding::state($cow)['since'], Cows::group($cow->fresh(['dairy']))]);

        $this->go($cow, 'calve', '2026-12-05', ['calves' => [['alive' => true, 'sex' => 'female', 'name' => 'ময়না', 'tag' => '১২']]]);
        $row = Breeding::latest($cow);
        $calf = LivestockUnit::query()->with('asset')->findOrFail($row->calves[0]);
        $this->assertSame(['calved', 'ময়না', (string) $cow->id, '2026-12-05', 'milking', 'calf', []], [$row->result, $calf->asset->name, (string) $calf->mother_unit_id, $calf->born_on->toDateString(), Cows::group($cow->fresh(['dairy'])), Cows::group($calf), $this->open()]);
        $this->assertSame('কালু', $calf->dairy->father);
        $this->assertSame(['state' => 'open', 'since' => '2026-12-05', 'due' => null, 'served_on' => null], Breeding::states($this->business)[(string) $cow->id]);
        $numbers = BreedingList::numbers($cow, Breeding::rounds($cow));
        $this->assertSame([[['on' => '2026-12-05', 'gap' => null]], null, [2]], [$numbers['calvings'], $numbers['gap'], $numbers['services']]);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'agri.livestock.breeding.serve', 'summary' => 'কালু']);
    }

    public function test_the_last_step_goes_back_with_all_it_had_done(): void
    {
        $cow = $this->milker();
        $before = Cows::state($cow);
        $this->go($cow, 'serve', '2026-02-02', ['way' => 'ai', 'source' => 'bought', 'cost_paisa' => 50000, 'payment_account_id' => $this->account('1010')]);
        $this->go($cow, 'serve', '2026-02-24', ['way' => 'ai']);
        $this->go($cow, 'check', '2026-04-05', ['yes' => true]);
        $this->go($cow, 'dry', '2026-10-06');
        $this->go($cow, 'calve', '2026-12-05', ['calves' => [['alive' => true, 'sex' => 'female'], ['alive' => true, 'sex' => 'male']]]);
        $this->assertCount(2, Breeding::latest($cow)->calves);
        $birth = Breeding::latest($cow)->birth;
        $this->assertSame([2.0, 'milking'], [$birth->qty, Cows::state($cow)['stage']]);

        // Not on the page of the engine.
        $this->assertSame('from_breeding', $this->refused(fn () => Records::cancel($birth, 'ভুল', (string) $this->user->id)));

        $this->back($cow);
        $this->assertSame(['pregnant', 'dry', true, 0], [Breeding::latest($cow)->result, Cows::state($cow)['stage'], $birth->refresh()->isCancelled(), Cows::all($this->business)->where('mother_unit_id', $cow->id)->count()]);
        $this->assertSame(['2026-12-03'], $this->open());
        $this->back($cow);
        $this->assertSame(['milking', ['2026-10-04', '2026-12-03']], [Cows::state($cow)['stage'], $this->open()]);
        $this->back($cow);
        $this->assertSame(['served', ['2026-03-17', '2026-03-31']], [Breeding::state($cow)['state'], $this->open()]);
        $this->back($cow);
        $this->assertSame([1, 'open', '2026-02-02'], [DairyBreeding::query()->count(), Breeding::latest($cow)->result, Breeding::state($cow)['served_on']]);
        $this->back($cow);
        $this->assertSame([0, 0, 'none', []], [DairyBreeding::query()->count(), $this->balance('5982'), Breeding::state($cow)['state'], $this->open()]);
        $this->assertSame([$before, Voucher::REVERSED, 0], [Cows::state($cow), Voucher::query()->ofType('expense')->sole()->status, LivestockRecord::query()->standing()->where('kind', 'breeding')->count()]);
        $this->assertSame('nothing', $this->no(fn () => Breeding::undo($cow, 'আর কিছু আছে?', null)));
    }

    public function test_refusals_and_the_same_form_twice(): void
    {
        $cow = $this->milker();
        $this->assertSame('not_served', $this->no(fn () => $this->go($cow, 'check', '2026-12-01', ['yes' => true])));
        $this->assertSame('not_pregnant', $this->no(fn () => $this->go($cow, 'dry', '2026-12-01')));
        $this->assertSame('future', $this->no(fn () => $this->go($cow, 'heat', '2026-12-23')));
        $this->assertSame('calves', $this->no(fn () => $this->go($cow, 'calve', '2026-12-01', ['calves' => []])));
        $bull = $this->cow(['name' => 'রাজা', 'sex' => 'male']);
        $this->assertSame('not_cow', $this->no(fn () => $this->go($bull, 'heat', '2026-12-10')));

        $key = (string) Str::uuid();
        $this->go($cow, 'calve', '2026-12-01', ['form_key' => $key, 'calves' => [['alive' => true, 'sex' => 'male']]]);
        $this->go($cow, 'calve', '2026-12-01', ['form_key' => $key, 'calves' => [['alive' => true, 'sex' => 'male']]]);
        $this->assertSame([1, 1, 1], [DairyBreeding::query()->count(), LivestockRecord::query()->where('kind', 'birth')->count(), LivestockUnit::query()->where('mother_unit_id', $cow->id)->count()]);
        $this->assertSame('before_last', $this->no(fn () => $this->go($cow, 'heat', '2026-11-20')));

        // A heifer has no milk to stop, and somebody who is gone comes in no heat.
        $heifer = $this->cow(['name' => 'টিয়া', 'got_on' => '2026-01-01']);
        $this->go($heifer, 'known', '2026-06-01', ['served_on' => '2026-04-01']);
        $this->assertSame(['2027-01-08'], $this->open());
        $this->assertSame('no_milk', $this->no(fn () => $this->go($heifer, 'dry', '2026-12-01')));
        $this->assertSame('pregnant', $this->no(fn () => $this->go($heifer, 'heat', '2026-12-01')));
        $this->assertSame('dry_after', $this->no(fn () => $this->go($heifer, 'setDays', null, ['expected_on' => '2027-01-08', 'dry_on' => '2027-01-08'])));
        $sale = $this->trade('sale', $heifer, ['amount_paisa' => 5000000]);
        $this->assertSame([[], 'gone'], [$this->open(), $this->no(fn () => $this->go($heifer, 'lost', '2026-12-22'))]);
        \App\Modules\LivestockBooks\Support\Trades::undo($sale, 'বিক্রি হয়নি আসলে', (string) $this->user->id);
        $this->assertSame(['2027-01-08'], $this->open());
        $this->go($heifer, 'lost', '2026-12-22');
        $this->assertSame([[], 'open'], [$this->open(), Breeding::state($heifer)['state']]);
    }

    public function test_an_old_form_after_it_was_taken_back_writes_all_of_it_again(): void
    {
        $cow = $this->milker();
        $by = (string) $this->user->id;
        $serve = ['form_key' => (string) Str::uuid(), 'way' => 'ai', 'source' => 'bought', 'cost_paisa' => 50000, 'pay' => 'now', 'payment_account_id' => $this->account('1010')];
        $this->go($cow, 'serve', '2026-12-01', $serve);
        Breeding::undo($cow, 'ভুল গরু ছিল', $by);
        $this->assertSame(0, $this->balance('5982'));
        $row = $this->go($cow, 'serve', '2026-12-01', $serve);
        $this->assertSame([false, 50000], [$row->record->isCancelled(), $this->balance('5982')]);
        // Sent once more after a later round had begun: still that one service.
        $this->go($cow, 'heat', '2026-12-20');
        $this->assertSame((string) $row->id, (string) $this->go($cow, 'serve', '2026-12-01', $serve)->id);
        $this->assertSame([2, 50000], [DairyBreeding::query()->count(), $this->balance('5982')]);

        $calve = ['form_key' => (string) Str::uuid(), 'calves' => [['alive' => true, 'sex' => 'female']]];
        $this->go($cow, 'calve', '2026-12-21', $calve);
        Breeding::undo($cow, 'বাচ্চা হয়নি এখনো', $by);
        $row = $this->go($cow, 'calve', '2026-12-21', $calve);
        $calf = LivestockUnit::query()->findOrFail($row->calves[0]);
        $this->assertSame([1, false], [\App\Modules\Livestock\Support\Heads::of($calf)->alive, $row->birth->isCancelled()]);
    }

    public function test_the_days_of_a_buffalo_are_typed(): void
    {
        $buffalo = $this->cow(['name' => 'কাজলী', 'kind' => 'buffalo', 'got_on' => '2026-01-01']);
        $this->go($buffalo, 'serve', '2026-03-01', ['way' => 'bull']);
        $this->assertSame([[], null], [$this->open(), Breeding::state($buffalo)['due']]);
        $this->go($buffalo, 'check', '2026-05-01', ['yes' => true]);
        $this->assertSame([null, null], [Breeding::latest($buffalo)->expected_on, Breeding::latest($buffalo)->dry_on]);
        $this->go($buffalo, 'setDays', null, ['expected_on' => '2027-01-05', 'dry_on' => null]);
        $this->assertSame(['2027-01-05'], $this->open());
    }

    public function test_one_notice_for_each_day_and_not_twice(): void
    {
        $cow = $this->milker();
        $this->go($cow, 'known', '2026-12-01', ['expected_on' => '2027-01-06']);
        $served = $this->milker('ধলী');
        $this->go($served, 'serve', '2026-12-04', ['way' => 'ai']);
        // 22 Dec: 15 days before the calf, and day 18 after the service.
        $this->assertSame(2, BreedingNews::run());
        $this->assertSame(0, BreedingNews::run());
        $news = Notification::query()->withoutGlobalScopes()->where('type', 'livestock.care')->where('channel', 'in_app')->get();
        $this->assertCount(2, $news);
        $this->assertStringContainsString('লালী', json_encode($news->map->getAttributes(), JSON_UNESCAPED_UNICODE));
        // The common morning job leaves them out.
        ReminderJob::run('2026-12-22');
        $this->assertSame(2, Notification::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('channel', 'in_app')->count());
        $this->clockAt('2027-01-03 08:00');
        $this->assertSame(1, BreedingNews::run());
        $this->get(route('panel.tasks.index', ['days' => 60]))->assertOk()->assertSee(__('dairy_breeding.days.calving'))->assertSee(route('panel.dairy_breeding.show', $cow, false), false);
    }

    private function milker(string $name = 'লালী'): LivestockUnit
    {
        return Cows::add($this->business, ['form_key' => (string) Str::uuid(), 'name' => $name, 'sex' => 'female', 'got' => 'had', 'got_on' => '2026-01-01', 'stage' => 'milking', 'in_milk_since' => '2026-01-01', 'calvings_before' => 1], null, (string) $this->user->id);
    }

    /** @param array<string, mixed> $data */
    private function go(LivestockUnit $cow, string $step, ?string $on, array $data = []): DairyBreeding
    {
        return Breeding::{['dry' => 'dryOff'][$step] ?? $step}($cow, $data + ['form_key' => (string) Str::uuid()] + ($on === null ? [] : ['on' => $on]), (string) $this->user->id);
    }

    private function back(LivestockUnit $cow): void
    {
        Breeding::undo($cow, 'ভুল গাভীর নামে লেখা', (string) $this->user->id);
    }

    /** Days of the schedules that run. @return list<string> */
    private function open(): array
    {
        return Schedule::query()->where('schedule_type', Breeding::TYPE)->where('status', Schedule::ACTIVE)->orderBy('starts_on')->get()->map(fn ($s) => $s->starts_on->toDateString())->all();
    }

    private function no(\Closure $do): ?string
    {
        try {
            $do();
        } catch (BreedingException $e) {
            $this->assertStringNotContainsString('dairy_breeding.', $e->userMessage());

            return $e->reason;
        } catch (LivestockException $e) {
            return 'engine:'.$e->reason;
        }

        return null;
    }
}
