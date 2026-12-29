<?php

namespace App\Modules\DiagReagents\Tests;

use App\Models\Unit;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\DiagReagents\Models\DiagReagent;
use App\Modules\DiagReagents\Models\ReagentUse;
use App\Modules\DiagReagents\Models\ReagentUseLine;
use App\Modules\DiagReagents\Support\Reagents;
use App\Modules\DiagReagents\Support\ReagentSettings;
use App\Modules\DiagReagents\Support\TestSupplies;
use App\Modules\DiagReagents\Support\Uses;
use App\Modules\DiagReferrers\Tests\CentreSetup;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M77.04 The stock of reagents in odd orders: what waits stays waiting, a lot that was good on the day of the use, a closed month, papers ready and not ready again. Added by hand (batch 45, review). */
class ReagentUseReviewTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);
        $this->asOwner();
    }

    private function unit(string $key): string
    {
        return (string) Unit::query()->where('key', $key)->value('id');
    }

    /** 100 pieces at 10 taka, out of date on a day. */
    private function kit(string $name = 'নমুনা কিট', string $qty = '100', ?string $expires = '2027-06-30', array $about = []): DiagReagent
    {
        return Reagents::create($this->centre, ['item_type' => 'goods', 'track_stock' => true, 'name' => $name, 'category_id' => Reagents::categoryId(), 'base_unit_id' => $this->unit('piece'), 'buy_price' => '10'], $about + ['kind' => 'kit'],
            ['qty' => $qty, 'rate' => '10', 'unit_id' => $this->unit('piece'), 'date' => '2027-01-01', 'lot_no' => null, 'expires_on' => $expires], $this->by())->load('item');
    }

    private function takes(DiagTest $test, DiagReagent $kit, string $qty = '2'): void
    {
        TestSupplies::save($test, [['item_id' => (string) $kit->item_id, 'qty' => $qty, 'unit_id' => $this->unit('piece')]], $this->by());
    }

    private function held(DiagReagent $kit): float
    {
        return (float) DB::table('stock_balances')->where('item_id', $kit->item_id)->sum('qty_base');
    }

    /** @return list<string> */
    private function lines(DiagBill $bill, DiagTest ...$tests): array
    {
        return $bill->lines()->whereIn('test_id', array_map(fn (DiagTest $t) => (string) $t->id, $tests))->pluck('id')->map(strval(...))->all();
    }

    public function test_what_waits_for_a_yes_is_not_taken_when_another_test_of_the_bill_is_not_ready_after_all(): void
    {
        [$a, $b, $c] = [$this->test('A', 500), $this->test('B', 500), $this->test('C', 500)];
        [$kit, $tube, $film] = [$this->kit('কিট'), $this->kit('টিউব'), $this->kit('ফিল্ম')];
        $this->takes($a, $kit);
        $this->takes($b, $tube);
        $this->takes($c, $film);
        $bill = $this->bill([$a, $b, $c]);
        Ready::mark($this->centre, $bill, $this->lines($bill, $a, $b), $this->by());
        $use = ReagentUse::query()->sole();
        Uses::confirm($use, [], $this->by());
        Ready::mark($this->centre, $bill, $this->lines($bill, $c), $this->by());
        $this->assertSame([98.0, 98.0, 100.0, 'ask'], [$this->held($kit), $this->held($tube), $this->held($film), $use->fresh()->state]);

        Ready::unmark($this->centre, $bill, $this->lines($bill, $b), $this->by());
        // B came back, A stays used, C still waits for a yes.
        $this->assertSame([98.0, 100.0, 100.0, 'ask', -2000], [$this->held($kit), $this->held($tube), $this->held($film), $use->fresh()->state, $this->ledger('5949')]);
        Uses::confirm($use->fresh(), [], $this->by());
        $this->assertSame([98.0, 98.0, 'done'], [$this->held($kit), $this->held($film), $use->fresh()->state]);
    }

    public function test_by_itself_takes_only_what_is_new(): void
    {
        ReagentSettings::save($this->centre, 'auto');
        [$a, $b] = [$this->test('A', 500), $this->test('B', 500)];
        [$kit, $tube] = [$this->kit('কিট'), $this->kit('টিউব')];
        $this->takes($a, $kit);
        $this->takes($b, $tube);
        $bill = $this->bill([$a, $b]);
        Ready::mark($this->centre, $bill, $this->lines($bill, $a), $this->by());
        // Written wrongly: it waits for the right quantity.
        Uses::undo($use = ReagentUse::query()->sole(), 'ভুল পরিমাণ', $this->by());
        Ready::mark($this->centre, $bill, $this->lines($bill, $b), $this->by());
        $this->assertSame([100.0, 98.0, 'ask', -2000], [$this->held($kit), $this->held($tube), $use->fresh()->state, $this->ledger('5949')]);
        Uses::confirm($use->fresh(), [(string) $use->lines()->where('item_id', $kit->item_id)->sole()->id => '5'], $this->by());
        $this->assertSame([95.0, 98.0, 'done', -7000], [$this->held($kit), $this->held($tube), $use->fresh()->state, $this->ledger('5949')]);
    }

    public function test_what_was_good_on_the_day_of_the_use_was_used(): void
    {
        [$a, $b] = [$this->test('A', 500), $this->test('B', 500)];
        $kit = $this->kit(qty: '4', expires: '2027-01-14');
        $this->takes($a, $kit);
        $this->takes($b, $kit);
        $bill = $this->ready($this->bill([$a, $b]));
        $use = ReagentUse::query()->sole();
        // The yes comes a week later, when the packet is out of date: on the 12th it was good.
        Carbon::setTestNow(Carbon::parse('2027-01-20 11:00', 'Asia/Dhaka')->utc());
        Uses::confirm($use, [], $this->by());
        $this->assertSame(['done', 0.0, -4000], [$use->fresh()->state, $this->held($kit), $this->ledger('5949')]);
        // One is not ready after all: only its own part comes back.
        Ready::unmark($this->centre, $bill, $this->lines($bill, $b), $this->by());
        $this->assertSame(['done', 2.0, -2000], [$use->fresh()->state, $this->held($kit), $this->ledger('5949')]);
        // Ready today: what is left is over by now.
        Ready::mark($this->centre, $bill, $this->lines($bill, $b), $this->by());
        $new = ReagentUse::query()->whereDate('day', '2027-01-20')->sole();
        $this->assertSame('short', Uses::confirm($new, [], $this->by())->state);
        $this->assertSame([2.0, -2000], [$this->held($kit), $this->ledger('5949')]);
    }

    public function test_a_closed_month_stops_only_its_own(): void
    {
        [$a, $b, $c] = [$this->test('A', 500), $this->test('B', 500), $this->test('C', 500)];
        $kit = $this->kit();
        $this->takes($a, $kit);
        $this->takes($b, $kit);
        $this->takes($c, $kit);
        $old = $this->ready($this->bill([$a]));
        $bill = $this->bill([$a, $b, $c]);
        Ready::mark($this->centre, $bill, $this->lines($bill, $a, $b), $this->by());
        Uses::confirm($use = ReagentUse::query()->where('bill_id', $bill->id)->sole(), [], $this->by());
        $this->assertSame(96.0, $this->held($kit));

        Carbon::setTestNow(Carbon::parse('2027-02-03 11:00', 'Asia/Dhaka')->utc());
        $this->centre->forceFill(['lock_date' => '2027-01-31'])->save();
        // What was used in the closed month stays; a test that is ready now is asked about.
        Ready::unmark($this->centre, $bill, $this->lines($bill, $b), $this->by());
        Ready::mark($this->centre, $bill, $this->lines($bill, $c), $this->by());
        $this->assertSame([96.0, 'done'], [$this->held($kit), $use->fresh()->state]);
        $new = ReagentUse::query()->whereDate('day', '2027-02-03')->sole();
        // Several at once: the one of January does not stop that of today.
        $this->post(route('panel.diag_reagents.uses.many'), ['uses' => ReagentUse::query()->where('state', 'ask')->pluck('id')->all()])->assertSessionHas('error');
        $this->assertSame(['done', 'ask', 94.0], [$new->fresh()->state, ReagentUse::query()->where('bill_id', $old->id)->sole()->state, $this->held($kit)]);
        // B once more: it is counted already.
        Ready::mark($this->centre, $bill, $this->lines($bill, $b), $this->by());
        $this->assertSame([94.0, 1], [$this->held($kit), ReagentUseLine::query()->whereIn('bill_line_id', $this->lines($bill, $b))->count()]);
    }
}
