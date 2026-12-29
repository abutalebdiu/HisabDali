<?php

namespace App\Modules\VetReports\Tests;

use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Sales\Support\SalesService;
use App\Modules\VetReports\Support\ClinicBook;
use App\Modules\VetVaccines\Tests\VetSetup;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M78 The report of a vet clinic: every sum is that of the ledger, also after a bill of another day is taken back; visits by place and animal; farms; the first page. Added by hand (batch 45). */
class VetReportTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClinic();
    }

    /** @param list<string> $animals @param array<string, mixed> $bill */
    private function visit(array $animals, string $place, string $day, array $bill, array $more = []): VetVisit
    {
        $visit = Visits::save($this->clinic, null, $more + ['form_key' => (string) Str::uuid(), 'day' => $day, 'place' => $place, 'animals' => $animals], $this->by);
        VisitBills::write($visit, $bill + ['form_key' => (string) Str::uuid(), 'day' => $day], $this->by);

        return $visit;
    }

    /** Income less costs out of the books, whatever the accounts are called. */
    private function books(string $from, string $until): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->clinic->id)->whereIn('a.account_type', ['income', 'expense'])->whereBetween('l.entry_date', [$from, $until])->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n');
    }

    public function test_every_sum_is_that_of_the_ledger(): void
    {
        $good = $this->good('ওষুধ', 'medicine', buy: '80', sell: '120');
        $cow = $this->animal();
        $flock = $this->animal('রহিমা', ['species' => 'chicken', 'name' => null, 'count' => 200], '01722222222');
        $cash = DB::table('accounts')->where('business_id', $this->clinic->id)->where('code', '1010')->value('id');
        $first = $this->visit([(string) $cow->id], 'clinic', '2027-01-19', ['fees' => [['kind' => 'clinic', 'qty' => '1', 'paisa' => 30000]], 'pay' => 'now']);
        // Two of the medicine, fee and way at a farm, 10 percent less, a part paid.
        $this->visit([(string) $flock->id], 'farm', '2027-01-20', ['fees' => [['kind' => 'farm', 'qty' => '1', 'paisa' => 50000], ['kind' => 'way', 'qty' => '10', 'paisa' => 1000]], 'goods' => [['item_id' => (string) $good->item_id, 'qty' => '2', 'paisa' => 12000]], 'discount_type' => 'percent', 'discount_value' => '10', 'pay' => 'part', 'amount' => '500'], ['km' => '10']);
        CategoryVouchers::record($this->clinic, 'expense', ['voucher_date' => '2027-01-20', 'lines' => [['account_id' => DB::table('accounts')->where('business_id', $this->clinic->id)->where('code', '5290')->value('id'), 'amount_paisa' => 7000]], 'payments' => [['account_id' => $cash, 'amount_paisa' => 7000]]], $this->by);

        $day = ClinicBook::total(ClinicBook::days($this->clinic, '2027-01-20', '2027-01-20'));
        // 600 + 240 less 84; the goods had cost 160.
        $this->assertSame(['clinic' => 0, 'farm' => 1, 'fees' => 54000, 'goods' => 21600, 'cost' => 16000, 'back' => 0, 'other' => 0, 'spent' => 7000, 'left' => 52600, 'less' => 8400, 'taken' => 50000], $day);
        $this->assertSame($this->books('2027-01-20', '2027-01-20'), $day['left']);
        $this->assertSame(25600, ClinicBook::owed($this->clinic, '2027-01-20', '2027-01-20'));
        $this->assertSame(['farm' => 45000, 'way' => 9000], array_map(fn (array $k) => $k['sum'], ClinicBook::kinds($this->clinic, '2027-01-20', '2027-01-20')));
        $this->assertSame([21600, 2.0], [ClinicBook::goods($this->clinic, '2027-01-20', '2027-01-20')[0]['sum'], ClinicBook::goods($this->clinic, '2027-01-20', '2027-01-20')[0]['qty']]);
        $this->assertEqualsCanonicalizing([['species' => 'chicken', 'visits' => 1, 'heads' => 200], ['species' => 'cow', 'visits' => 1, 'heads' => 1]], ClinicBook::species($this->clinic, '2027-01-01', '2027-01-31'));

        // Dues paid later, and the bill of the day before taken back today.
        SalesService::createCollection($this->clinic, ['party_id' => (string) $flock->party_id, 'voucher_date' => '2027-01-20', 'payments' => [['account_id' => $cash, 'amount' => '56']]], $this->by);
        $this->assertSame(20000, ClinicBook::owed($this->clinic, '2027-01-20', '2027-01-20'));
        Vouchers::reverse(VisitBills::of($first)->voucher, 'ভুল করে লেখা হয়েছে', $this->by);

        foreach ([['2027-01-19', '2027-01-19'], ['2027-01-20', '2027-01-20'], ['2027-01-01', '2027-01-31']] as [$from, $until]) {
            $total = ClinicBook::total(ClinicBook::days($this->clinic, $from, $until));
            $this->assertSame($this->books($from, $until), $total['left']);
            $this->assertSame((int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->clinic->id)->where('a.code', '4990')->whereBetween('l.entry_date', [$from, $until])->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n'), $total['fees']);
        }
        $month = ClinicBook::total(ClinicBook::days($this->clinic, '2027-01-01', '2027-01-31'));
        $this->assertSame([54000, 55600], [$month['fees'], $month['taken']]);

        $page = $this->get('/panel/vet_report?period=custom&from=2027-01-01&to=2027-01-20')->assertOk()->assertSee(Money::show(54000))->assertSee('মুরগি')->assertDontSee('রহিমা')->assertDontSee('করিম');
        $this->assertStringNotContainsString('vet_report.', strip_tags((string) $page->getContent()));
        foreach (['xlsx', 'pdf'] as $format) {
            $this->get('/panel/vet_report?period=today&export='.$format)->assertOk();
        }
        $this->get('/panel/vet_report/farm')->assertOk()->assertSee('রহিমা')->assertSee('১০ কিলোমিটার')->assertSee(Money::show(20000));
        $this->get('/panel/vet_report/farm?day=2027-01-19')->assertOk()->assertDontSee('রহিমা');
        $this->get('/panel/vet_report/farm?day=2027-01-15&week=1')->assertOk()->assertSee('রহিমা');
    }

    public function test_the_first_page_and_who_sees_the_money(): void
    {
        $this->assertSame([], ReportRegistry::errors());
        $this->get('/panel')->assertOk()->assertSee('নতুন ভিজিট')->assertSee('পশু যোগ')->assertSee('ওষুধ বিক্রি')->assertSee('ফি ও খামারে যাওয়ার চার্জ লিখুন');
        $cow = $this->animal();
        $this->visit([(string) $cow->id], 'clinic', '2027-01-20', ['fees' => [['kind' => 'clinic', 'qty' => '1', 'paisa' => 30000]], 'pay' => 'part', 'amount' => '100']);
        $this->given($cow, ['next_on' => '2027-01-25']);
        $this->get('/panel')->assertOk()->assertSee('সাত দিনে টিকা')->assertSee('আজ ভিজিট')->assertSee('মালিকদের কাছে বাকি');

        foreach (['bn', 'en'] as $locale) {
            $walk = $this->walkPages(['/panel/vet_report', '/panel/vet_report/farm', '/panel/vet_report?period=this_month'], '#^/panel/vet_report#', $locale, ['করিম মিয়া', 'লালি', $this->clinic->name], 40);
            $this->assertSame([], $walk['faults'], $locale);
        }

        $this->signInStaff($this->clinic, 'data_entry');
        $this->get('/panel/vet_report')->assertForbidden();
        $this->get('/panel/vet_report/farm')->assertOk();
        $this->get('/panel')->assertOk()->assertDontSee('মালিকদের কাছে বাকি');
    }
}
