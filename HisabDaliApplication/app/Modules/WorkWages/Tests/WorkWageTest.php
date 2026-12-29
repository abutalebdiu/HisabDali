<?php

namespace App\Modules\WorkWages\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\FactoryOrders\Support\FactoryRuns;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Modules\WorkWages\Support\Days;
use App\Modules\WorkWages\Support\Entries;
use App\Modules\WorkWages\Support\Pays;
use App\Modules\WorkWages\Support\Rates;
use App\Modules\WorkWages\Support\Reckon;
use App\Modules\WorkWages\Support\RunMakers;
use App\Modules\WorkWages\Support\Shared;
use App\Modules\WorkWages\Support\Slip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M70.03 Rates, work, days, reckoning, paying and taking back. Added by hand (batch 42). */
class WorkWageTest extends TestCase
{
    use RefreshDatabase;
    use WorkSetup;

    public function test_the_narrowest_rate_counts_and_the_worth_is_fixed_at_that_moment(): void
    {
        $bucket = $this->goods['bucket'];
        $this->assertNull($this->work($this->karim, ['item_id' => $bucket])->amount_paisa);
        $this->rate(2);
        $this->assertSame([20_00, 1], [(int) WorkEntry::query()->withoutGlobalScope('business')->sum('amount_paisa'), WorkEntry::query()->withoutGlobalScope('business')->count()]); // what waited has its worth now
        $this->rate(3, '1', ['step' => 'Polish']);
        $this->rate(48, '12', ['item_id' => $bucket]);
        $this->rate(5, '1', ['item_id' => $bucket, 'step' => 'polish ']);
        $this->assertSame(20_00, WorkEntry::query()->withoutGlobalScope('business')->first()->amount_paisa);
        $this->assertSame([20_00, 30_00, 40_00, 50_00], [$this->work($this->karim)->amount_paisa, $this->work($this->karim, ['step' => ' polish'])->amount_paisa, $this->work($this->karim, ['item_id' => $bucket])->amount_paisa, $this->work($this->karim, ['item_id' => $bucket, 'step' => 'POLISH'])->amount_paisa]);
        $this->rate(9, '1', ['party_id' => (string) $this->karim->id]);
        $this->assertSame([90_00, 50_00], [$this->work($this->karim, ['item_id' => $bucket, 'step' => 'Polish'])->amount_paisa, $this->work($this->rahim, ['item_id' => $bucket, 'step' => 'Polish'])->amount_paisa]);
        // Ended: the next one that is less particular; before its first day a rate is none.
        $this->rate(0, '1', ['party_id' => (string) $this->karim->id, 'starts_on' => '2027-01-10']);
        $this->assertSame([50_00, 90_00, null], [$this->work($this->karim, ['item_id' => $bucket, 'step' => 'Polish'])->amount_paisa, $this->work($this->karim, ['day' => '2027-01-09'])->amount_paisa, $this->work($this->karim, ['day' => '2026-12-31'])->amount_paisa]);
        $this->refuses('rate_there', fn () => $this->rate(7, '1', ['step' => 'POLISH']));
        $this->refuses('day_one', fn () => $this->rate(500, null, ['basis' => 'day']));
        $this->refuses('person', fn () => $this->rate(5, '1', ['party_id' => (string) Str::uuid()]));
        $this->refuses('good', fn () => $this->rate(5, '1', ['item_id' => (string) Str::uuid()]));
    }

    public function test_a_rate_can_be_changed_until_something_was_reckoned_with_it(): void
    {
        $rate = $this->rate(2);
        $e = $this->work($this->karim);
        $values = ['basis' => 'piece', 'per_qty' => '1', 'rate_paisa' => 3_00, 'starts_on' => '2027-01-01'];
        Rates::save($this->business, 'factory', $rate, $values, $this->by);
        $this->assertSame(30_00, $e->fresh()->amount_paisa);
        $this->assertSame((string) $rate->id, (string) Rates::put($this->business, 'factory', ['rate_paisa' => 4_00] + $values, $this->by)->id);
        $this->assertSame(40_00, $e->fresh()->amount_paisa);
        $run = $this->reckon([$this->karim])->first();
        $this->refuses('rate_used', fn () => Rates::save($this->business, 'factory', $rate->fresh(), $values, $this->by));
        $this->refuses('rate_used', fn () => Rates::delete($rate->fresh()));
        Reckon::undo($run, 'Written wrongly', $this->by);
        Rates::delete($rate->fresh());
        $this->assertNull($e->fresh()->amount_paisa);
    }

