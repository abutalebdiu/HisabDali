<?php

namespace App\Modules\EventCosts\Tests;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\BakerWages\Support\Makers;
use App\Modules\EventBookings\Support\Bookings;
use App\Modules\EventCosts\Models\EventHire;
use App\Modules\EventCosts\Support\BuyList;
use App\Modules\EventCosts\Support\Costs;
use App\Modules\EventCosts\Support\EventCostReport;
use App\Modules\EventCosts\Support\EventSums;
use App\Modules\EventCosts\Support\Uses;
use App\Modules\EventTeams\Models\EventTeam;
use App\Modules\EventTeams\Models\EventTeamJob;
use App\Modules\EventTeams\Support\Teams;
use App\Modules\Home\Tests\Ids;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyRole;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M68.04 Costs of an event by kind, own goods, hired things, teams and their bills, the HR rule, and that the pages say what the ledger says. Added by hand (batch 40). */
class EventCostTest extends TestCase
{
    use CostSetup;
    use RefreshDatabase;

    public function test_a_bazar_is_one_voucher_and_every_kind_has_its_heading(): void
    {
        $key = (string) Str::uuid();
        $rows = [['words' => 'Rice', 'qty' => '50 kg', 'paisa' => 4000_00], ['words' => 'Meat', 'qty' => null, 'paisa' => 9000_50], ['words' => '', 'qty' => '', 'paisa' => 0]];
        $bazar = $this->cost('bazar', 0, ['rows' => $rows, 'form_key' => $key]);
        $this->assertTrue($this->cost('bazar', 0, ['rows' => $rows, 'form_key' => $key])->is($bazar));
        $this->assertSame(['Rice 50 kg', 'Meat'], $bazar->lines->where('line_kind', 'account')->pluck('description')->all());
        $this->cost('cook', 5000, ['paid_paisa' => 2000_00, 'who' => 'Halim']);
        $this->cost('people', 800);
        $this->cost('hire', 1200, ['words' => 'Chairs', 'qty' => 200, 'days' => 2, 'back_on' => '2026-12-28']);
        $this->cost('van', 600);
        $this->cost('other', 100);
        $this->assertSame(['5957' => 13000_50, '5953' => 5000_00, '5140' => 800_00, '5958' => 1200_00, '5120' => 600_00, '5959' => 100_00], array_map(fn (string $c) => $this->balance($c), array_combine($c = array_values(Costs::KINDS), $c)));
        $this->assertSame(-3000_00, $this->balance('2010'));
        $this->assertSame(['bazar' => 13000_50, 'cook' => 5000_00, 'people' => 800_00, 'hire' => 1200_00, 'van' => 600_00, 'other' => 100_00, 'cost' => 20700_50], $this->sums());
        $this->assertSame(1, EventHire::query()->standing()->count());
        $this->assertSame(['supplier'], Party::query()->where('name', 'Halim')->sole()->roleKeys());

        $this->refuses('amount', fn () => $this->cost('van', 0));
        $this->refuses('row_sum', fn () => $this->cost('bazar', 0, ['rows' => [['words' => 'Rice', 'paisa' => 0]]]));
        $this->refuses('words', fn () => $this->cost('bazar', 0, ['rows' => [['words' => '', 'paisa' => 100]]]));
        $this->refuses('paid_more', fn () => $this->cost('van', 10, ['paid_paisa' => 11_00]));
        $this->refuses('paid_from', fn () => $this->cost('van', 10, ['account_id' => null]));
        $this->refuses('owed_whom', fn () => $this->cost('van', 10, ['paid_paisa' => 0]));
        $this->refuses('supplier', fn () => $this->cost('van', 10, ['party_id' => (string) $this->hasan->id]));
    }

    public function test_the_page_is_what_the_ledger_says_whoever_wrote_it(): void
    {
        $this->cost('bazar', 500);
        $wrong = $this->cost('van', 900);
        // The common page of expenses, on a heading of its own.
        $power = (string) Account::query()->where('code', '5110')->value('id');
        CategoryVouchers::record($this->centre, 'expense', ['voucher_date' => '2026-12-28', 'operation_id' => (string) $this->wedding->operation_id, 'lines' => [['account_id' => $power, 'amount_paisa' => 250_00]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 250_00]]], $this->by);
        // Another event and no event at all stay out.
        $other = $this->booking(['event_on' => '2027-02-20', 'title' => 'Other']);
        $this->cost('bazar', 70, [], $other);
        Vouchers::reverse($wrong, 'Written wrongly', $this->by);

