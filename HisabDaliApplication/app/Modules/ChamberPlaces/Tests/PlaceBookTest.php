<?php

namespace App\Modules\ChamberPlaces\Tests;

use App\Modules\ChamberFees\Models\ChamberFee;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberIncome\Support\IncomeBook;
use App\Modules\ChamberPlaces\Models\ChamberPlace;
use App\Modules\ChamberPlaces\Support\PlaceBook;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosquePay\Support\Pays;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\Reports\Support\ReportRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M76.04 Accounts by chamber against the ledger. Added by hand (batch 45). */
class PlaceBookTest extends TestCase
{
    use PlaceSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    private function cost(string $type, string $code, int $taka, ?ChamberPlace $place, string $day = '2027-01-12'): void
    {
        CategoryVouchers::record($this->chamber, $type, ['voucher_date' => $day, 'notes' => null, 'party_id' => null, 'operation_id' => $place?->operation_id, 'asset_id' => null,
            'lines' => [['account_id' => (string) SystemAccounts::ensure($this->chamber, $code)->getKey(), 'amount_paisa' => $taka * 100, 'description' => null]], 'payments' => [['account_id' => $this->till(), 'amount_paisa' => $taka * 100]]], $this->by());
    }

    private function visit(?ChamberPlace $place, int $taka, string $kind = 'new', array $more = []): ChamberFee
    {
        $serial = Serials::give($this->chamber, ['day' => '2027-01-12', 'kind' => $kind, 'place' => $place?->getKey(), 'sure' => true, 'form_key' => (string) Str::uuid()], $this->by());

        return $this->took(Serials::step($serial, 'done', $this->by()), $taka, $more);
    }

    private function assistant(string $name, int $taka, int $given, ?ChamberPlace $place): void
    {
        $staff = Staff::add($this->chamber, ['name' => $name, 'post' => 'chamber_assistant', 'from' => '2026-01-01', 'monthly' => $taka * 100, 'rate_from' => '2026-01-01', 'place' => $place?->getKey()], $this->by());
        Wages::write($this->chamber, '2026-12', [(string) $staff->getKey() => ['seen' => $taka * 100]], ['day' => '2026-12-31', 'key' => (string) Str::uuid()], $this->by());
        Pays::pay($this->chamber, [(string) $staff->getKey() => $given * 100], ['account_id' => $this->till(), 'day' => '2027-01-12', 'key' => (string) Str::uuid()], $this->by());
    }

    /** Fees, costs and pay at two chambers, common rent, a fee taken back, and old rows from before. */
    private function fillBooks(): void
    {
        // Before: a fee and a cost without a chamber.
        $this->visit(null, 400);
        $this->cost('expense', '5110', 90, null, '2027-01-10');
        $this->split();
        $this->visit($this->bazar, 800);
        $this->visit($this->bazar, 800, 'new', ['less' => 30000, 'why' => 'poor']);
        $this->visit($this->road, 600, 'old');
        VisitFees::undo($this->visit($this->road, 700), 'wrong_sum', $this->by());
        $this->cost('expense', '5100', 1000, $this->bazar);
        $this->cost('expense', '5100', 1500, $this->road);
        $this->cost('expense', '5110', 200, $this->road);
        $this->cost('expense', '5100', 300, null); // for both together
        $this->cost('income', '4090', 50, $this->road);
        $this->assistant('সহকারী এক', 6000, 100, $this->bazar);
        $this->assistant('সহকারী দুই', 5000, 250, null);
    }

