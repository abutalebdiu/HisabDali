<?php

namespace App\Modules\BrickSeasons\Tests;

use App\Models\BusinessModule;
use App\Models\Operation;
use App\Modules\BrickCosts\Support\KilnCosts;
use App\Modules\BrickDadons\Support\Dadons;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Support\Hands;
use App\Modules\BrickSeasons\Support\Kiln;
use App\Modules\BrickSeasons\Support\KilnWork;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Rates;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\Trades;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M72.01 Seasons, raw bricks, rounds and taking out: the sums, the refusals, the work of who was named. Added by hand (batch 42). */
class BrickSeasonTest extends TestCase
{
    use KilnSetup, RefreshDatabase;

    public function test_a_season_has_an_operation_and_one_runs_at_a_time(): void
    {
        $key = (string) Str::uuid();
        $old = $this->season('2025-26', '2025-11-01', ['form_key' => $key]);
        $this->assertTrue($old->isRunning(), 'its first day is here');
        $this->assertTrue($old->is($this->season('2025-26', '2025-11-01', ['form_key' => $key])), 'a form sent twice');
        $this->assertSame(['active', Operation::BRICK_SEASON], [$old->operation->fresh()->status, $old->operation->operation_type]);
        $this->assertStringStartsWith('BJ', (string) $old->operation->code);

        $new = $this->season('2026-27');
        $this->assertSame(BrickSeason::PLANNED, $new->state, 'another one runs');
        $this->assertTrue($old->is(Seasons::open($this->business)));
        $this->assertSame([(string) $old->operation_id, (string) $new->operation_id], array_keys(Seasons::options($this->business)));
        $this->assertSame('other_runs', $this->refusal(fn () => Seasons::start($new)));
        $this->assertSame('name_taken', $this->refusal(fn () => $this->season('2026-27')));
        $this->assertSame('ends_before', $this->refusal(fn () => $this->season('x', '2027-02-01', ['ends_on' => '2027-01-01'])));
        $this->assertSame('not_running', $this->refusal(fn () => $this->raw($new, 10)));

        Seasons::close($old, null);
        $this->assertSame(['completed', '2027-01-16'], [$old->operation->fresh()->status, $old->fresh()->closed_on->toDateString()]);
        Seasons::start($new);
        $this->assertTrue($new->is(Seasons::running($this->business)));
        $this->assertSame('other_runs', $this->refusal(fn () => Seasons::reopen($old, 'a late bill')));
        $this->assertTrue($old->is(Seasons::before($new)));
        Seasons::wait($new->fresh());
        $this->assertSame('why', $this->refusal(fn () => Seasons::reopen($old, ' ')));
        Seasons::reopen($old, 'closed too early');
        $this->assertTrue($old->fresh()->isRunning());
        Seasons::cancel($new->fresh(), 'not this year');
        $this->assertSame([BrickSeason::CANCELLED, 'cancelled'], [$new->fresh()->state, $new->operation->fresh()->status]);
        $this->assertArrayNotHasKey((string) $new->operation_id, Seasons::options($this->business, true));

        $this->expectException(QueryException::class);
        DB::table('brick_seasons')->where('id', $new->id)->update(['state' => 'running']);
    }

    public function test_the_steps_add_up_and_nothing_is_stored(): void
    {
        $s = $this->season();
        $this->raw($s, 50000);
        $this->raw($s, 30000, ['day' => '2026-12-20']);
        $data = fn (array $more) => $more + ['form_key' => (string) Str::uuid(), 'day' => '2027-01-12'];
        $by = (string) $this->user->id;
        KilnWork::lost($s, $data(['qty' => 2000, 'why' => 'rain']), $by);
        $this->assertSame('count_word', $this->refusal(fn () => KilnWork::counted($s, $data(['counted' => 77500]), $by)));
        $this->assertSame('count_same', $this->refusal(fn () => KilnWork::counted($s, $data(['counted' => 78000, 'words' => 'by the munshi']), $by)));
        KilnWork::counted($s, $data(['counted' => 77500, 'words' => 'by the munshi']), $by);
        $this->assertSame('load_more', $this->refusal(fn () => $this->load($s, 77501)));
        $a = $this->load($s, 40000);
        $b = $this->load($s, 30000, ['fire_on' => '2027-01-12']);
        $this->assertSame([1, 2], [$a->number, $b->number]);
        $this->assertSame('round_taken', $this->refusal(fn () => $this->load($s, 10, ['number' => 2])));

        KilnWork::out($a, $data(['good' => 30000, 'broken' => 1000]), $by);
        KilnWork::out($b, $data(['good' => 27000, 'broken' => 3000]), $by);
        $this->assertSame('out_more', $this->refusal(fn () => KilnWork::out($a, $data(['good' => 9001]), $by)));
        $now = Kiln::now($s);
        $this->assertSame(['field' => 7500, 'kiln' => 9000, 'made' => 80000, 'lost' => 2000, 'counted' => -500, 'loaded' => 70000, 'good' => 57000, 'broken' => 4000, 'short' => 0], $now);

        $this->assertSame('why', $this->refusal(fn () => KilnWork::closeLot($a, null)));
        KilnWork::closeLot($a, 'count of the loaders was wrong');
        $this->assertSame('round_closed', $this->refusal(fn () => KilnWork::out($a, $data(['good' => 1]), $by)));
        $now = Kiln::now($s);
        $this->assertSame([0, 9000], [$now['kiln'], $now['short']]);
        $this->assertSame($now['made'] - $now['lost'] + $now['counted'], $now['field'] + $now['loaded']);
        $this->assertSame($now['loaded'], $now['good'] + $now['broken'] + $now['short'] + $now['kiln']);
        $this->assertSame([900, 750], Kiln::lots($s)->pluck('percent')->all(), 'tenths of a percent, the newest round first');

        foreach ([false, true] as $months) {
            $flow = Kiln::flow($s, $months);
            $this->assertSame([80000, 2000, -500, 70000, 57000, 4000], array_map(fn ($k) => array_sum(array_column($flow, $k)), ['made', 'lost', 'counted', 'loaded', 'good', 'broken']));
        }

        $this->assertSame(['2027-01', '2026-12'], array_keys(Kiln::flow($s, true)));
        KilnWork::openLot($a);
        $this->assertSame(9000, Kiln::now($s)['kiln']);
        $this->assertSame('bricks_left', $this->refusal(fn () => Seasons::close($s, null)));
        Seasons::close($s, 'rain has come');
        $this->assertSame('not_running', $this->refusal(fn () => $this->raw($s, 10)));
    }