        $id = (string) $this->wedding->operation_id;
        $ledger = (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.operation_id', $id)->where('a.account_type', 'expense')->sum(DB::raw('l.debit - l.credit'));
        $this->assertSame(750_00, $ledger);
        $this->assertSame(['bazar' => 500_00, 'other' => 250_00, 'cost' => $ledger], $this->sums());
        $this->assertSame($ledger, array_sum(array_column(EventSums::accounts($this->wedding), 'paisa')));
        $lines = EventSums::lines($this->wedding);
        $this->assertSame([2, $ledger], [$lines->count(), (int) $lines->sum('paisa')]);

        $period = ReportPeriod::make('custom', '2026-12-01', '2026-12-31', 'this_month');
        foreach (EventCostReport::BY as $by) {
            $report = EventCostReport::report($this->centre, $period, $by);
            $this->assertSame([820_00, 820_00], [$report['sums']['cost'], array_sum(array_column($report['rows'], 'cost'))]);
        }
        $this->assertCount(2, EventCostReport::report($this->centre, $period, 'event')['rows']);
    }

    public function test_own_goods_leave_the_stock_and_what_came_back_returns(): void
    {
        $line = fn (string $qty) => [['item_id' => (string) $this->rice->id, 'qty' => $qty, 'unit_id' => null]];
        $key = (string) Str::uuid();
        $take = fn (string $qty, ?string $k = null) => Uses::take($this->centre, $this->wedding, ['day' => '2026-12-28', 'rows' => $line($qty), 'form_key' => $k ?? (string) Str::uuid()], $this->by);
        $used = $take('40', $key);
        $this->assertTrue($take('40', $key)->is($used));
        $this->assertStringStartsWith('AZ', (string) $used->number);
        $this->assertSame([3200_00, ['bazar' => 3200_00, 'cost' => 3200_00]], [$this->balance('5957'), $this->sums()]);
        $held = fn () => (float) DB::table('item_costs')->where('item_id', $this->rice->id)->value('qty_on_hand');
        $this->assertSame(60.0, $held());

        $id = (string) $used->lines->first()->id;
        $this->refuses('back_more', fn () => Uses::less($used, [$id => '41'], $this->by));
        $this->refuses('back_none', fn () => Uses::less($used, [$id => '0'], $this->by));
        $new = Uses::less($used, [$id => '10.5'], $this->by);
        $this->assertSame([70.5, 2360_00], [$held(), $this->balance('5957')]);
        $this->assertFalse($used->fresh()->isPosted());
        $this->refuses('gone', fn () => Uses::less($used, [$id => '1'], $this->by));
        // All of it came back.
        $this->assertNull(Uses::less($new, [(string) $new->lines->first()->id => '29.5'], $this->by));
        $this->assertSame([100.0, 0, []], [$held(), $this->balance('5957'), $this->sums()]);

        $this->refuses('item_item', fn () => Uses::take($this->centre, $this->wedding, ['day' => '2026-12-28', 'rows' => [['item_id' => null, 'qty' => '1']], 'form_key' => (string) Str::uuid()], $this->by));
        $this->refuses('item_too_little', fn () => $take('0'));
        $this->refuses('no_goods', fn () => Uses::take($this->centre, $this->wedding, ['day' => '2026-12-28', 'rows' => [], 'form_key' => (string) Str::uuid()], $this->by));
    }

    public function test_own_people_are_paid_at_once_and_named_only_with_hr(): void
    {
        $this->assertSame([], Makers::options($this->centre));
        $this->refuses('people_owed', fn () => $this->cost('people', 500, ['paid_paisa' => 0, 'who' => 'Salam']));
        $this->refuses('people_owed', fn () => $this->cost('people', 500, ['paid_paisa' => 100_00]));
        $this->refuses('person', fn () => $this->cost('people', 500, ['person_id' => (string) $this->hasan->id]));
        $this->assertNull($this->cost('people', 500)->party_id);
        // A name typed for own people makes nobody.
        $this->cost('people', 500, ['who' => 'Salam']);
        $this->assertFalse(Party::query()->where('name', 'Salam')->exists());

        $this->hr(true);
        $salam = Makers::add($this->centre, ['name' => 'Salam']);
        $this->assertSame((string) $salam->id, (string) $this->cost('people', 700, ['person_id' => (string) $salam->id])->party_id);
        $this->refuses('people_owed', fn () => $this->cost('people', 700, ['person_id' => (string) $salam->id, 'paid_paisa' => 0]));
        // One of the staff is no supplier, and does not become one by a debt.
        $this->refuses('supplier', fn () => $this->cost('cook', 700, ['party_id' => (string) $salam->id, 'paid_paisa' => 0]));
        $this->assertSame(['worker'], $salam->fresh()->roleKeys());
        $this->assertSame([0, 1700_00], [$this->balance('2020'), $this->balance('5140')]);

        // HR off again: the entry stands, the name is not offered.
        $this->hr(false);
        $this->refuses('person', fn () => $this->cost('people', 700, ['person_id' => (string) $salam->id]));
    }