    public function test_the_columns_are_right_and_add_up_to_the_ledger(): void
    {
        $this->fillBooks();
        ['columns' => $columns, 'lines' => $lines] = PlaceBook::of($this->chamber, '2027-01-01', '2027-01-31');
        $this->assertSame(['বাজার', 'রোড', 'কোনো চেম্বারের নয়'], array_values($columns));
        $of = collect($lines)->keyBy('key')->map(fn (array $l) => array_values($l['values']))->all();
        $this->assertSame([3, 2, 0], $of['patients']);
        // The fee from before counts to the first chamber through its serial.
        $this->assertSame([170000, 0, 0], $of['fee_new']);
        $this->assertSame([170000, 60000, 0], $of['fees']);
        $this->assertSame([30000, 0, 0], $of['less']);
        $this->assertSame([100000, 170000, 39000], $of['costs']);
        $this->assertSame([10000, 0, 25000], $of['pay']);
        $this->assertSame([60000, -105000, -64000], $of['left']);
        $this->assertArrayNotHasKey('gone', $of);

        // Each figure is the one of the whole business.
        $all = IncomeBook::total(IncomeBook::days($this->chamber, '2027-01-01', '2027-01-31'));

        foreach (['patients', 'fees', 'less', 'income', 'costs', 'pay', 'left'] as $k) {
            $this->assertSame($all[$k], array_sum($of[$k]), $k);
        }

        $books = fn (string $type, string $sum) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->chamber->getKey())->where('a.account_type', $type)->whereBetween('l.entry_date', ['2027-01-01', '2027-01-31'])->sum(DB::raw($sum));
        $this->assertSame($books('income', 'l.credit - l.debit'), array_sum($of['fees']) + array_sum($of['income']));
        $this->assertSame($books('expense', 'l.debit - l.credit'), array_sum($of['costs']));
        // Where the money of the fees went, by chamber too.
        $parts = array_map(fn (string $id) => array_sum(IncomeBook::places($this->chamber, '2027-01-01', '2027-01-31', $id)), array_keys($columns));
        $this->assertSame([170000, 60000, 0], $parts);
        // The month that was written is a cost of the chamber of the assistant.
        $this->assertSame(600000, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.code', '5140')->where('l.operation_id', $this->bazar->operation_id)->sum('l.debit'));
    }

    public function test_the_page_the_file_and_who_sees_pay(): void
    {
        $this->assertNotContains('health.chamber.places', array_column(ReportRegistry::reports($this->chamber, $this->doctor), 'key'));
        $this->fillBooks();
        $this->assertContains('health.chamber.places', array_column(ReportRegistry::reports($this->chamber, $this->doctor), 'key'));
        $this->assertSame([], array_values(array_filter(ReportRegistry::errors(), fn (string $e) => str_contains($e, 'health.chamber'))));
        $url = route('panel.chamber_places.report', ['period' => 'this_month']);
        $page = $this->whole($this->get($url))->assertSee('৳১,৭০০.০০')->assertSee('−৳১,০৫০.০০')->assertSee('কোনো চেম্বারের নয়')->assertSee(route('panel.expenses.create', ['operation' => $this->road->operation_id]))->assertDontSee('সহকারী এক')->assertDontSee('সিরিয়াল ১');
        $page->assertSee('হাতে থাকল');
        $this->get($url.'&export=xlsx')->assertOk();
        $this->get($url.'&export=pdf')->assertOk()->assertSee('রোড');

        // The page of the income for one chamber and for all, and its cost with the chamber filled in.
        $income = fn (string $place) => $this->whole($this->get(route('panel.chamber_income.index', ['period' => 'this_month', 'place' => $place])));
        $income((string) $this->road->getKey())->assertSee('৳৬০০.০০')->assertDontSee('৳২,৩০০.০০')->assertSee('operation='.$this->road->operation_id, false);
        $this->get(route('panel.chamber_income.index', ['period' => 'this_month', 'export' => 'pdf']))->assertOk()->assertSee('রোড');
        $income('all')->assertSee('৳২,৩০০.০০')->assertDontSee('operation=', false);
        $form = $this->whole($this->get(route('panel.expenses.create', ['operation' => $this->road->operation_id])))->assertSee('কোন চেম্বার')->assertDontSee('কোন ফসলের চক্র');
        $this->assertMatchesRegularExpression('/value="'.$this->road->operation_id.'"[^>]*selected/', (string) $form->getContent());

        $this->asChamberStaff('data_entry', with: ['health.chamber.income.view']);
        $this->whole($this->get($url))->assertDontSee('হাতে থাকল')->assertDontSee('৳১০০.০০')->assertSee('সহকারীর বেতন এই হিসাবে নেই');
    }

    public function test_a_closed_chamber_keeps_its_accounts(): void
    {
        $this->fillBooks();
        Places::close($this->road);
        $this->whole($this->get(route('panel.chamber_places.report', ['period' => 'this_month'])))->assertSee('রোড (বন্ধ)')->assertSee('−৳১,০৫০.০০')->assertDontSee(route('panel.expenses.create', ['operation' => $this->road->operation_id]));
        $this->get(route('panel.expenses.create'))->assertOk()->assertDontSee($this->road->operation_id);
        // Days without anything of no chamber have no column for it.
        $this->assertCount(2, PlaceBook::of($this->chamber, '2027-02-01', '2027-02-28')['columns']);
    }
}