    public function test_days_must_fit(): void
    {
        $s = $this->season();
        $by = (string) $this->user->id;
        $this->assertSame('day_before', $this->refusal(fn () => $this->raw($s, 10, ['day' => '2026-10-31'])));
        $this->assertSame('day_ahead', $this->refusal(fn () => $this->raw($s, 10, ['day' => '2027-01-17'])));
        $this->raw($s, 1000);
        $this->assertSame('fire_before', $this->refusal(fn () => $this->load($s, 10, ['fire_on' => '2027-01-10'])));
        $this->assertSame('fire_needed', $this->refusal(fn () => $this->load($s, 10, ['out_on' => '2027-01-12'])));
        $lot = $this->load($s, 1000);
        KilnWork::fire($lot, '2027-01-12', null);
        $this->assertSame('fire_out_before', $this->refusal(fn () => KilnWork::fire($lot, '2027-01-12', '2027-01-11')));
        $lot->refresh();
        $this->assertSame('out_before_fire', $this->refusal(fn () => KilnWork::out($lot, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-11', 'good' => 5], $by)));
        KilnWork::out($lot, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-13', 'good' => 5], $by);
        $this->assertSame('fire_after_out', $this->refusal(fn () => KilnWork::fire($lot, '2027-01-14', null)));
        $this->assertSame('start_after_work', $this->refusal(fn () => Seasons::change($s, ['name' => $s->name, 'starts_on' => '2027-01-11'])));
        Seasons::change($s, ['name' => $s->name, 'starts_on' => '2027-01-10']);
        $this->assertSame('2027-01-10', $s->operation->fresh()->starts_on->toDateString());
        $this->assertSame('has_work', $this->refusal(fn () => Seasons::wait($s)));
    }

    public function test_a_named_sardar_gets_his_work_and_it_goes_with_the_row(): void
    {
        $s = $this->season();
        $sardar = $this->sardar();
        $raw = $this->raw($s, 5000, ['party_id' => $sardar]);
        $lot = $this->load($s, 4000, ['party_id' => $sardar]);
        $out = KilnWork::out($lot, ['form_key' => (string) Str::uuid(), 'day' => '2027-01-15', 'good' => 3000, 'broken' => 100, 'party_id' => $sardar], (string) $this->user->id);
        $work = WorkEntry::query()->withoutGlobalScopes()->where('party_id', $sardar)->orderBy('day')->get();
        $this->assertSame([['raw', 5000, true], ['load', 4000, true], ['unload', 3100, true]], $work->map(fn ($e) => [$e->step, (int) $e->qty, $e->contract])->all());
        $this->assertSame([(string) $s->operation_id], $work->pluck('operation_id')->unique()->values()->all());
        $this->assertSame([['raw' => 5000, 'load' => 4000, 'unload' => 3100]], array_map(fn ($p) => array_intersect_key($p, ['raw' => 1, 'load' => 1, 'unload' => 1]), Kiln::people($s)));

        // What came after must still hold.
        $by = (string) $this->user->id;
        $this->assertSame('was_loaded', $this->refusal(fn () => KilnWork::undo($raw, 'wrong day', $by)));
        $this->assertSame('was_taken_out', $this->refusal(fn () => KilnWork::undo($lot, 'wrong day', $by)));
        $this->assertSame('why', $this->refusal(fn () => KilnWork::undo($out, '', $by)));
        KilnWork::undo($out, 'wrong day', $by);
        $this->assertSame('gone', $this->refusal(fn () => KilnWork::undo($out, 'wrong day', $by)));
        KilnWork::undo($lot, 'wrong day', $by);
        KilnWork::undo($raw, 'wrong day', $by);
        $this->assertSame(Kiln::NOTHING, array_replace(Kiln::NOTHING, Kiln::now($s)));
        $this->assertCount(0, Entries::of('brick_raw', [(string) $raw->id]));
        $this->assertSame(0, WorkEntry::query()->withoutGlobalScopes()->whereNull('dropped_at')->count());
        // The number of a round that was taken back is free again.
        $this->raw($s, 10);
        $this->assertSame(1, $this->load($s, 10)->number);
    }

    public function test_a_worker_needs_hr_and_a_reckoned_row_stays(): void
    {
        $s = $this->season();
        $by = (string) $this->user->id;
        $this->modulesOn(['M79']);
        $worker = (string) People::add($this->business->fresh(), ['name' => 'Worker'])->getKey();
        $raw = $this->raw($s, 2000, ['party_id' => $worker]);
        $this->assertFalse($raw->contract);
        Rates::save($this->business, Trades::BRICK, null, ['step' => 'raw', 'basis' => 'piece', 'per_qty' => '1000', 'rate_paisa' => 70000, 'starts_on' => '2026-11-01'], $by);
        $this->assertSame([140000, 70000], [KilnCosts::season($this->business, $s)['wages']['open'], KilnCosts::season($this->business, $s)['raw']]);
        Reckon::save($this->business, Trades::BRICK, '2027-01-16', [$worker => ['seen' => 140000]], (string) Str::uuid(), $by);
        $f = KilnCosts::season($this->business, $s);
        $this->assertSame([140000, 140000, 0, 70000], [$f['kinds']['wages'], $f['total'], $f['wages']['open'], $f['raw']], 'reckoned: now in the books, still counted once');
        $this->assertSame('reckoned', $this->refusal(fn () => KilnWork::undo($raw, 'wrong day', $by)));
        $this->assertTrue($raw->fresh()->stands(), 'the row and the work stay together');

        BusinessModule::query()->withoutGlobalScopes()->where('business_id', $this->business->id)->where('module', 'M79')->update(['enabled' => false]);
        $this->freshAccess();
        $this->business = $this->business->fresh();
        $this->assertSame('person', $this->refusal(fn () => $this->raw($s, 10, ['party_id' => $worker])));
        $this->assertSame([], Hands::options($this->business));
    }

    public function test_money_ahead_is_shown_before_closing(): void
    {
        $this->cashIn();
        $this->actingAs($this->user);
        $s = $this->season('2027-28', '2027-11-01');
        $sardar = $this->sardar();
        Dadons::give($this->business, ['form_key' => (string) Str::uuid(), 'operation_id' => (string) $s->operation_id, 'party_id' => $sardar, 'day' => '2027-01-15', 'paisa' => 2000000, 'account_id' => $this->cash(), 'words' => null], (string) $this->user->id);
        $this->assertSame(['people' => 1, 'paisa' => 2000000], Seasons::unsettled($s));
        $this->assertSame('has_work', $this->refusal(fn () => Seasons::cancel($s, 'not this year')));
        $this->assertSame(0, KilnCosts::season($this->business, $s)['total'], 'a loan is no cost');
        Seasons::start($s);
        $this->get(route('panel.brick_seasons.show', $s))->assertOk()->assertSee('৳২০,০০০.০০');
        $this->only(['commerce.brick.season.view', 'commerce.brick.season.manage']);
        $this->get(route('panel.brick_seasons.show', $s))->assertOk()->assertSee(__('brick_seasons.close.dadon', ['n' => '১']))->assertDontSee('২০,০০০');
    }

    public function test_nobody_else_is_a_hand(): void
    {
        $s = $this->season();
        $supplier = (string) Suppliers::quickAdd($this->business, 'Coal shop')->getKey();
        $this->assertSame('person', $this->refusal(fn () => $this->raw($s, 10, ['party_id' => $supplier])));
        $this->assertSame(0, DB::table('brick_raws')->count());
    }

    public function test_a_form_sent_twice_is_written_once(): void
    {
        $s = $this->season();
        $key = (string) Str::uuid();
        $this->assertTrue($this->raw($s, 700, ['form_key' => $key])->is($this->raw($s, 700, ['form_key' => $key])));
        $this->load($s, 700, ['form_key' => $key]);
        $lot = $this->load($s, 700, ['form_key' => $key]);
        $out = fn () => KilnWork::out($lot, ['form_key' => $key, 'day' => '2027-01-15', 'good' => 700], (string) $this->user->id);
        $this->assertTrue($out()->is($out()));
        $this->assertSame([700, 700], [Kiln::now($s)['made'], Kiln::now($s)['good']]);
    }
}