    public function test_people_of_a_run_share_the_pieces_to_the_last_paisa(): void
    {
        $this->rate(1, '3');
        $order = $this->order('bucket', 100);
        $run = $this->make($order, 100, 0, ['people' => [['id' => (string) $this->karim->id, 'share' => 2, 'step' => 'Mould'], ['id' => (string) $this->rahim->id, 'share' => 1, 'step' => 'mould'], ['id' => (string) $this->rahim->id, 'step' => 'Polish']]]);
        $rows = RunMakers::of([(string) $run->id])->flatten(1);
        $this->assertSame(3, $rows->count());
        $mould = $rows->filter(fn ($e) => mb_strtolower((string) $e->step) === 'mould');
        $this->assertSame([100.0, 33_33], [(float) $mould->sum(fn ($e) => (float) $e->qty), (int) $mould->sum('amount_paisa')]);
        $this->assertSame(['100.000', 33_33, (string) $order->operation_id], [$rows->firstWhere('step', 'Polish')->qty, $rows->firstWhere('step', 'Polish')->amount_paisa, (string) $rows->first()->operation_id]);
        $this->assertSame(['reckoned' => 0, 'open' => 66_66, 'unrated' => 0], Entries::byOperation($this->business, [(string) $order->operation_id])[(string) $order->operation_id]);

        // Reckoned: neither who made it nor the run is changed before that reckoning is taken back.
        $done = $this->reckon([$this->karim, $this->rahim]);
        $this->assertSame(['reckoned' => 66_66, 'open' => 0, 'unrated' => 0], Entries::byOperation($this->business, [(string) $order->operation_id])[(string) $order->operation_id]);
        $this->refuses('reckoned', fn () => RunMakers::write($run, [], $this->by));
        $this->refuses('work_wage_reckoned', fn () => FactoryRuns::undo($run, 'Written wrongly', $this->by));
        $this->refuses('work_wage_reckoned', fn () => Vouchers::reverse($run->fresh()->voucher, 'Written wrongly', $this->by));
        $this->assertTrue($run->fresh()->isDone());
        $done->each(fn (WorkWageRun $r) => Reckon::undo($r, 'Written wrongly', $this->by));
        FactoryRuns::undo($run, 'Written wrongly', $this->by);
        $this->assertSame(0, WorkEntry::query()->withoutGlobalScope('business')->standing()->count());
        $this->booksAgree();
    }

    public function test_who_made_a_run_can_be_written_later_and_changed(): void
    {
        $run = $this->make($this->order('bucket', 10), 10);
        RunMakers::write($run, [['id' => (string) $this->karim->id, 'step' => null, 'share' => 1, 'paisa' => null]], $this->by);
        RunMakers::write($run, [['id' => (string) $this->rahim->id, 'step' => null, 'share' => 1, 'paisa' => null]], $this->by);
        $this->assertSame([(string) $this->rahim->id], RunMakers::of([(string) $run->id])->flatten(1)->pluck('party_id')->all());
        $this->refuses('person', fn () => RunMakers::write($run, [['id' => (string) Str::uuid(), 'step' => null, 'share' => 1, 'paisa' => null]], $this->by));
        $this->assertSame([(string) $this->rahim->id], RunMakers::of([(string) $run->id])->flatten(1)->pluck('party_id')->all());
        $spoilt = $this->make($this->order('bucket', 10), 0, 5);
        $this->refuses('no_pieces', fn () => RunMakers::write($spoilt, [['id' => (string) $this->rahim->id, 'step' => null, 'share' => 1, 'paisa' => null]], $this->by));
    }

