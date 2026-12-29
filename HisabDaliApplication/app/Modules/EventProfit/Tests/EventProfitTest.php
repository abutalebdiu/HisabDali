<?php

namespace App\Modules\EventProfit\Tests;

use App\Models\Operation;
use App\Modules\EventBookings\Models\EventBooking;
use App\Modules\EventCosts\Support\Uses;
use App\Modules\EventCosts\Tests\CostSetup;
use App\Modules\EventMoney\Support\EventItems;
use App\Modules\EventMoney\Support\EventMoney;
use App\Modules\EventProfit\Support\ProfitBook;
use App\Modules\EventTeams\Support\Teams;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M68.06 What an event left over is what the ledger says, and nobody without the key sees it. The wedding: hall 30,000 and 200 guests at 500. Added by hand (batch 41). */
class EventProfitTest extends TestCase
{
    use CostSetup, RefreshDatabase {
        CostSetup::clean as cleanCosts;
    }

    /** Income less expenses with this operation, straight from the ledger. */
    private function ledger(?string $operation): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->centre->getKey())->whereIn('a.account_type', ['income', 'expense'])
            ->when($operation !== null, fn ($q) => $q->where('l.operation_id', $operation), fn ($q) => $q->whereNotNull('l.operation_id'))->sum(DB::raw('l.credit - l.debit'));
    }

    /** @return array{sales: int, kept: int, income: int, cost: int, left: int} */
    private function of(EventBooking $event): array
    {
        $of = ProfitBook::sums((string) $this->centre->getKey(), [(string) $event->operation_id])[(string) $event->operation_id];
        $this->assertSame($this->ledger((string) $event->operation_id), $of['left']);

        return $of;
    }

    private function bill(EventBooking $event): EventBooking
    {
        return EventMoney::bill($event, ['form_key' => (string) Str::uuid()], $this->by);
    }

    /** @return array<string, mixed> */
    private function report(string $by): array
    {
        return ProfitBook::report($this->centre, ReportPeriod::make('custom', '2026-12-01', '2026-12-29'), $by);
    }

    private function clean(TestResponse $page): TestResponse
    {
        $this->assertSame(0, preg_match('/(?<![\w.\/])event_profits\.[a-z_]+(\.[a-z_]+)*/', (string) $page->getContent(), $m), $m[0] ?? '');

        return $this->cleanCosts($page);
    }

    public function test_what_is_left_is_what_the_ledger_says_also_after_papers_are_taken_back(): void
    {
        $bazar = $this->cost('bazar', 40000);
        $this->cost('cook', 25000);
        Uses::take($this->centre, $this->wedding, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-28', 'rows' => [['item_id' => (string) $this->rice->id, 'qty' => '50', 'unit_id' => (string) $this->rice->base_unit_id]]], $this->by);
        $before = $this->of($this->wedding);
        $this->assertSame([0, 6900000], [$before['income'], $before['cost']]);
        $done = $this->bill($this->wedding);
        $this->assertSame([13000000, 13000000, 6900000, 6100000], [($of = $this->of($done))['sales'], $of['income'], $of['cost'], $of['left']]);
        $this->assertSame(46.9, ProfitBook::percent($of['left'], $of['income']));

        // Twenty meals come back; the bazar was written twice and is taken back.
        $line = SalesBook::lines($done->fresh()->bill, 'item')->firstWhere('qty', 200);
        SalesService::createReturn($this->centre, $done->fresh()->bill, ['voucher_date' => '2026-12-29', 'return_reason' => 'fewer guests', 'lines' => [(string) $line->id => ['qty' => '20']], 'refunds' => []], $this->by);
        Vouchers::reverse($bazar, 'Written twice', $this->by);
        $this->assertSame([12000000, 2900000, 9100000], [($of = $this->of($done))['income'], $of['cost'], $of['left']]);
    }

    public function test_a_discount_and_money_kept_are_in_it(): void
    {
        $off = $this->booking(['title' => 'Off', 'event_on' => '2027-02-20', 'hold' => false]);
        EventMoney::take($off, ['form_key' => (string) Str::uuid(), 'amount' => '10000'], $this->by);
        $this->cost('bazar', 1500, ['day' => '2026-12-29'], $off);
        EventMoney::callOff($off->fresh(), ['form_key' => (string) Str::uuid(), 'reason' => 'ill', 'keep_paisa' => 400000, 'back_paisa' => 0], $this->by);
        $this->assertSame([0, 400000, 150000, 250000], array_values(array_intersect_key($this->of($off), ['sales' => 1, 'kept' => 1, 'cost' => 1, 'left' => 1])));

        $rows = $this->report('off');
        $this->assertSame([1, 250000, 250000], [count($rows['rows']), $rows['sums']['left'], $rows['whole']['off']]);
        $this->assertSame([], $this->report('event')['rows']);
        $this->clean($this->get(route('panel.event_profits.show', $off)))->assertSee('বাতিল')->assertSee('৳২,৫০০');
    }

    public function test_before_the_bill_it_is_not_called_a_profit(): void
    {
        $this->cost('bazar', 40000);
        Teams::job($this->wedding, null, ['team_id' => (string) $this->team()->id, 'words' => 'Kacchi', 'agreed_paisa' => 1200000, 'state' => 'sure'], $this->by);
        $page = $this->clean($this->get(route('panel.event_profits.show', $this->wedding)));
        $page->assertSee('হিসাব এখনো শেষ হয়নি')->assertSee('৳১,৩০,০০০.০০')->assertSee('৳৪০,০০০.০০')->assertSee('৳১২,০০০.০০')->assertDontSee('৳৯০,০০০')->assertDontSee('৳৭৮,০০০');
        $open = $this->report('open');
        $this->assertSame([[13000000, 4000000, 1200000]], array_map(fn ($r) => [$r['agreed'], $r['cost'], $r['teams']], $open['rows']));
        $this->assertSame([0, []], [$open['whole']['all'], $this->report('event')['rows']]);
    }

    public function test_the_list_by_event_month_kind_and_hall_adds_up_to_the_ledger(): void
    {
        $this->cost('bazar', 40000);
        $this->bill($this->wedding);
        $holud = $this->booking(['title' => 'Holud', 'occasion' => 'holud', 'event_on' => '2026-12-27', 'hall_id' => (string) $this->upper->id, 'shift_id' => (string) $this->noon->id, 'guests' => 100, 'hold' => false]);
        $this->cost('cook', 65000, [], $holud);
        $this->bill($holud);
        $this->booking(['title' => 'To come', 'event_on' => '2027-01-10', 'hold' => false]);

        foreach (['event' => 2, 'month' => 1, 'occasion' => 2, 'hall' => 2] as $by => $n) {
            $r = $this->report($by);
            $this->assertSame([$n, $this->ledger(null), $this->ledger(null)], [count($r['rows']), $r['sums']['left'], $r['whole']['all']], $by);
            $this->assertSame(['Wedding', 'Holud'], [Str::after($r['best']['name'], ' · '), Str::after($r['worst']['name'], ' · ')]);
        }

        $this->assertSame(1, $r['n']['open']);
        // Things lent stand on a line of their own.
        $hire = new Operation;
        $hire->forceFill(['business_id' => $this->centre->getKey(), 'operation_type' => Operation::GEAR_HIRE, 'code' => 'GH-T-1', 'title' => 'Chairs', 'status' => 'completed', 'starts_on' => '2026-12-20'])->save();
        $item = EventItems::of($this->centre, 'extra');
        SalesService::createSale($this->centre, ['party_id' => (string) $this->hasan->id, 'voucher_date' => '2026-12-22', 'items' => [['item_id' => (string) $item->id, 'unit_id' => (string) $item->base_unit_id, 'qty' => '1', 'rate' => '5000']], 'job_operation_id' => (string) $hire->id], $this->by);
        $r = $this->report('hires');
        $this->assertSame([[500000, 0, 500000]], array_map(fn ($x) => [$x['income'], $x['cost'], $x['left']], $r['rows']));
        $this->assertSame([500000, $this->ledger(null)], [$r['whole']['hires'], $r['whole']['all']]);
    }

    public function test_pages_paper_english_and_who_may_see(): void
    {
        $this->cost('bazar', 40000);
        $this->bill($this->wedding);
        $this->clean($this->get(route('panel.event_bookings.show', $this->wedding)))->assertSee(route('panel.event_profits.show', $this->wedding), false);
        foreach (ProfitBook::BY as $by) {
            $this->clean($this->get(route('panel.event_profits.index', ['by' => $by])));
            $this->english(route('panel.event_profits.index', ['by' => $by]));
        }
        $this->english(route('panel.event_profits.show', $this->wedding));
        foreach (['pdf', 'xlsx', 'csv'] as $format) {
            $this->get(route('panel.event_profits.index', ['by' => 'event', 'export' => $format]))->assertOk();
        }

        $this->only(['service.events.booking.view', 'service.events.cost.view']);
        $this->get(route('panel.event_profits.index'))->assertForbidden();
        $this->get(route('panel.event_profits.show', $this->wedding))->assertForbidden();
        $this->clean($this->get(route('panel.event_bookings.show', $this->wedding)))->assertDontSee('event_profits', false)->assertDontSee('৯০,০০০');
        $this->only(['service.events.profit.view']);
        $this->withSession(['locale' => 'bn']);
        $this->clean($this->get(route('panel.event_profits.show', $this->wedding)))->assertSee('৳৯০,০০০.০০')->assertDontSee(route('panel.event_costs.event', $this->wedding), false);

        $this->signInOwner('catering');
        $this->get(route('panel.event_profits.show', $this->wedding))->assertNotFound();
    }
}
