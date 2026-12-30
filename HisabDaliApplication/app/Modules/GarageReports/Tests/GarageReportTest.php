<?php

namespace App\Modules\GarageReports\Tests;

use App\Models\Account;
use App\Modules\GarageBills\Tests\BillSetup;
use App\Modules\GarageMechanics\Models\GarageMechanic;
use App\Modules\GarageMechanics\Support\Hands;
use App\Modules\GarageMechanics\Support\Mechanics;
use App\Modules\GarageMechanics\Support\Rules;
use App\Modules\GarageReports\Support\GarageBook;
use App\Modules\GarageReports\Support\GarageCard;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M84.03 Income and profit of a garage: the sums are those of the books. Added by hand (batch 47). */
class GarageReportTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    public function test_the_month_is_what_the_books_say(): void
    {
        $this->clock('2026-11-28 11:00');
        $early = $this->job();
        $this->buy([['job_id' => (string) $early->getKey(), 'name' => 'ক্লাচ প্লেট', 'cost_paisa' => 90000, 'price_paisa' => 130000]]);
        $this->clock('2026-12-10 11:00');
        $who = Mechanics::save($this->garage, null, ['name' => 'করিম', 'kind' => GarageMechanic::STAFF, 'who' => '', 'is_active' => true], $this->by);
        Rules::add($this->garage, ['basis' => 'percent', 'percent' => '10', 'starts_on' => '2026-12-01'], $this->by);
        $this->labour($early, 500);
        Hands::lead($this->garage, (string) $early->getKey(), (string) $who->getKey(), $this->by);
        $this->bill($this->ready($early));

        $job = $this->readyJob(['kind' => 'car']);
        $sale = $this->bill($job, ['discount_type' => 'amount', 'discount_value' => '100'])->voucher;
        $line = SalesBook::lines($sale, 'item')->firstWhere('item_id', $this->shoe->getKey());
        SalesService::createReturn($this->garage, $sale, ['voucher_date' => '2026-12-10', 'return_reason' => 'other', 'lines' => [(string) $line->getKey() => ['qty' => '1', 'stock_location_id' => (string) $line->stock_location_id]]], $this->by);
        $rent = (string) Account::query()->where('code', '5100')->value('id');
        CategoryVouchers::record($this->garage, 'expense', ['voucher_date' => '2026-12-05', 'lines' => [['account_id' => $rent, 'amount_paisa' => 40000]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 40000]]], $this->by);

        $sums = GarageBook::sums($this->garage, '2026-12-01', '2026-12-31');
        // Labour 500 + 270; parts 1,300 + 630; one shoe back for 315; the clutch was a cost of November.
        $this->assertSame([77000, 193000, 0, 31500, 20000, 0, 0, 40000, 178500], array_map(fn (string $k) => $sums[$k], GarageBook::SUMS));
        $this->assertSame([10000, 5000], [$sums['discount'], $sums['counted']]);
        $books = fn (string $from, string $to) => (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->garage->getKey())->whereIn('a.account_type', ['income', 'expense'])->whereBetween('l.entry_date', [$from, $to])->sum(DB::raw('l.credit - l.debit'));
        $this->assertSame($books('2026-12-01', '2026-12-31'), $sums['left']);
        $this->assertSame(-90000, GarageBook::sums($this->garage, '2026-11-01', '2026-11-30')['left']);

        // Each job has all it brought and cost, on whatever day.
        $jobs = collect(GarageBook::jobs($this->garage, '2026-12-01', '2026-12-31'))->keyBy(fn (array $r) => (string) $r['job']->getKey());
        $this->assertSame([50000, 130000, 0, 90000, 0, 5000, 85000], array_map(fn (string $k) => $jobs[(string) $early->getKey()][$k], GarageBook::JOB));
        $this->assertSame([27000, 31500, 20000, 0, 0, 0, 38500], array_map(fn (string $k) => $jobs[(string) $job->getKey()][$k], GarageBook::JOB));
        $kinds = collect(GarageBook::kinds($jobs->values()->all()))->keyBy('kind');
        $this->assertSame([85000, 38500], [$kinds['motorcycle']['left'], $kinds['car']['left']]);
        $this->assertSame([77000, 2], [array_sum(array_column($works = GarageBook::works($this->garage, '2026-12-01', '2026-12-31'), 'sum')), $works[0]['count']]);
        $this->assertSame([50000, 5000], [GarageBook::mechanics($this->garage, '2026-12-01', '2026-12-31')[0]['labour_paisa'], GarageBook::mechanics($this->garage, '2026-12-01', '2026-12-31')[0]['commission_paisa']]);
    }

    public function test_pages_papers_and_who_sees_pay(): void
    {
        $this->clean($this->get(route('panel.garage_report.index')))->assertSee('0');
        $this->bill($this->readyJob(), ['amount' => '400']);

        foreach (['bn', 'en'] as $locale) {
            foreach (['sum', 'job', 'kind', 'work', 'mechanic'] as $by) {
                $this->clean($this->withSession(['locale' => $locale])->get(route('panel.garage_report.index', ['by' => $by])))->assertDontSee('রহিম উদ্দিন');
            }
        }

        $this->withSession(['locale' => 'bn'])->get(route('panel.garage_report.index', ['by' => 'job', 'export' => 'xlsx']))->assertOk();
        $this->get(route('panel.garage_report.index', ['export' => 'pdf']))->assertOk();
        $this->clean($this->get(route('panel.garage_report.index')))->assertSee(__('garage_report.sums.left'));
        $this->only(['service.garage.report.view', 'service.garage.bill.record']);
        $this->clean($this->get(route('panel.garage_report.index')))->assertDontSee(__('garage_report.sums.left'))->assertDontSee(__('garage_report.sums.pay'))->assertSee(__('garage_report.no_pay'));
        $this->clean($this->get(route('panel.garage_report.index', ['by' => 'job'])))->assertDontSee('>'.__('garage_report.cols.commission').'<', false)->assertSee('>'.__('garage_report.cols.outside').'<', false);
    }

    public function test_the_first_page_of_a_garage(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertSee(__('panel.dashboard.first.garage_vehicles'))->assertSee(__('garage_bills.home.job'))->assertSee(route('panel.garage_work.index'), false);
        $late = $this->job(['promised_on' => '2026-12-26']);
        $this->bill($this->readyJob(), ['amount' => '400']);
        $this->readyJob();
        $this->clock('2026-12-27 10:00');
        $card = (new GarageCard)->card($this->garage, $this->owner, ReportPeriod::fromRequest(Request::create('/')), true);
        $this->assertSame(['৩', '২', '১', '৳০.০০', '৳৬০০.০০'], array_column($card['rows'], 'amount'));
        $this->assertCount(3, (new GarageCard)->card($this->garage, $this->owner, ReportPeriod::fromRequest(Request::create('/')), false)['rows']);
        $this->assertTrue($late->isLate());
        $this->clock('2026-12-26 12:00');
        $this->assertSame(40000, GarageBook::taken($this->garage, '2026-12-26'));
        $this->get(route('panel.home'))->assertOk()->assertSee(__('garage_bills.home.tiles.here'));
    }
}
