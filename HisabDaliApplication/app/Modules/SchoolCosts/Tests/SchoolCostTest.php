<?php

namespace App\Modules\SchoolCosts\Tests;

use App\Models\Voucher;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Support\MosquePay;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\SchoolCosts\Support\CostFigures;
use App\Modules\SchoolCosts\Support\Costs;
use App\Modules\SchoolCosts\Support\SchoolAccounts;
use App\Modules\SchoolGifts\Database\Seeders\SchoolMoneyDemo;
use App\Modules\SchoolGifts\Models\SchoolGift;
use App\Modules\SchoolGifts\Support\GiftFigures;
use App\Modules\SchoolGifts\Tests\SchoolSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M73.05 Costs of a school or madrasa, the page of a fund, income and costs, and the demo rows. Added by hand (batch 43). */
class SchoolCostTest extends TestCase
{
    use RefreshDatabase;
    use SchoolSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchool();
    }

    /** @param array<string, mixed> $form */
    private function send(string $kind, string $amount, array $form = []): TestResponse
    {
        return $this->from(route('panel.school_costs.create', ['kind' => $kind]))->post(route('panel.school_costs.store'), $form + ['kind' => $kind, 'amount' => $amount, 'day' => '2026-12-28', 'pay' => 'now', 'account_id' => $this->cash, 'fund_id' => '', 'words' => '', 'form_key' => (string) Str::uuid()]);
    }

    private function wage(int $taka): MosqueStaff
    {
        $staff = Staff::add($this->school, ['name' => 'নাসরিন আক্তার', 'post' => 'teacher', 'from' => '2025-01-01', 'monthly' => $taka * 100, 'rate_from' => '2025-01-01'], $this->by);
        Wages::write($this->school, '2026-11', [(string) $staff->getKey() => ['seen' => $taka * 100]], ['day' => '2026-12-01', 'key' => (string) Str::uuid()], $this->by);

        return $staff;
    }

    public function test_every_button_writes_an_ordinary_expense_once(): void
    {
        $this->complete($this->get(route('panel.school_costs.index')))->assertSee('এই মাসে এখনো কোনো খরচ লেখা হয়নি')->assertSee('kind=food', false);
        $heads = ['food' => '5946', 'lesson' => '5947', 'power' => '5110', 'rent' => '5100', 'repair' => '5160', 'office' => '5130', 'event' => '5984'];

        foreach ($heads as $kind => $code) {
            $this->complete($this->get(route('panel.school_costs.create', ['kind' => $kind])));
            $form = ['form_key' => (string) Str::uuid()];
            $this->send($kind, '১০০', $form)->assertSessionHasNoErrors();
            $this->send($kind, '১০০', $form)->assertSessionHasNoErrors();
            $this->assertSame(100, $this->books($code), $kind);
        }

        $this->send('other', '40')->assertSessionHasErrors('heading_id');
        $this->send('other', '40', ['heading_id' => $this->account('5140')])->assertSessionHasErrors('heading_id');
        $this->send('other', '40', ['heading_id' => $this->account('5120')])->assertSessionHasNoErrors();
        $this->assertSame([8, 740_00], [Voucher::query()->where('voucher_type', 'expense')->count(), CostFigures::between($this->school, '2026-12-01', '2026-12-31')]);
        $this->complete($this->get(route('panel.school_costs.index')))->assertSee('৳৭৪০.০০')->assertSee('বোর্ডিং ও খাবার');
        $this->get(route('panel.school_costs.index', ['month' => '২০২৬-১১']))->assertOk()->assertSee('এই মাসে এখনো কোনো খরচ লেখা হয়নি');
    }

    public function test_a_bill_may_stay_owed_to_a_shop(): void
    {
        $this->send('food', '2500', ['pay' => 'owed', 'account_id' => ''])->assertSessionHasErrors('who');
        $this->send('food', '2500', ['account_id' => ''])->assertSessionHasErrors('account_id');
        $this->send('food', '২৫০০', ['pay' => 'owed', 'account_id' => '', 'who' => 'মায়ের দোয়া স্টোর'])->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->assertSame([2500_00, -2500, ['supplier']], [$voucher->duePaisa(), $this->books('2010', (string) $voucher->party_id), $voucher->party->roleKeys()]);
        $this->assertSame(['kind' => 'food'], (array) $voucher->metaValue('school_cost'));
        $this->complete($this->get(route('panel.school_costs.index')))->assertSee('বাকি ৳২,৫০০.০০')->assertSee('মায়ের দোয়া স্টোর');
    }

    public function test_a_fund_pays_no_more_than_it_holds_and_its_page_says_what_became_of_it(): void
    {
        $lillah = $this->fund();
        $id = (string) $lillah->getKey();
        $this->gift(10000, ['fund_id' => $id]);
        $this->complete($this->get(route('panel.school_costs.create', ['kind' => 'food', 'fund' => $id])))->assertSee('value="'.$id.'" selected', false)->assertSee('কোন তহবিল')->assertDontSee('ফান্ড');
        $this->send('food', '10001', ['fund_id' => $id])->assertSessionHasErrors('fund_id');
        $this->send('food', '6000', ['fund_id' => $id])->assertSessionHasNoErrors();
        $this->send('power', '500', ['fund_id' => $id])->assertSessionHasNoErrors();
        $this->assertSame(['given' => 1000000, 'came_other' => 0, 'moved' => 0, 'food' => 600000, 'pay' => 0, 'other' => 50000, 'left' => 350000], SchoolAccounts::fund($this->school, $id, '2026-12-01', '2026-12-31'));
        $this->complete($this->get(route('panel.funds.show', $lillah)))->assertSee('খাবারে গেছে')->assertSee('৳৬,০০০.০০')->assertSee('৳৩,৫০০.০০')->assertSee('কোন ছাত্র বোর্ডিংয়ে খায়')->assertDontSee('ফান্ড');
        // Out of zakat only after a yes, a scholar decides.
        $zakat = $this->fund(Fund::ZAKAT);
        $this->gift(1000, ['kind' => 'zakat', 'fund_id' => (string) $zakat->getKey()]);
        $this->send('food', '100', ['fund_id' => (string) $zakat->getKey()])->assertSessionHasErrors('fund_sure');
        $this->send('food', '100', ['fund_id' => (string) $zakat->getKey(), 'fund_sure' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(900_00, Funds::money((string) $this->school->getKey(), (string) $zakat->getKey()));
    }

    public function test_pay_stands_apart_and_every_column_has_its_key(): void
    {
        $lillah = $this->fund();
        $this->gift(8000);
        $this->gift(2000, ['fund_id' => (string) $lillah->getKey(), 'day' => '2026-11-10']);
        $this->cost('food', 1500, ['fund_id' => (string) $lillah->getKey()]);
        $this->cost('rent', 3000);
        $this->wage(7300);
        CategoryVouchers::record($this->school, 'income', ['voucher_date' => '2026-12-20', 'lines' => [['account_id' => $this->account('4090'), 'amount_paisa' => 600_00]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 600_00]]], $this->by);
        $this->assertSame([4500_00, 7300_00], [CostFigures::between($this->school, '2026-12-01', '2026-12-31'), CostFigures::pay($this->school, '2026-12-01', '2026-12-31')]);

        foreach (SchoolAccounts::BY as $by) {
            $rows = SchoolAccounts::rows($this->school, '2026-01-01', '2026-12-31', $by);
            $sum = fn (string $k) => (int) array_sum(array_column($rows, $k));
            $this->assertSame([0, 10000_00, 600_00, 4500_00, 7300_00, -1200_00], array_map($sum, ['fees', 'gifts', 'income', 'costs', 'pay', 'left']), $by);
            $this->assertCount(2, $rows);
        }

        $this->assertSame(GiftFigures::between($this->school, '2026-01-01', '2026-12-31'), 10000_00);
        $this->complete($this->get(route('panel.school_costs.index')))->assertSee('৳৪,৫০০.০০')->assertDontSee('৭,৩০০');
        $this->complete($this->get(route('panel.school_costs.report', ['by' => 'fund'])))->assertSee('থাকল')->assertSee('৭,৩০০');
        $this->get(route('panel.school_costs.report', ['export' => 'xlsx']))->assertOk();
        $this->complete($this->get(route('panel.funds.report.school')))->assertSee('লিল্লাহ বোর্ডিং')->assertDontSee('ফান্ড');
        $this->get(route('panel.funds.report.school', ['export' => 'xlsx']))->assertOk();

        // Costs without pay, donations and fees: neither the sums nor what follows from them.
        $this->asStaff('viewer', with: ['education.school.cost.view']);
        $page = $this->complete($this->get(route('panel.school_costs.report')));
        $page->assertSee('৪,৫০০')->assertSee('৬০০')->assertDontSee('৭,৩০০')->assertDontSee('৮,০০০')->assertDontSee('১০,০০০')->assertDontSee('১,২০০');
        $this->assertSame(['income', 'costs'], SchoolAccounts::columns());
        $this->get(route('panel.school_costs.create'))->assertForbidden();
        $this->asStaff('data_entry');
        $this->get(route('panel.school_costs.index'))->assertForbidden();
    }

    public function test_who_wrote_it_today_may_take_it_back(): void
    {
        $old = $this->cost('repair', 300);
        $this->post(route('panel.school_costs.undo', $old), ['why' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame([true, 0], [$old->refresh()->isReversed(), $this->books('5160')]);
        $this->complete($this->get(route('panel.school_costs.index')))->assertSee('বাতিল');
        $of = $this->cost('repair', 200);
        $this->asStaff('data_entry', ['core.ledger.voucher.reverse'], ['education.school.cost.record', 'education.school.cost.view']);
        $this->send('office', '90')->assertSessionHasNoErrors();
        $own = Voucher::query()->where('total_paisa', 9000)->sole();
        $this->post(route('panel.school_costs.undo', $of), ['why' => 'ভুল লেখা হয়েছে'])->assertSessionHasErrors('why');
        $this->post(route('panel.school_costs.undo', $own), ['why' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->asHead();
        // An expense of another page is not taken back here.
        $plain = CategoryVouchers::record($this->school, 'expense', ['voucher_date' => '2026-12-20', 'lines' => [['account_id' => $this->account('5290'), 'amount_paisa' => 5000]], 'payments' => [['account_id' => $this->cash, 'amount_paisa' => 5000]]], $this->by);
        $this->post(route('panel.school_costs.undo', $plain), ['why' => 'ভুল লেখা হয়েছে'])->assertNotFound();
        $this->signInOwner('school');
        $this->post(route('panel.school_costs.undo', $of), ['why' => 'ভুল লেখা হয়েছে'])->assertNotFound();
    }

    public function test_the_pages_in_english_and_the_demo_rows(): void
    {
        SchoolMoneyDemo::fill($this->school, $this->by);
        SchoolMoneyDemo::fill($this->school, $this->by);
        $this->assertSame([3, 4, 2, 1], [SchoolGift::query()->count(), Costs::list($this->school, '2026-10-01', '2026-12-31')->count(), MosquePay::staff((string) $this->school->getKey())->count(), Fund::query()->where('kind', Fund::LILLAH)->count()]);
        $this->assertSame([4000_00, 6400_00], [MosquePay::owed($this->school), Funds::money((string) $this->school->getKey(), (string) Fund::query()->sole()->getKey()) - 5000_00]);
        $this->head->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');

        foreach ([['school_costs.index'], ['school_costs.create', ['kind' => 'food']], ['school_costs.create'], ['school_costs.report'], ['funds.index'], ['funds.create'], ['funds.show', Fund::query()->sole()], ['funds.report.school']] as $page) {
            $this->complete($this->get(route('panel.'.$page[0], $page[1] ?? [])));
        }

        $this->get(route('panel.school_costs.index'))->assertSee('Costs of the institution');
        $this->get(route('panel.funds.index'))->assertSee('Separate funds');
        $this->assertSame(array_keys(\Illuminate\Support\Arr::dot((array) __('school_costs', [], 'bn'))), array_keys(\Illuminate\Support\Arr::dot((array) __('school_costs', [], 'en'))));
    }
}