    public function test_without_hr_no_page_makes_or_offers_a_worker(): void
    {
        $this->assertNotContains('worker', Party::offeredRoles($this->centre));
        $before = PartyRole::query()->where('role_key', 'worker')->count();
        $team = $this->team();
        Teams::bill(Teams::job($this->wedding, null, ['team_id' => (string) $team->id, 'words' => null, 'agreed_paisa' => null, 'state' => 'sure'], $this->by), ['paisa' => 100_00, 'paid_paisa' => 0, 'day' => '2026-12-28', 'form_key' => (string) Str::uuid()], $this->by);
        $this->assertSame($before, PartyRole::query()->where('role_key', 'worker')->count());
        $this->get('/panel/parties/create')->assertOk()->assertDontSee('value="worker"', false);
        $this->get('/panel/event_costs/create?kind=people')->assertOk()->assertSee(__('event_costs.people.nameless'))->assertSee(__('event_costs.people.hr_off'))->assertDontSee('name="person_id"', false);
        $this->hr(true);
        Makers::add($this->centre, ['name' => 'Salam']);
        $this->get('/panel/event_costs/create?kind=people')->assertOk()->assertSee('name="person_id"', false)->assertSee('Salam');
    }

    public function test_a_team_is_asked_billed_once_and_owed(): void
    {
        $team = $this->team();
        $this->refuses('team_there', fn () => $this->team());
        $this->refuses('team_name', fn () => $this->team(''));
        $job = Teams::job($this->wedding, null, ['team_id' => (string) $team->id, 'words' => 'Cooking', 'agreed_paisa' => 8000_00, 'state' => 'asked'], $this->by);
        $op = (string) $this->wedding->operation_id;
        $this->assertSame([$op => 8000_00], EventSums::agreed([$op]));
        $bill = ['paisa' => 8500_00, 'paid_paisa' => 500_00, 'day' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash];
        $voucher = Teams::bill($job, $bill, $this->by);
        $this->assertTrue(Teams::bill($job, $bill, $this->by)->is($voucher));
        $this->refuses('billed', fn () => Teams::bill($job, ['form_key' => (string) Str::uuid()] + $bill, $this->by));
        $this->refuses('billed', fn () => Teams::job($this->wedding, $job, ['words' => null, 'agreed_paisa' => null, 'state' => 'off'], $this->by));
        $this->refuses('team_used', fn () => Teams::delete($team));
        $this->assertSame([EventTeamJob::DONE, [], ['cook' => 8500_00, 'cost' => 8500_00]], [$job->fresh()->state, EventSums::agreed([$op]), $this->sums()]);
        $this->assertSame([(string) $team->party_id => 8000_00], EventSums::owedTo($this->centre, [(string) $team->party_id]));
        $this->assertStringNotContainsString('8000', Ids::without(AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'service.events.team%')->get()->map->only(['summary', 'meta'])->toJson()));

