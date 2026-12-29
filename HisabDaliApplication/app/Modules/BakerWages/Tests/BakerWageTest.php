<?php

namespace App\Modules\BakerWages\Tests;

use App\Models\AuditLog;
use App\Modules\BakeBatches\Support\Batches;
use App\Modules\BakerWages\Models\BakerWageLine;
use App\Modules\BakerWages\Models\BakerWageRun;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\BakerWages\Support\Pays;
use App\Modules\BakerWages\Support\Rates;
use App\Modules\BakerWages\Support\Reckon;
use App\Modules\BakerWages\Support\Slip;
use App\Modules\BakerWages\Support\WageBook;
use App\Modules\BakerWages\Support\WageReport;
use App\Modules\BakerWages\Support\Work;
use App\Modules\Home\Tests\Ids;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M67.05 Rates by quantity, batch and day, shares, reckoning, advance, paying, taking back and the report. Added by hand (batch 40). */
class BakerWageTest extends TestCase
{
    use MakerSetup;
    use RefreshDatabase;

    public function test_a_batch_is_reckoned_once_and_paid(): void
    {
        $this->rate('rasgulla', 50, per: '100');
        $this->bake('rasgulla', 250, ['maker_party_id' => (string) $this->karim->id]);
        $this->bake('rasgulla', 100); // nobody written
        $key = '0190aaaa-0000-7000-8000-000000000001';
        $run = $this->reckon([$this->karim], key: $key)->first();

        $this->assertSame([1, 125_00, 125_00], [$run->batches, $run->work_paisa, $run->total_paisa]);
        $this->assertSame([125_00, -125_00], [$this->net('5140'), $this->net('2020')]);
        $this->assertStringStartsWith('AV', (string) $run->voucher->number);
        // The same form again, and another one: nothing twice.
        $this->assertTrue($this->reckon([$this->karim], key: $key)->first()->is($run));
        $this->refuses('nothing', fn () => $this->reckon([$this->karim]));

        $pay = '0190aaaa-0000-7000-8000-000000000002';
        $this->pay($this->karim, 100, key: $pay);
        $this->pay($this->karim, 100, key: $pay);
        $this->assertSame(25_00, $this->owedTo($this->karim));
        $this->assertSame(['before' => 0, 'paid' => 100_00, 'left' => 25_00], WageBook::around($run));
        $this->refuses('ahead', fn () => $this->pay($this->karim, 26));
        $this->assertCount(1, Work::nobody($this->business));

        // No sum in the change log.
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'commerce.bakery.wage%')->get()->map(fn ($a) => $a->only(['summary', 'meta', 'before', 'after']))->toJson();
        $this->assertStringNotContainsString('125', Ids::without($log));
        $this->assertStringNotContainsString('12500', $log);
    }

    public function test_the_indexes_keep_batch_and_day_from_being_paid_twice(): void
    {
        $this->rate(null, 700, 'day');
        $this->bake('sandesh', 5, ['maker_party_id' => (string) $this->karim->id]);
        $lines = $this->reckon([$this->karim])->first()->lines;
        $this->assertSame(['batch', 'day'], $lines->pluck('kind')->all());

        foreach ($lines as $line) {
            try {
                \DB::transaction(fn () => (new BakerWageLine)->forceFill(array_diff_key($line->getAttributes(), ['id' => 1]))->save());
                $this->fail($line->kind.' was written twice');
            } catch (UniqueConstraintViolationException) {
            }
        }
    }

    public function test_the_most_particular_rate_of_the_day_counts(): void
    {
        $id = fn ($p) => (string) $p->id;
        $this->rate(null, 10, 'batch');
        $old = $this->rate('sandesh', 30, per: '1');
        $this->rate('sandesh', 40, per: '1', more: ['starts_on' => '2027-01-13']);
        $this->rate(null, 600, 'day', more: ['party_id' => $id($this->rahim)]);
        $this->rate('rasgulla', 0, 'batch', more: ['party_id' => $id($this->rahim)]);
        $table = Rates::table($this->business);
        $of = fn (string $good, $who, string $day) => Rates::find($table, $this->goods[$good], $id($who), $day)?->rate_paisa;

        $this->assertSame([30_00, 40_00, 10_00], [$of('sandesh', $this->karim, '2027-01-12'), $of('sandesh', $this->karim, '2027-01-13'), $of('rasgulla', $this->karim, '2027-01-14')]);
        // His own comes before the common one of the good; ৳0 is no rate, the next one counts.
        $this->assertSame([600_00, 600_00], [$of('sandesh', $this->rahim, '2027-01-14'), $of('rasgulla', $this->rahim, '2027-01-14')]);
        $this->assertNull($of('sandesh', $this->karim, '2026-12-31'));

        $this->refuses('rate_there', fn () => $this->rate('sandesh', 45, 'batch'));
        $this->refuses('per_qty', fn () => $this->rate('sandesh', 45, more: ['starts_on' => '2027-01-20']));
        $this->refuses('day_all', fn () => $this->rate('sandesh', 45, 'day', more: ['starts_on' => '2027-01-20']));

        $this->bake('sandesh', 2.5, ['maker_party_id' => $id($this->karim)], '2027-01-12');
        $this->bake('sandesh', 2.5, ['maker_party_id' => $id($this->karim)], '2027-01-14');
        $run = $this->reckon([$this->karim])->first();
        $this->assertSame(175_00, $run->total_paisa);
        $this->refuses('rate_used', fn () => Rates::delete($old));
        $this->refuses('rate_used', fn () => Rates::save($this->business, $old, ['item_id' => null, 'party_id' => null, 'basis' => 'batch', 'per_qty' => null, 'rate_paisa' => 1, 'starts_on' => '2027-01-01', 'note' => null], $this->by));
    }

    public function test_a_day_is_paid_once_however_many_batches(): void
    {
        $this->rate(null, 700, 'day');
        $mine = ['maker_party_id' => (string) $this->karim->id];
        $this->bake('sandesh', 5, $mine, '2027-01-13');
        $this->bake('rasgulla', 100, $mine, '2027-01-13');
        $this->bake('rasgulla', 100, $mine);
        $run = $this->reckon([$this->karim])->first();
        $this->assertSame([3, 1400_00], [$run->batches, $run->total_paisa]);
        // One more batch of a day that is paid: it belongs to that day.
        $this->bake('sandesh', 1, $mine);
        $later = $this->reckon([$this->karim])->first();
        $this->assertSame([1, 0, null], [$later->batches, $later->total_paisa, $later->voucher_id]);
        $rows = collect(Slip::rows($run->load('lines.item.baseUnit')))->keyBy('what');
        $this->assertSame(1400_00, $rows[__('baker_wages.slip.days_worked')]['paisa']);
        $this->assertStringContainsString('Rasgulla', Slip::text($run, 'X'));
    }

    public function test_several_share_a_batch_to_the_paisa(): void
    {
        $this->rate('rasgulla', 100, 'batch');
        $third = Makers::add($this->business, ['name' => 'Selim']);
        $batch = $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id]);
        Work::divide($this->business, $batch, [(string) $this->karim->id => 1, (string) $this->rahim->id => 1, (string) $third->id => 1]);
        $sums = $this->reckon([$this->karim, $this->rahim, $third])->pluck('total_paisa');
        $this->assertSame(100_00, $sums->sum());
        $this->assertEqualsCanonicalizing([33_33, 33_34, 33_33], $sums->all());
        $this->refuses('batch_paid', fn () => Work::divide($this->business, $batch, [(string) $this->karim->id => 1]));

        // Two to one; then back to one maker.
        $next = $this->bake('rasgulla', 100);
        Work::divide($this->business, $next, [(string) $this->karim->id => 1, (string) $this->rahim->id => 2]);
        $plan = Reckon::plan($this->business, '2027-01-14')['people'];
        $this->assertSame([33_33, 66_67], [$plan[(string) $this->karim->id]['sum'], $plan[(string) $this->rahim->id]['sum']]);
        Work::divide($this->business, $next, [(string) $this->rahim->id => 1]);
        $this->assertSame([(string) $this->rahim->id => 1], Work::shares($next->fresh()));
        $this->assertSame(100_00, Reckon::plan($this->business, '2027-01-14')['people'][(string) $this->rahim->id]['sum']);
        Work::divide($this->business, $next, []);
        $this->assertTrue(Work::nobody($this->business)->contains($next));
    }

    public function test_batches_without_a_maker_are_filled_in_one_go(): void
    {
        $this->rate(null, 50, 'batch');
        $ids = [(string) $this->bake('rasgulla', 100)->id, (string) $this->bake('sandesh', 2)->id];
        $taken = $this->bake('sandesh', 1, ['maker_party_id' => (string) $this->karim->id]);
        $this->assertSame(2, Work::give($this->business, (string) $this->rahim->id, [...$ids, (string) $taken->id]));
        $this->assertSame((string) $this->karim->id, (string) $taken->fresh()->maker_party_id);
        $this->refuses('no_batches', fn () => Work::give($this->business, (string) $this->rahim->id, $ids));
        $this->assertSame(100_00, $this->reckon([$this->rahim])->first()->total_paisa);
    }

    public function test_a_batch_that_was_reckoned_is_not_taken_back_before_the_reckoning(): void
    {
        $this->rate(null, 50, 'batch');
        $batch = $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id]);
        $run = $this->reckon([$this->karim])->first();
        $this->refuses('baker_wage_reckoned', fn () => Batches::undo($batch, 'Written wrongly', $this->by));
        $this->refuses('baker_wage_reckoned', fn () => Vouchers::reverse($batch->fresh()->voucher, 'Written wrongly', $this->by));
        $this->assertTrue($batch->fresh()->isDone());

        $this->pay($this->karim, 20);
        // Taken back from the page of vouchers: the batch is free, the money stays as an advance.
        Vouchers::reverse($run->voucher, 'Written wrongly', $this->by);
        $this->assertFalse($run->fresh()->stands());
        $this->assertSame(-20_00, $this->owedTo($this->karim));
        Batches::undo($batch->fresh(), 'Written wrongly', $this->by);
        $this->assertCount(0, Work::due($this->business, '2027-01-14'));
        $this->refuses('batch_gone', fn () => Work::divide($this->business, $batch, []));
    }

    public function test_hand_advance_and_undo(): void
    {
        $this->rate(null, 300, 'batch');
        $this->pay($this->karim, 500, true);
        $this->clockAt('2027-01-14 13:00');
        $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id]);
        $this->refuses('words', fn () => $this->reckon([$this->karim], ['add' => 50_00]));
        $this->refuses('below', fn () => $this->reckon([$this->karim], ['less' => 301_00, 'less_words' => 'Burnt']));
        $run = $this->reckon([$this->karim], ['less' => 50_00, 'less_words' => 'Burnt'])->first();
        $this->assertSame([300_00, -50_00, 250_00], [$run->work_paisa, $run->hand_paisa, $run->total_paisa]);
        $this->assertSame(['before' => -500_00, 'paid' => 0, 'left' => -250_00], WageBook::around($run));
        $pay = $this->pay($this->rahim, 100, true);
        Pays::undo($pay, 'Written wrongly', $this->by);
        $this->refuses('undone', fn () => Pays::undo($pay, 'Written wrongly', $this->by));
        $this->assertSame(0, $this->owedTo($this->rahim));
        Reckon::undo($run, 'Written wrongly', $this->by);
        $this->refuses('undone', fn () => Reckon::undo($run, 'Written wrongly', $this->by));
        $this->assertSame(300_00, $this->reckon([$this->karim])->first()->total_paisa);
    }

    public function test_the_reckoning_must_be_what_the_page_showed_and_waits_for_rates(): void
    {
        $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id], '2027-01-10');
        $plan = Reckon::plan($this->business, '2027-01-14');
        $this->assertSame([1, 0], [$plan['people'][(string) $this->karim->id]['unrated'], $plan['people'][(string) $this->karim->id]['sum']]);
        $this->assertSame(1, $plan['unrated'][$this->goods['rasgulla']]['n']);
        $this->rate(null, 50, 'batch');
        $row = ['seen' => 0, 'add' => 0, 'add_words' => null, 'less' => 0, 'less_words' => null];
        $this->refuses('moved', fn () => Reckon::save($this->business, '2027-01-14', [(string) $this->karim->id => $row], '0190aaaa-0000-7000-8000-000000000009', $this->by));
        // Settled on paper before this day.
        Makers::since($this->business, '2027-01-11');
        $this->assertCount(0, Work::due($this->business, '2027-01-14'));
    }

    public function test_the_report_agrees_with_the_books(): void
    {
        $this->rate('rasgulla', 50, per: '100');
        $this->rate(null, 700, 'day', more: ['party_id' => (string) $this->rahim->id]);
        $this->bake('rasgulla', 200, ['maker_party_id' => (string) $this->karim->id]);
        $this->bake('sandesh', 4, ['maker_party_id' => (string) $this->rahim->id]);
        $this->reckon([$this->karim, $this->rahim], ['add' => 30_00, 'add_words' => 'Night work']);
        Reckon::undo($this->reckonAgain(), 'Written wrongly', $this->by);
        $period = ReportPeriod::make('custom', '2027-01-01', '2027-01-31', 'this_month');

        foreach (WageReport::BY as $by) {
            $report = WageReport::report($this->business, $period, $by);
            $this->assertSame($this->net('5140'), $report['sums']['total'], $by);
            $this->assertSame($report['sums']['total'], array_sum(array_column($report['rows'], 'total')), $by);
        }

        $goods = collect(WageReport::report($this->business, $period, 'good')['rows'])->keyBy('name');
        $this->assertSame([100_00, 1], [$goods['Rasgulla']['wages'], $goods['Rasgulla']['batches']]);
        $this->assertSame(0, $goods['Sandesh']['wages']);
        $this->assertSame(830_00, $this->net('5140'));
    }

    private function reckonAgain(): BakerWageRun
    {
        $this->bake('rasgulla', 100, ['maker_party_id' => (string) $this->karim->id]);

        return $this->reckon([$this->karim])->first();
    }
}
