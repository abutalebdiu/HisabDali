<?php

namespace App\Modules\RentBills\Tests;

use App\Models\Voucher;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentBills\Support\Proposal;
use App\Modules\RentBills\Support\RentBills;
use App\Modules\RentRepairs\Models\RentRepair;
use App\Modules\RentRepairs\Support\Costs;
use App\Modules\RentRepairs\Support\Repairs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.06 A cost of a repair that comes after the tenant was billed for it. Added by hand (batch 51). */
class RepairFurtherTest extends TestCase
{
    use RefreshDatabase;
    use RentBillSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBills();
    }

    private function repair(array $more = []): RentRepair
    {
        return Repairs::add($this->rent, $more + ['place' => (string) $this->unit['A1']->getKey(), 'kind' => 'water', 'words' => 'কল', 'asked_on' => '2026-12-02', 'state' => 'done', 'payer' => 'tenant', 'form_key' => (string) Str::uuid()], $this->rentUserId);
    }

    private function cost(RentRepair $repair, int $taka): Voucher
    {
        return Costs::write($this->rent, ['kind' => 'repair', 'place' => (string) $this->unit['A1']->getKey(), 'paisa' => $taka * 100, 'day' => '2026-12-21', 'account_id' => $this->cash(), 'form_key' => (string) Str::uuid()], $this->rentUserId, null, $repair->fresh());
    }

    /** @return list<int> */
    private function offered(): array
    {
        return array_column(Repairs::forTenant($this->tenancy), 'paisa');
    }

    private function extra(): RentBill
    {
        $p = $this->proposal('2026-12', kind: RentBill::EXTRA);

        return RentBills::make($this->tenancy, '2026-12', ['lines' => Proposal::ready($p), 'due_on' => $p['due_on'], 'day' => $p['day']], $this->rentUserId, RentBill::EXTRA);
    }

    public function test_it_is_said_and_offered_once(): void
    {
        $repair = $this->repair();
        $this->cost($repair, 800);
        $first = $this->billFor('2026-12');
        $this->assertSame([12800_00, []], [$first->paisa(), $this->offered()]);
        $page = route('panel.rent_repairs.show', $repair);
        $this->get($page)->assertOk()->assertDontSee('আলাদা বিল করুন');

        $more = $this->cost($repair, 300);
        $this->assertSame([300_00], $this->offered());
        $this->get($page)->assertOk()->assertSee('আরও ৳৩০০')->assertSee(e(route('panel.rent_bills.create', ['tenancy' => $this->tenancy->getKey(), 'kind' => 'extra'])), false);
        $this->get(route('panel.rent_bills.create', ['tenancy' => $this->tenancy->getKey(), 'kind' => 'extra']))->assertOk()->assertSee('আরও খরচ: পানির লাইন: কল');
        // The first bill looked over again keeps its sum and does not swallow the new cost.
        RentBills::change($first, ['lines' => $first->content()['lines']], null, $this->rentUserId);
        $this->assertSame([300_00], $this->offered());

        $second = $this->extra();
        $this->assertSame([300_00, []], [$second->paisa(), $this->offered()]);
        $this->get($page)->assertOk()->assertDontSee('আলাদা বিল করুন');
        // Putting the cost right is no new cost.
        Costs::correct($this->rent, $more->fresh(), ['kind' => 'repair', 'place' => (string) $this->unit['A1']->getKey(), 'paisa' => 350_00, 'day' => '2026-12-21', 'account_id' => $this->cash()], $this->rentUserId);
        $this->assertSame([], $this->offered());
        // The first bill undone: only its own cost waits again; then the second one.
        RentBills::undo($first->fresh(), 'ভুল হয়েছিল', $this->rentUserId);
        $this->assertSame([800_00], $this->offered());
        RentBills::undo($second->fresh(), 'ভুল হয়েছিল', $this->rentUserId);
        $this->assertSame([1150_00], $this->offered());
    }

    /** A page opened before the first bill still has the whole cost on it: it does not ask the tenant for that a second time. */
    public function test_an_old_page_does_not_bill_the_whole_cost_again(): void
    {
        $repair = $this->repair();
        $this->cost($repair, 800);
        $old = Proposal::ready($p = $this->proposal('2026-12', kind: RentBill::EXTRA));
        $this->billFor('2026-12');
        $this->cost($repair, 300);
        $this->refused('billed', fn () => RentBills::make($this->tenancy, '2026-12', ['lines' => $old, 'due_on' => $p['due_on'], 'day' => $p['day']], $this->rentUserId, RentBill::EXTRA));
        $this->assertSame([300_00], $this->offered());
        $this->assertSame(300_00, $this->extra()->paisa());
    }

    public function test_a_first_bill_that_is_raised_by_the_cost_takes_it_along(): void
    {
        $repair = $this->repair();
        $this->cost($repair, 800);
        $first = $this->billFor('2026-12');
        $this->cost($repair, 300);
        $lines = array_map(fn (array $l) => $l['kind'] === 'repair' ? ['paisa' => 1100_00] + $l : $l, $first->content()['lines']);
        RentBills::change($first, ['lines' => $lines], null, $this->rentUserId);
        $this->assertSame([], $this->offered());
    }

    public function test_a_sum_that_was_fixed_is_not_raised_by_itself(): void
    {
        $repair = $this->repair(['tenant_paisa' => 500_00]);
        $this->cost($repair, 800);
        $this->billFor('2026-12');
        $this->cost($repair, 300);
        $this->assertSame([], $this->offered());
        $this->get(route('panel.rent_repairs.show', $repair))->assertOk()->assertSee('আগে ঠিক করা ছিল')->assertSee('আলাদা বিল করুন');
        app()->setLocale('en');
        $this->get(route('panel.rent_repairs.show', $repair))->assertOk()->assertSee('fixed before');
    }

    /** The update of old rows: what was there when the bill was last written is on it, what came later is offered. */
    public function test_old_costs_get_the_bill_they_stand_on(): void
    {
        $repair = $this->repair();
        $this->cost($repair, 800);
        $this->billFor('2026-12');
        $this->travel(1)->hours();
        $this->cost($repair, 300);
        $migration = require base_path('app/Modules/RentRepairs/Database/Migrations/2027_01_26_103100_say_on_which_bill_a_repair_cost_stands.php');
        $migration->down();
        $migration->up();
        $this->assertSame([300_00], $this->offered());
    }
}