    public function test_day_wages_come_from_the_attendance_book(): void
    {
        $this->rate(500, null, ['basis' => 'day', 'party_id' => (string) $this->karim->id]);
        $this->rate(2);
        $this->came($this->karim, ['2027-01-11' => 'present', '2027-01-12' => 'late', '2027-01-13' => 'half', '2027-01-14' => 'absent']);
        $this->came($this->rahim, ['2027-01-11' => 'present']);
        // Paid by the day, his pieces are written and worth nothing more; an own piece rate would count.
        $this->assertSame(0, $this->work($this->karim)->amount_paisa);
        $order = $this->order('mug', 10);
        Days::order($this->business, 'factory', (string) $this->karim->id, '2027-01-12', (string) $order->operation_id, $this->by);
        $this->refuses('no_day', fn () => Days::order($this->business, 'factory', (string) $this->karim->id, '2027-01-14', (string) $order->operation_id, $this->by));
        $this->refuses('order', fn () => Days::order($this->business, 'factory', (string) $this->karim->id, '2027-01-11', (string) Str::uuid(), $this->by));
        $this->assertSame(500_00, Entries::byOperation($this->business, [(string) $order->operation_id])[(string) $order->operation_id]['open']);
        $plan = Reckon::plan($this->business, 'factory', '2027-01-14')['people'];
        $this->assertSame([1250_00, 4], [$plan[(string) $this->karim->id]['sum'], $plan[(string) $this->karim->id]['n']]);
        $this->assertArrayNotHasKey((string) $this->rahim->id, $plan);
        $run = $this->reckon([$this->karim])->first();
        $this->assertSame([1250_00, 1250_00], [$run->total_paisa, $this->owedTo($this->karim)]);
        $this->assertSame(500_00, (int) DB::table('ledger_lines')->where('operation_id', $order->operation_id)->sum('debit'));
        $this->assertSame([], Reckon::plan($this->business, 'factory', '2027-01-14')['people']);
        $this->refuses('reckoned', fn () => Days::order($this->business, 'factory', (string) $this->karim->id, '2027-01-11', (string) $order->operation_id, $this->by));
        // Undone, the days are free; one that HR has as absent by now is gone.
        Reckon::undo($run, 'Written wrongly', $this->by);
        $this->came($this->karim, ['2027-01-12' => 'absent']);
        $this->assertSame(750_00, $this->reckon([$this->karim])->first()->total_paisa);
        $this->assertSame(0, (int) DB::table('ledger_lines')->where('operation_id', $order->operation_id)->selectRaw('sum(debit - credit) as n')->value('n'));
        $this->booksAgree();
    }

    public function test_a_job_waits_for_its_sum(): void
    {
        $order = $this->order('mug', 10);
        $job = $this->work($this->karim, ['kind' => 'job', 'qty' => null, 'step' => 'Machine set', 'operation_id' => (string) $order->operation_id]);
        $this->assertSame(['reckoned' => 0, 'open' => 0, 'unrated' => 1], Entries::byOperation($this->business, [(string) $order->operation_id])[(string) $order->operation_id]);
        $this->refuses('nothing', fn () => $this->reckon([$this->karim]));
        $this->refuses('sum', fn () => Entries::agree($job, 0));
        Entries::agree($job, 1500_00);
        $this->assertSame(1500_00, $this->reckon([$this->karim])->first()->total_paisa);
        $this->refuses('reckoned', fn () => Entries::agree($job, 10_00));
        $this->refuses('reckoned', fn () => Entries::dropOne($job));
    }

    public function test_more_and_less_by_hand_and_the_cost_of_each_order(): void
    {
        $this->rate(1);
        [$a, $b] = [$this->order('mug', 10), $this->order('bucket', 10)];
        $this->work($this->karim, ['operation_id' => (string) $a->operation_id, 'qty' => '100']);
        $this->work($this->karim, ['operation_id' => (string) $b->operation_id, 'qty' => '200']);
        $this->work($this->karim, ['qty' => '10']);
        $this->refuses('words', fn () => $this->reckon([$this->karim], ['add' => 10_00]));
        $this->refuses('below', fn () => $this->reckon([$this->karim], ['less' => 400_00, 'less_words' => 'Too much']));
        $this->assertSame(0, WorkWageRun::query()->withoutGlobalScope('business')->count());
        // ৳10 stand without an order and go first; the other ৳31 go off both orders by their size.
        $run = $this->reckon([$this->karim], ['less' => 41_00, 'less_words' => 'Broken tool'])->first();
        $of = fn ($o) => Entries::byOperation($this->business, [(string) $o->operation_id])[(string) $o->operation_id]['reckoned'];
        $this->assertSame([269_00, 269_00], [$run->total_paisa, $of($a) + $of($b)]);
        $this->assertSame(89_67, $of($a));
        $this->booksAgree();
        $text = Slip::text($run->load(['party', 'lines.item.baseUnit']), 'Shop');
        $this->assertStringContainsString('Broken tool', $text);
        Reckon::undo($run, 'Written wrongly', $this->by);
        // More by hand stands without an order when there were several.
        $this->assertSame(310_00 + 50_00, $this->reckon([$this->karim], ['add' => 50_00, 'add_words' => 'Bonus'])->first()->total_paisa);
        $this->assertSame([100_00, 200_00], [$of($a), $of($b)]);
        $this->booksAgree();
    }