        // Taken back on the page of vouchers: right at once, and it can be billed again.
        Vouchers::reverse($voucher, 'Written wrongly', $this->by);
        $this->assertSame([[$op => 8000_00], [], []], [EventSums::agreed([$op]), $this->sums(), EventSums::owedTo($this->centre, [(string) $team->party_id])]);
        $this->assertTrue(Teams::bill($job, ['form_key' => (string) Str::uuid()] + $bill, $this->by)->isPosted());
    }

    public function test_a_bill_that_was_put_right_stays_with_its_job_and_hired_things_with_theirs(): void
    {
        $job = Teams::job($this->wedding, null, ['team_id' => (string) $this->team()->id, 'words' => null, 'agreed_paisa' => 100_00, 'state' => 'sure'], $this->by);
        $old = Teams::bill($job, ['paisa' => 100_00, 'day' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash], $this->by);
        $hire = $this->cost('hire', 300);

        foreach ([$old, $hire] as $v) {
            $line = $v->lines->firstWhere('line_kind', 'account');
            [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-28', 'party_id' => $v->party_id, 'operation_id' => $v->operation_id, 'lines' => [['account_id' => $line->account_id, 'amount_paisa' => 150_00]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 150_00]]]);
            $new[] = Vouchers::correct($v, 'The sum was wrong', $header, $lines, $this->by);
        }

        $this->assertSame([(string) $new[0]->id, (string) $new[1]->id], [(string) $job->fresh()->voucher_id, (string) EventHire::query()->standing()->sole()->voucher_id]);
        $this->assertTrue($job->fresh()->isBilled());
    }

    public function test_a_cost_put_right_onto_another_event_leaves_nothing_at_the_first(): void
    {
        $other = $this->booking(['event_on' => '2026-12-28', 'title' => 'Lunch', 'shift_id' => (string) $this->noon->id]);
        $job = Teams::job($this->wedding, null, ['team_id' => (string) $this->team()->id, 'words' => null, 'agreed_paisa' => 100_00, 'state' => 'sure'], $this->by);
        $bill = Teams::bill($job, ['paisa' => 100_00, 'day' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash], $this->by);

        foreach ([$bill, $this->cost('hire', 300)] as $v) {
            $line = $v->lines->firstWhere('line_kind', 'account');
            [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => '2026-12-28', 'party_id' => $v->party_id, 'operation_id' => (string) $other->operation_id, 'lines' => [['account_id' => $line->account_id, 'amount_paisa' => (int) $v->total_paisa]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => (int) $v->total_paisa]]]);
            Vouchers::correct($v, 'Wrong event', $header, $lines, $this->by);
        }

        $this->assertFalse($job->fresh()->isBilled());
        $this->assertSame((string) $other->operation_id, (string) EventHire::query()->standing()->sole()->operation_id);
        $this->assertSame([[], ['cook' => 100_00, 'hire' => 300_00, 'cost' => 400_00]], [$this->sums(), $this->sums($other)]);
    }

    public function test_the_same_team_twice_on_a_day_is_pointed_out(): void
    {
        $team = $this->team();
        $ask = fn ($event, string $state = 'asked') => Teams::job($event, null, ['team_id' => (string) $team->id, 'words' => null, 'agreed_paisa' => null, 'state' => $state], $this->by);
        $one = $ask($this->wedding);
        $this->assertSame([], Teams::twice(collect([$one])));
        $other = $this->booking(['event_on' => '2026-12-28', 'title' => 'Lunch', 'shift_id' => (string) $this->noon->id]);
        $two = $ask($other);
        $this->assertSame([(string) $one->id => 'Lunch', (string) $two->id => 'Wedding'], Teams::twice(collect([$one, $two])));
        Teams::job($other, $two, ['words' => null, 'agreed_paisa' => null, 'state' => 'off'], $this->by);
        $this->assertSame([], Teams::twice(collect([$one->fresh('booking')])));
        $this->refuses('job_off', fn () => Teams::bill($two, ['paisa' => 1_00, 'day' => '2026-12-28', 'form_key' => (string) Str::uuid(), 'account_id' => $this->cash], $this->by));
    }

    public function test_the_list_to_buy(): void
    {
        BuyList::save($this->wedding, [], [['words' => 'Rice', 'qty' => '50 kg'], ['words' => ' ', 'qty' => '1'], ['words' => 'Ghee', 'qty' => null]], $this->by);
        $rows = BuyList::of($this->wedding);
        $this->assertSame(['Rice', 'Ghee'], $rows->pluck('words')->all());
        BuyList::save($this->wedding, [(string) $rows[0]->id => ['words' => 'Rice', 'qty' => '60 kg', 'bought' => 1], (string) $rows[1]->id => ['words' => '']], [], $this->by);
        $this->assertSame([['Rice', '60 kg', true]], BuyList::of($this->wedding)->map(fn ($r) => [$r->words, $r->qty, $r->bought_at !== null])->all());

        $next = $this->booking(['title' => 'Next']);
        BuyList::save($next, [], [['words' => 'Salt']], $this->by);
        $this->assertSame([(string) $this->wedding->id], array_keys(BuyList::older($this->centre, $next)));
        $this->assertSame(1, BuyList::copy($this->wedding, $next));
        $this->assertSame([false, false], BuyList::of($next)->map(fn ($r) => $r->bought_at !== null)->all());
        $this->refuses('list_empty', fn () => BuyList::copy($this->wedding, $next));
        $this->assertSame([], $this->sums());
    }

    public function test_a_cancelled_event_keeps_its_costs(): void
    {
        $this->cost('bazar', 500);
        Bookings::move($this->wedding->load('operation'), 'cancelled', 'Called off');
        $this->assertSame(['bazar' => 500_00, 'cost' => 500_00], $this->sums());
        $this->clean($this->get('/panel/event_costs?when=all'))->assertSee('Wedding');
        $this->clean($this->get('/panel/event_costs/events/'.$this->wedding->id));
        // The cook who had bought already still sends his bill.
        $this->assertInstanceOf(Voucher::class, $this->cost('cook', 200));
        $this->assertSame(0, EventTeam::query()->count());
    }
}
