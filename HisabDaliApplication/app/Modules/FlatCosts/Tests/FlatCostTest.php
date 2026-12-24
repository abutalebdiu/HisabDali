<?php

namespace App\Modules\FlatCosts\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Levies;
use App\Modules\FlatCharges\Support\Taking;
use App\Modules\FlatCosts\Models\FlatAsk;
use App\Modules\FlatCosts\Support\BuildingCosts;
use App\Modules\FlatCosts\Support\FlatAsks;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Tests\BuildingSetup;
use App\Modules\Funds\Support\FundBook;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\Meters\Support\Meters;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M50.03, M50.04 The costs of a building, and money asked from the flats. Added by hand (batch 31). */
class FlatCostTest extends TestCase
{
    use BuildingSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBuilding();
    }

    private function complete(TestResponse $page): TestResponse
    {
        $page->assertOk();
        preg_match_all('/\b(flat_costs|funds|flats|meters)\.[a-z_]+(\.[a-z_0-9]+)*\b(?!["\/])/', strip_tags(preg_replace('/<(script|style).*?<\/\1>/s', '', $page->getContent())), $keys);
        $this->assertSame([], $keys[0]);

        return $page;
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->building->getKey())->where('code', $code)->sole()->getKey();
    }

    /** @param array<string, mixed> $more */
    private function write(string $kind, string $amount, array $more = []): TestResponse
    {
        return $this->from(route('panel.flat_costs.create', ['kind' => $kind]))->post(route('panel.flat_costs.store'), $more + ['kind' => $kind, 'amount' => $amount, 'day' => '2026-12-23', 'account_id' => $this->buildingCash, 'fund_id' => '', 'words' => 'ডিসেম্বরের জন্য', 'form_key' => (string) Str::uuid()]);
    }

    private function work(string $name = 'লিফট বদল', ?string $fund = null): CommunityWork
    {
        return Works::save($this->building, Works::BUILDING, null, ['name' => $name, 'starts_on' => '2026-12-01', 'started' => true, 'fund_id' => $fund, 'form_key' => (string) Str::uuid()], $this->buildingUserId);
    }

    /** Switch a module on or off for the building. */
    private function module(string $key, bool $on): void
    {
        DB::table('business_modules')->updateOrInsert(['business_id' => $this->building->getKey(), 'module' => $key], ['id' => (string) Str::uuid(), 'enabled' => $on, 'created_at' => now(), 'updated_at' => now()]);
        $this->freshAccess();
        $this->building->refresh();
        $this->asBuildingOwner();
    }

    public function test_every_button_opens_and_writes_on_its_heading_once(): void
    {
        $this->module('M79', false);
        $this->complete($this->get(route('panel.flat_costs.index')))->assertSee('এই মাসে কোনো খরচ লেখা হয়নি')->assertSee('kind=guard', false);
        $codes = ['guard' => '5967', 'cleaning' => '5967', 'lift' => '5968', 'generator' => '5968', 'electricity' => '5110', 'water' => '5110', 'repair' => '5160'];

        foreach ($codes as $kind => $code) {
            $this->complete($this->get(route('panel.flat_costs.create', ['kind' => $kind])));
            $key = (string) Str::uuid();
            $this->write($kind, '১০০', ['form_key' => $key])->assertSessionHasNoErrors();
            $this->write($kind, '১০০', ['form_key' => $key])->assertSessionHasNoErrors();
            $voucher = Voucher::query()->where('client_uuid', $key)->sole();
            $this->assertSame([$code, 10000, $kind], [$voucher->lines->firstWhere('line_kind', 'account')->account->code, (int) $voucher->total_paisa, $voucher->metaValue('flat_cost')], $kind);
        }

        $this->complete($this->get(route('panel.flat_costs.create', ['kind' => 'other'])))->assertSee('name="heading_id"', false)->assertSee('ভবনের বড় মেরামত');
        $this->write('other', '10')->assertSessionHasErrors('heading_id');
        $this->write('other', '10', ['heading_id' => $this->account('5969')])->assertSessionHasNoErrors();
        $this->write('lift', '10', ['work_id' => (string) Str::uuid()])->assertSessionHasErrors('work_id');
        $this->write('lift', '10', ['work_id' => (string) ($work = $this->work())->getKey()])->assertSessionHasNoErrors();
        $this->assertSame(1000, Works::figures($work)['spent']);
        $this->complete($this->get(route('panel.flat_costs.index')))->assertSee('গার্ড')->assertSee('৳৭২০.০০')->assertSee('লিফট বদল');
    }

    public function test_a_cost_is_taken_back_only_here_and_with_a_reason(): void
    {
        $this->write('electricity', '২,৪৫০')->assertSessionHasNoErrors();
        $voucher = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->post(route('panel.flat_costs.undo', $voucher), ['why' => 'x'])->assertSessionHasErrors('why');
        $this->post(route('panel.flat_costs.undo', $voucher), ['why' => 'দুবার লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertTrue($voucher->refresh()->isReversed());
        $other = CategoryVouchers::record($this->building, 'expense', ['voucher_date' => '2026-12-20', 'lines' => [['account_id' => $this->account('5110'), 'amount_paisa' => 5000]], 'payments' => [['account_id' => $this->buildingCash, 'amount_paisa' => 5000]]], $this->buildingUserId);
        $this->post(route('panel.flat_costs.undo', $other), ['why' => 'দুবার লেখা হয়েছিল'])->assertNotFound();
    }

    public function test_with_the_salary_part_on_the_pay_of_guards_is_written_there_and_shown_as_one_sum(): void
    {
        $this->module('M79', true);
        CategoryVouchers::record($this->building, 'expense', ['voucher_date' => '2026-12-20', 'lines' => [['account_id' => $this->account('5140'), 'amount_paisa' => 900000]], 'payments' => [['account_id' => $this->buildingCash, 'amount_paisa' => 900000]]], $this->buildingUserId);
        $this->complete($this->get(route('panel.flat_costs.index')))->assertDontSee('kind=guard', false)->assertSee('বেতনের অংশ চালু আছে')->assertSee('মোট ৳৯,০০০.০০');
        $this->write('guard', '5000')->assertSessionHasErrors('kind');
        $this->complete($this->get(route('panel.flat_costs.create', ['kind' => 'guard'])))->assertSee('এজেন্সির বিল');
        $this->complete($this->get(route('panel.flat_costs.create', ['kind' => 'cleaning'])))->assertSee('কর্মীর বেতন এখানে নয়');
        $this->write('cleaning', '300')->assertSessionHasNoErrors();
    }

    public function test_what_falls_on_each_flat(): void
    {
        $reserve = FundBook::reserve($this->building, $this->buildingUserId);
        CategoryVouchers::record($this->building, 'income', ['voucher_date' => '2026-12-01', 'lines' => [['account_id' => $this->account('4090'), 'amount_paisa' => 500000]], 'payments' => [['account_id' => $this->buildingCash, 'amount_paisa' => 500000]], 'fund_id' => (string) $reserve->getKey()], $this->buildingUserId);
        $this->write('electricity', '1001')->assertSessionHasNoErrors();
        // Paid by the reserve: not asked again.
        $this->write('repair', '3000', ['fund_id' => (string) $reserve->getKey()])->assertSessionHasNoErrors();
        $share = BuildingCosts::share($this->building, '2026-12-01', '2026-12-31');
        $this->assertSame([100100, 4, 25100, 5000], [$share['sum'], $share['flats'], $share['equal'], $share['sq_ft']]);
        // 1,000 and 1,500 of 5,000 square feet.
        $this->assertSame([20100, 20100, 30100, 30100], array_column($share['by_size'], 'paisa'));
        $this->complete($this->get(route('panel.flat_costs.index')))->assertSee('৳২৫১.০০')->assertSee('৳৩০১.০০')->assertSee('ফান্ড অনুযায়ী');
        Flats::update($this->flats['A1'], ['number' => 'A1', 'floor' => 1, 'sq_ft' => null]);
        $this->complete($this->get(route('panel.flat_costs.index')))->assertSee('১ টা ফ্ল্যাটের মাপ লেখা নেই');
    }

    public function test_money_for_a_repair_is_looked_at_and_then_asked_once(): void
    {
        $reserve = FundBook::reserve($this->building, $this->buildingUserId);
        $work = $this->work('লিফট বদল', (string) $reserve->getKey());
        $this->complete($this->get(route('panel.flat_costs.ask', ['work' => $work->getKey()])))->assertSee('value="লিফট বদল"', false);
        $form = ['form_key' => (string) Str::uuid(), 'work_id' => (string) $work->getKey(), 'title' => 'লিফট বদলের চাঁদা', 'amount' => '১০,০০১', 'way' => 'size', 'day' => '2026-12-31', 'fund_id' => (string) $reserve->getKey()];
        $this->complete($this->post(route('panel.flat_costs.ask.store'), $form))->assertSee('৳২,০০১.০০')->assertSee('৳৩,০০১.০০')->assertSee('রিজার্ভ ফান্ড');
        $this->assertSame(0, FlatAsk::query()->count());
        $this->post(route('panel.flat_costs.ask.store'), $form + ['yes' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('panel.flat_charges.levy', $form['form_key']));
        $this->post(route('panel.flat_costs.ask.store'), $form + ['yes' => '1'])->assertSessionHasNoErrors();
        $levy = Levies::all($this->building)->sole();
        $this->assertSame(['লিফট বদলের চাঁদা', 4, 1000400, (string) $reserve->getKey()], [$levy->title, $levy->flats, $levy->asked, $levy->fund_id]);
        $this->assertSame(200100, Charges::state($this->flats['A1'], '2026-12-31')['owed']);
        $this->assertSame([1, 1000400], [FlatAsk::query()->count(), FlatAsks::ofWork($work)->sole()->asked]);

        $html = Blade::render("@include('flat_costs::partials.work', ['work' => \$work])", ['work' => $work]);
        $this->assertStringContainsString('লিফট বদলের চাঁদা', $html);
        $this->assertStringContainsString(route('panel.flat_costs.ask', ['work' => $work->getKey()]), $html);
        $this->asBuildingStaff('data_entry');
        $this->assertStringNotContainsString(route('panel.flat_costs.ask'), Blade::render("@include('flat_costs::partials.work', ['work' => \$work])", ['work' => $work]));
    }

    /** Batch 32: what the flats paid for a repair is seen on its page. */
    public function test_what_the_flats_paid_stands_on_the_page_of_the_work(): void
    {
        $work = $this->work('ছাদ মেরামত', null);
        $this->get(route('panel.building_works.show', $work))->assertOk()->assertDontSee('ফ্ল্যাটগুলো দিয়েছে');
        $form = ['form_key' => (string) Str::uuid(), 'work_id' => (string) $work->getKey(), 'title' => 'ছাদের চাঁদা', 'amount' => '4000', 'way' => 'equal', 'day' => '2026-12-20', 'fund_id' => '', 'yes' => '1'];
        $this->post(route('panel.flat_costs.ask.store'), $form)->assertSessionHasNoErrors();
        Taking::take($this->building, [(string) $this->flats['A1']->getKey() => ['sum' => 1000_00]], ['account_id' => $this->buildingCash, 'day' => '2026-12-22', 'key' => (string) Str::uuid()], $this->buildingUserId);

        foreach (['show', 'print'] as $page) {
            $this->get(route('panel.building_works.'.$page, $work))->assertOk()->assertSee('ফ্ল্যাটগুলো দিয়েছে')->assertSee('৳১,০০০.০০');
        }
    }

    public function test_asking_refuses_what_cannot_be_shared(): void
    {
        $form = ['form_key' => (string) Str::uuid(), 'title' => 'পানির লাইন', 'amount' => '4000', 'way' => 'equal', 'day' => '2026-12-31', 'fund_id' => '', 'work_id' => ''];
        $all = array_map(fn ($f) => (string) $f->getKey(), array_values($this->flats));
        $post = fn (array $more) => $this->from(route('panel.flat_costs.ask'))->post(route('panel.flat_costs.ask.store'), $more + $form);
        $post(['leave_out' => $all])->assertSessionHasErrors('leave_out');
        $post(['work_id' => (string) Str::uuid()])->assertSessionHasErrors('work_id');
        $post(['fund_id' => (string) Str::uuid()])->assertSessionHasErrors('fund_id');
        $post(['amount' => '0'])->assertSessionHasErrors('amount');
        // Far too much, also by size, is said in words; a month that is no word is this month.
        $post(['amount' => '999999999999', 'way' => 'size'])->assertSessionHasErrors('amount');
        $this->get(route('panel.flat_costs.index', ['month' => ['2026-12']]))->assertOk();
        Flats::update($this->flats['B1'], ['number' => 'B1', 'floor' => 2, 'sq_ft' => null]);
        $post(['way' => 'size'])->assertSessionHasErrors('way');
        // One flat left out: the three others carry it.
        $this->complete($post(['leave_out' => [$all[0]]]))->assertSee('৳১,৩৩৪.০০');
    }

    public function test_a_reading_of_a_sub_meter_is_asked_from_its_flat_once(): void
    {
        $base = ['utility' => 'electricity', 'kind' => 'postpaid', 'unit' => 'kwh', 'fixed_charge_paisa' => 0, 'vat_percent' => 0];
        $main = Meters::save($this->building, null, ['name' => 'মূল মিটার'] + $base, $this->buildingUserId);
        $sub = Meters::save($this->building, null, ['name' => 'A1 মিটার', 'parent_meter_id' => (string) $main->getKey(), 'unit_price' => '10.5'] + $base, $this->buildingUserId);
        $free = Meters::save($this->building, null, ['name' => 'A2 মিটার', 'parent_meter_id' => (string) $main->getKey()] + $base, $this->buildingUserId);

        foreach ([$sub, $free, $main] as $meter) {
            foreach (['2026-11-22' => 100000, '2026-12-22' => 150000] as $day => $value) {
                MeterReadings::record($this->building, $meter, ['reading_on' => $day, 'reading_value' => $value], $this->buildingUserId);
            }
        }

        $rows = FlatAsks::readings($this->building);
        $this->assertCount(2, $rows);
        $reading = MeterReading::query()->where('meter_id', $sub->getKey())->where('reading_on', '2026-12-22')->sole();
        $this->complete($this->get(route('panel.flat_costs.meters')))->assertSee('৳৫২৫.০০')->assertSee('ইউনিটের দাম লেখা নেই');
        $id = (string) $reading->getKey();
        $form = ['day' => '2026-12-31', 'pick' => [$id], 'flat' => [$id => '']];
        $this->post(route('panel.flat_costs.meters.store'), $form)->assertSessionHasErrors('flat.'.$id);
        $form['flat'][$id] = (string) $this->flats['A1']->getKey();
        $this->post(route('panel.flat_costs.meters.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.flat_costs.meters.store'), $form)->assertSessionHasErrors('flat.'.$id);
        $levy = Levies::all($this->building)->sole();
        $this->assertSame(['বিদ্যুৎ, ৫০ ইউনিট, ২২/১২/২০২৬ তারিখের রিডিং', 52500], [$levy->title, $levy->asked]);
        $this->assertCount(1, FlatAsks::readings($this->building));

        // Taken back on the page of charges: it can be asked again, and the flat is remembered.
        Levies::cancel($this->building, $levy->id, null, 'ভুল ফ্ল্যাট');
        $again = FlatAsks::readings($this->building)->first(fn (object $r) => (string) $r->reading->getKey() === $id);
        $this->assertSame((string) $this->flats['A1']->getKey(), $again->flat_id);
        $this->post(route('panel.flat_costs.meters.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('flat_meter_dues')->count());
    }

    public function test_a_regular_bill_that_is_due_has_its_pay_button_and_takes_the_fund(): void
    {
        FundBook::reserve($this->building, $this->buildingUserId);
        $bill = Bills::save($this->building, null, ['name' => 'লিফটের মাসিক সার্ভিস', 'bill_kind' => 'other', 'expense_account_id' => $this->account('5160'), 'party_id' => null, 'frequency' => 'monthly', 'interval_days' => null, 'day_of_month' => 18, 'month_of_year' => null,
            'starts_on' => '2026-12-01', 'ends_on' => null, 'amount_kind' => 'fixed', 'amount_paisa' => 250000, 'estimated_paisa' => null, 'due_after_days' => 7, 'remind_before_days' => 3, 'auto_create' => 'draft', 'payment_account_id' => $this->buildingCash, 'active' => true], $this->buildingUserId);
        BillScheduler::makeRuns($bill);
        $run = RecurringBillRun::query()->sole();
        $this->complete($this->get(route('panel.flat_costs.index')))->assertSee('লিফটের মাসিক সার্ভিস')->assertSee(route('panel.recurring_bills.runs.pay', $run), false);
        $this->get(route('panel.recurring_bills.runs.pay', $run))->assertOk()->assertSee('name="fund_id"', false)->assertSee('রিজার্ভের টাকা থেকে খরচ হলে');
        $this->asBuildingStaff('data_entry', ['core.ledger.bill.view']);
        $this->get(route('panel.flat_costs.index'))->assertOk()->assertDontSee('লিফটের মাসিক সার্ভিস');
    }

    public function test_who_may_see_write_and_ask(): void
    {
        $this->asBuildingStaff('data_entry');
        $this->get(route('panel.flat_costs.index'))->assertOk()->assertDontSee(route('panel.flat_costs.ask'), false);
        $this->write('lift', '10')->assertSessionHasNoErrors();
        $this->post(route('panel.flat_costs.undo', Voucher::query()->where('voucher_type', 'expense')->sole()), ['why' => 'দুবার লেখা হয়েছিল'])->assertForbidden();
        $this->get(route('panel.flat_costs.ask'))->assertForbidden();
        $this->get(route('panel.flat_costs.meters'))->assertForbidden();
        $this->asBuildingStaff('viewer', ['community.building.cost.view']);
        $this->get(route('panel.flat_costs.index'))->assertForbidden();
        $this->signInOwner('mosque');
        $this->assertNotSame(200, $this->get(route('panel.flat_costs.index'))->getStatusCode());
    }

    public function test_in_english_no_words_are_missing(): void
    {
        $this->withSession(['locale' => 'en']);
        $this->write('water', '10')->assertSessionHasNoErrors();

        foreach ([route('panel.flat_costs.index'), route('panel.flat_costs.create', ['kind' => 'lift']), route('panel.flat_costs.ask'), route('panel.flat_costs.meters')] as $url) {
            $this->complete($this->get($url));
        }
    }
}