    public function test_once_for_a_form_and_never_twice(): void
    {
        $this->rate(2);
        $this->work($this->karim);
        $key = (string) Str::uuid();
        $run = $this->reckon([$this->karim], [], '2027-01-14', $key)->first();
        $this->assertSame((string) $run->id, (string) $this->reckon([$this->karim], [], '2027-01-14', $key)->first()->id);
        $this->refuses('moved', fn () => Reckon::save($this->business, 'factory', '2027-01-14', [(string) $this->karim->id => ['seen' => 20_00]], (string) Str::uuid(), $this->by));
        $this->refuses('person', fn () => Reckon::save($this->business, 'factory', '2027-01-14', [(string) Str::uuid() => ['seen' => 0]], (string) Str::uuid(), $this->by));
        $this->refuses('nobody', fn () => Reckon::save($this->business, 'factory', '2027-01-14', [], (string) Str::uuid(), $this->by));
        $pay = (string) Str::uuid();
        $this->pay($this->karim, 15, false, $pay);
        $this->pay($this->karim, 15, false, $pay);
        $this->assertSame(5_00, $this->owedTo($this->karim));
        $this->refuses('undone', function () use ($run) {
            Reckon::undo($run, 'Written wrongly', $this->by);
            Reckon::undo($run, 'Written wrongly', $this->by);
        });
        $source = ['source_type' => 'hand', 'source_id' => (string) Str::uuid()];
        $this->work($this->karim, $source);
        $this->refuses('entry_there', fn () => $this->work($this->karim, $source));
        $this->booksAgree();
    }

    public function test_paying_ahead_and_taking_back_from_the_common_page(): void
    {
        $this->rate(2);
        $this->work($this->karim, ['qty' => '100']);
        $run = $this->reckon([$this->karim])->first();
        $this->refuses('ahead', fn () => $this->pay($this->karim, 250));
        $pay = $this->pay($this->karim, 250, true);
        $this->assertSame([50_00, -50_00], [$pay->ahead_paisa, $this->owedTo($this->karim)]);
        $this->work($this->karim, ['qty' => '30']);
        $this->reckon([$this->karim]);
        $this->assertSame(10_00, $this->owedTo($this->karim));
        Vouchers::reverse($pay->voucher, 'Written wrongly', $this->by);
        $this->assertSame(260_00, $this->owedTo($this->karim));
        Vouchers::reverse($run->voucher, 'Written wrongly', $this->by);
        $this->assertFalse($run->fresh()->stands());
        $this->assertSame([60_00, 200_00], [$this->owedTo($this->karim), Reckon::plan($this->business, 'factory', '2027-01-14')['people'][(string) $this->karim->id]['sum']]);
        $this->refuses('undone', fn () => Pays::undo($pay, 'Written wrongly', $this->by));
        $this->booksAgree();
    }

    public function test_an_agreed_sum_stays_when_somebody_without_sums_writes_the_people_again(): void
    {
        $run = $this->make($this->order('bucket', 200), 200);
        $row = fn ($who, array $more) => $more + ['id' => (string) $who->id];
        RunMakers::write($run, Shared::rows([$row($this->karim, ['step' => 'Set', 'sum' => '500']), $row($this->karim, ['share' => 2, 'sum' => '']), $row($this->rahim, ['share' => 1, 'sum' => ''])]), $this->by);
        RunMakers::write($run, Shared::rows([$row($this->karim, ['step' => 'set']), $row($this->karim, ['share' => 1]), $row($this->rahim, ['share' => 1])]), $this->by);
        $rows = RunMakers::of([(string) $run->id])->flatten(1);
        $this->assertSame([500_00], $rows->where('kind', 'job')->pluck('amount_paisa')->values()->all());
        $this->assertSame(['100.000', '100.000'], $rows->where('kind', 'piece')->pluck('qty')->values()->all());
        // With the box for a sum left empty it is work by the piece.
        RunMakers::write($run, Shared::rows([$row($this->karim, ['step' => 'Set', 'sum' => ''])]), $this->by);
        $this->assertSame(['piece'], RunMakers::of([(string) $run->id])->flatten(1)->pluck('kind')->all());
    }

    public function test_the_own_data_and_a_deleted_account(): void
    {
        $this->rate(2, '1', ['note' => 'Secret rate']);
        $this->work($this->karim, ['words' => 'Secret work']);
        $this->reckon([$this->karim], ['add' => 5_00, 'add_words' => 'Secret bonus']);
        $this->pay($this->karim, 25);
        $sets = collect(ExportSets::business($this->business)['sets'] ?? ExportSets::business($this->business));
        $this->assertStringContainsString('work_wage_payments', json_encode($sets->pluck('key')->all() ?: $sets->flatten(1)->pluck('key')->all()));
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        Reckon::forget($this->by);

        foreach (['work_wage_rates' => 'note', 'work_entries' => 'words', 'work_wage_lines' => 'words'] as $table => $column) {
            $this->assertSame(0, DB::table($table)->where($column, 'like', 'Secret%')->count(), $table);
        }
        $this->booksAgree();
    }
}
