<?php

namespace App\Modules\FlatCharges\Tests;

use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\FlatCharges\Models\FlatReceipt;
use App\Modules\FlatCharges\Support\ChargeList;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Levies;
use App\Modules\FlatCharges\Support\Rates;
use App\Modules\Flats\Database\Seeders\BuildingDemoSeeder;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Flats\Tests\BuildingSetup;
use App\Modules\Funds\Models\Fund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M50.02 The pages of the service charge: from the rate to the receipt in Bangla digits, sheet, bills, dues, who may do what, another building, English, the demo. Added by hand (batch 31). */
class ChargePagesTest extends TestCase
{
    use BuildingSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBuilding();
    }

    public function test_from_the_rate_to_the_receipt_and_back(): void
    {
        $this->get(route('panel.flat_charges.index'))->assertOk()->assertSee('৪ টি ফ্ল্যাটের চার্জ এখনো ধরা হয়নি।');
        $this->post(route('panel.flat_charges.rates.store'), ['way' => 'size', 'rate' => '২.৫০', 'reserve' => '৩০০', 'month' => '2026-11', 'pick' => $this->ids()])->assertSessionHasNoErrors()->assertRedirect(route('panel.flat_charges.index'));
        $this->assertSame(2 * (2500_00 + 300_00), Charges::state($this->flats['A1'])['owed']);
        $this->get(route('panel.flat_charges.rates'))->assertOk()->assertSee('value="২.৫০"', false)->assertSee('এখন ৳২,৫০০');
        $flat = $this->flats['B2'];
        $this->get(route('panel.flat_charges.take', $flat))->assertOk()->assertSee('এখন বাকি ৳৮,১০০')->assertSee('তানভীর আহমেদ')->assertDontSee('1711000705');
        $form = ['form_key' => (string) Str::uuid(), 'sum' => '৪,০৫০', 'party_id' => (string) $this->flatTenant->getKey(), 'account_id' => $this->buildingCash, 'day' => '2026-12-23', 'note' => 'নগদ'];
        $this->post(route('panel.flat_charges.take.store', $flat), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.flat_charges.take.store', $flat), $form)->assertSessionHasNoErrors();
        $receipt = FlatReceipt::query()->sole();
        $this->get(route('panel.flat_charges.receipt', $receipt))->assertOk()->assertSee('৳৪,০৫০')->assertSee('নভেম্বর ২০২৬')->assertSee('রিজার্ভ ফান্ড')->assertSee('এখন বাকি ৳৪,০৫০।')->assertDontSee('1711000705');
        $this->get(route('panel.flat_charges.receipt.print', $receipt))->assertOk()->assertSee('নমুনা ফ্ল্যাট মালিক সমিতি')->assertSee('তানভীর আহমেদ')->assertDontSee('1711000705');
        $this->get(route('panel.flat_charges.receipt.print', [$receipt, 'paper' => 'a5']))->assertOk();
        $voucher = $receipt->vouchers()->first();
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee(route('panel.flat_charges.receipt', $receipt), false)->assertSee('ফ্ল্যাটের টাকা জমা');
        $this->assertStringStartsWith('HC', $voucher->number);
        $this->get(route('panel.flat_charges.flat', $flat))->assertOk()->assertSee('ডিসেম্বর ২০২৬')->assertDontSee('সার্ভিস চার্জ, নভেম্বর ২০২৬');
        $this->get(route('panel.flat_charges.receipts', ['day' => '2026-12-23']))->assertOk()->assertSee('B২');
        $this->post(route('panel.flat_charges.receipt.undo', $receipt), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.flat_charges.receipt.undo', $receipt), ['reason' => 'ভুল ফ্ল্যাটে লেখা'])->assertSessionHasNoErrors();
        $this->get(route('panel.flat_charges.receipt', $receipt))->assertOk()->assertSee('বাতিল');
        $this->get(route('panel.flat_charges.receipt.print', $receipt))->assertOk()->assertSee('class="stamp"', false);
        $this->assertSame(8100_00, Charges::state($flat)['owed']);
    }

    public function test_rates_are_refused_in_words(): void
    {
        $c1 = Flats::add($this->building, ['number' => 'C1'], $this->buildingUserId);
        $post = fn (array $with) => $this->from(route('panel.flat_charges.rates'))->post(route('panel.flat_charges.rates.store'), $with + ['way' => 'equal', 'charge' => '১০০০', 'month' => '2026-12', 'pick' => [...$this->ids()]]);
        $post(['way' => 'size', 'rate' => '2'])->assertSessionHasErrors(['pick' => 'মাপ লেখা নেই: C১। আগে মাপ লিখুন বা ফ্ল্যাটটি বাদ দিন।']);
        $post(['charge' => ''])->assertSessionHasErrors('charge');
        $post(['pick' => []])->assertSessionHasErrors('pick');
        $post(['pick' => [(string) Str::uuid()]])->assertSessionHasErrors('pick');
        $post(['month' => '2026-13'])->assertSessionHasErrors('month');
        $post(['way' => 'own'])->assertSessionHasErrors('pick');
        $post(['way' => 'own', 'own' => [(string) $c1->getKey() => '৭৫০']])->assertSessionHasNoErrors();
        $this->assertSame([750_00, null], [(int) Rates::now($c1)['charge']->amount_paisa, Rates::now($this->flats['A1'])['charge']]);
    }

    public function test_the_sheet_takes_only_who_paid_and_proposes_the_fine(): void
    {
        $this->rates(1000_00, '2026-11');
        FlatSettings::save($this->building, ['fine_paisa' => 50_00, 'last_day' => 10]);
        [$a1, $a2, $b1] = array_map(fn (string $n) => (string) $this->flats[$n]->getKey(), ['A1', 'A2', 'B1']);
        $this->get(route('panel.flat_charges.sheet'))->assertOk()->assertSee('৳২,০০০')->assertSee('জরিমানা (৳১০০)')->assertDontSee('1711000701');
        $rows = [$a1 => ['ask' => '200000', 'full' => '1', 'sum' => '', 'fine' => '১০০'], $a2 => ['ask' => '200000', 'sum' => '৫০০', 'fine' => '০'], $b1 => ['ask' => '200000', 'sum' => '', 'fine' => '100']];
        $form = ['form_key' => (string) Str::uuid(), 'day' => '2026-12-23', 'account_id' => $this->buildingCash];
        $this->post(route('panel.flat_charges.sheet.store'), ['rows' => $rows] + $form)->assertSessionHasNoErrors()->assertSessionHas('success', '২ টি ফ্ল্যাট থেকে মোট ৳২,৬০০ জমা হয়েছে।');
        $this->assertSame([0, 1500_00, 2000_00, 100_00], [Charges::state($this->flats['A1'])['owed'], Charges::state($this->flats['A2'])['owed'], Charges::state($this->flats['B1'])['owed'], -$this->buildingBooks('4978')]);
        $this->post(route('panel.flat_charges.sheet.store'), ['form_key' => (string) Str::uuid(), 'rows' => [$b1 => ['sum' => '']]] + $form)->assertSessionHasErrors('rows');
        $this->post(route('panel.flat_charges.sheet.store'), ['form_key' => (string) Str::uuid(), 'rows' => [$b1 => ['sum' => 'abc']]] + $form)->assertSessionHasErrors("rows.$b1.sum");
        // Asked once: the flat that left it out is not asked again.
        $this->get(route('panel.flat_charges.take', $this->flats['A2']))->assertOk()->assertDontSee('name="fine"', false);
        $this->get(route('panel.flat_charges.take', $this->flats['B1']))->assertOk()->assertSee('name="fine"', false);
    }

    public function test_a_levy_is_asked_for_shown_and_taken_back(): void
    {
        $this->get(route('panel.flat_charges.levies.create', ['title' => 'ছাদ মেরামত']))->assertOk()->assertSee('value="ছাদ মেরামত"', false);
        $form = ['form_key' => $key = (string) Str::uuid(), 'title' => 'ছাদ মেরামত', 'day' => '2026-12-20', 'way' => 'equal', 'charge' => '১৫০০', 'pick' => $this->ids()];
        $this->post(route('panel.flat_charges.levies.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.flat_charges.levy', $key));
        $this->post(route('panel.flat_charges.levies.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([1, 6000_00], [Levies::all($this->building)->count(), Levies::find($this->building, $key)->asked]);
        $this->get(route('panel.flat_charges.levies'))->assertOk()->assertSee('৪ টি ফ্ল্যাট এখনো দেয়নি');
        $this->get(route('panel.flat_charges.levy', $key))->assertOk()->assertSee('B২')->assertSee('৳৬,০০০');
        $this->get(route('panel.flat_charges.levy', (string) Str::uuid()))->assertNotFound();
        $this->post(route('panel.flat_charges.levy.cancel', $key), ['reason' => 'লাগবে না', 'flat' => (string) $this->flats['A1']->getKey()])->assertSessionHasNoErrors();
        $this->assertSame(3, Levies::find($this->building, $key)->flats);
        $this->post(route('panel.flat_charges.levies.store'), ['title' => '', 'way' => 'x'] + $form)->assertSessionHasErrors(['title', 'way']);
        $this->post(route('panel.flat_charges.levies.store'), ['form_key' => (string) Str::uuid(), 'fund_id' => (string) Str::uuid()] + $form)->assertSessionHasErrors('fund_id');
    }

    public function test_letting_off_and_the_old_dues_on_the_page_of_a_flat(): void
    {
        $this->rates(1000_00, '2026-11');
        $flat = $this->flats['A1'];
        $plan = (string) Rates::now($flat)['charge']->getKey();
        $this->post(route('panel.flat_charges.let_off', $flat), ['plan' => $plan, 'day' => '2026-11-01', 'left' => '৪০০', 'why' => 'পানি ছিল না'])->assertSessionHasNoErrors();
        $this->post(route('panel.flat_charges.opening', $flat), ['opening' => '২৫০০'])->assertSessionHasNoErrors();
        $this->get(route('panel.flat_charges.flat', $flat))->assertOk()->assertSee('পানি ছিল না')->assertSee('আগের বাকি')->assertSee('৳৩,৯০০');
        $this->post(route('panel.flat_charges.let_off.back', $flat), ['plan' => $plan, 'day' => '2026-11-01'])->assertSessionHasNoErrors();
        $this->assertSame(4500_00, Charges::state($flat)['owed']);
        $this->post(route('panel.flat_charges.let_off', $flat), ['plan' => $plan, 'day' => '2026-11-15', 'left' => '0', 'why' => 'কারণ আছে'])->assertSessionHasErrors('day');
        $this->post(route('panel.flat_charges.let_off', $flat), ['plan' => $plan, 'day' => '2026-11-01', 'left' => '0', 'why' => ''])->assertSessionHasErrors('why');
    }

    public function test_bills_add_up_and_are_only_paper(): void
    {
        $this->rates(1000_00, '2026-11', 200_00);
        FlatSettings::save($this->building, ['last_day' => 10, 'fine_paisa' => 50_00, 'bill_words' => 'ধন্যবাদান্তে কমিটি']);
        $this->take($this->flats['A1'], 1900_00);
        $this->take($this->flats['A2'], 3600_00);
        $bills = ChargeList::bills($this->building, '2026-12')->keyBy(fn ($b) => $b->flat->number);
        // A1 paid November, and 700 of December; A2 is paid until January.
        $this->assertSame([0, 700_00, 500_00, '2026-12-10'], [$bills['A1']->before, $bills['A1']->paid, $bills['A1']->total - $bills['A1']->fine, $bills['A1']->last]);
        $this->assertSame([0, 1200_00, 0], [$bills['A2']->before, $bills['A2']->paid, $bills['A2']->total]);
        $this->assertSame([1200_00, 0, 100_00, 2500_00], [$bills['B1']->before, $bills['B1']->paid, $bills['B1']->fine, $bills['B1']->total]);

        foreach ($bills as $b) {
            $this->assertSame($b->total, $b->before + array_sum(array_column($b->lines, 'paisa')) - $b->paid + $b->fine);
        }

        $vouchers = DB::table('vouchers')->count();
        $this->get(route('panel.flat_charges.bills'))->assertOk()->assertSee('value="2027-01"', false);
        $this->get(route('panel.flat_charges.bills.print', ['month' => '2026-12']))->assertOk()->assertSee('ডিসেম্বর ২০২৬ মাসের বিল')->assertSee('ধন্যবাদান্তে কমিটি')->assertSee('১০-১২-২০২৬')->assertDontSee('1711000701')->assertSee('নাসরিন সুলতানা');
        $this->get(route('panel.flat_charges.bills.print', ['month' => '2026-12', 'owing' => 1, 'per' => 2]))->assertOk()->assertDontSee('নাসরিন সুলতানা');
        $this->get(route('panel.flat_charges.bills.print', ['month' => 'x', 'per' => 'y', 'flat' => (string) $this->flats['B1']->getKey()]))->assertOk()->assertSee('রফিকুল ইসলাম')->assertDontSee('কামাল হোসেন');
        $this->assertSame($vouchers, DB::table('vouchers')->count());
    }

    public function test_dues_by_age_paper_excel_and_reports(): void
    {
        $this->rates(1000_00, '2026-06');
        $this->take($this->flats['A1'], 6000_00);
        $this->take($this->flats['A2'], 5000_00);
        $this->get(route('panel.flat_charges.dues'))->assertOk()->assertSee('৪ টি ফ্ল্যাটের মোট বাকি ৳১৭,০০০')->assertSee('এ মাসের: ৳১,০০০')->assertSee('১ থেকে ৩ মাস: ৳২,০০০')->assertSee('৩ মাসের বেশি: ৳১৪,০০০')->assertSee('সুবিধামতো দিয়ে দিলে উপকার হয়')->assertDontSee('1711000705');
        $this->get(route('panel.flat_charges.dues', ['q' => 'তানভীর']))->assertOk()->assertSee('B২')->assertDontSee('কামাল হোসেন');
        $this->get(route('panel.flat_charges.dues.print'))->assertOk()->assertSee('৳১৭,০০০');
        $this->get(route('panel.flat_charges.dues.print', ['export' => 'xlsx']))->assertOk()->assertDownload();

        foreach (['month', 'flat', 'kind'] as $by) {
            $this->get(route('panel.flat_charges.report', ['by' => $by]))->assertOk()->assertSee('৳১১,০০০');
        }

        $this->get(route('panel.flat_charges.report', ['by' => 'flat', 'export' => 'xlsx']))->assertOk()->assertDownload();
        $this->get(route('panel.reports.index'))->assertOk()->assertSee('ফ্ল্যাটের সার্ভিস চার্জ জমা');
    }

    public function test_settings_start_without_a_fine(): void
    {
        $this->get(route('panel.flat_charges.settings'))->assertOk()->assertSee('শুরুতে কোনো জরিমানা নেই');
        $this->put(route('panel.flat_charges.settings.update'), ['last_day' => '১০', 'fine_sum' => '৫০', 'fine_most' => '', 'bill_words' => 'সময়মতো দিন'])->assertSessionHasNoErrors();
        $this->assertSame([10, 50_00, null], [FlatSettings::of($this->building->refresh())['last_day'], FlatSettings::of($this->building)['fine_paisa'], FlatSettings::of($this->building)['fine_most_paisa']]);
        $this->put(route('panel.flat_charges.settings.update'), ['last_day' => '৩১'])->assertSessionHasErrors('last_day');
    }

    public function test_who_may_do_what_and_another_building(): void
    {
        $this->rates(1000_00, '2026-12');
        $receipt = $this->take($this->flats['A1'], 1000_00);
        $this->asBuildingStaff('viewer');
        $this->get(route('panel.flat_charges.index'))->assertForbidden();
        $this->asBuildingStaff('data_entry');
        $this->get(route('panel.flat_charges.index'))->assertOk()->assertDontSee(route('panel.flat_charges.rates'), false);
        $this->get(route('panel.flat_charges.take', $this->flats['A2']))->assertOk();
        $this->get(route('panel.flat_charges.rates'))->assertForbidden();
        $this->get(route('panel.flat_charges.settings'))->assertForbidden();
        $this->post(route('panel.flat_charges.receipt.undo', $receipt), ['reason' => 'ভুল করে লেখা'])->assertForbidden();
        $this->get(route('panel.flat_charges.receipt', $receipt))->assertOk()->assertDontSee(route('panel.flat_charges.receipt.undo', $receipt), false);
        ['business' => $other] = $this->signInOwner('apartment');
        $this->get(route('panel.flat_charges.receipt', $receipt))->assertNotFound();
        $this->get(route('panel.flat_charges.flat', $this->flats['A1']))->assertNotFound();
        $this->post(route('panel.flat_charges.take.store', $this->flats['A1']), [])->assertNotFound();
        $this->post(route('panel.flat_charges.rates.store'), ['way' => 'equal', 'charge' => '1', 'month' => '2026-12', 'pick' => $this->ids()])->assertSessionHasErrors('pick');
        $this->assertSame(0, Charges::dues($other)->count());
    }

    public function test_every_page_in_english_with_the_words_in_both(): void
    {
        $this->assertSame(array_keys(Arr::dot(require app_path('Modules/FlatCharges/lang/bn/flat_charges.php'))), array_keys(Arr::dot(require app_path('Modules/FlatCharges/lang/en/flat_charges.php'))));
        $this->rates(1000_00, '2026-10', 100_00);
        FlatSettings::save($this->building, ['fine_paisa' => 50_00, 'fine_most_paisa' => 75_00]);
        $flat = $this->flats['A1'];
        $levy = Charges::extra($this->building, array_values($this->flats), array_fill_keys($this->ids(), 500_00), '2026-12-10', 'Lift', null, $this->buildingUserId);
        Rates::letOff($flat, (string) Rates::now($flat)['charge']->getKey(), '2026-10-01', 100_00, 'A reason', $this->buildingUserId);
        $receipt = $this->take($flat, 700_00);
        $this->withSession(['locale' => 'en']);
        $pages = [...array_map(fn (string $p) => route('panel.flat_charges.'.$p), ['index', 'receipts', 'levies', 'levies.create', 'dues', 'dues.print', 'bills', 'bills.print', 'report', 'sheet', 'rates', 'settings']),
            route('panel.flat_charges.flat', $flat), route('panel.flat_charges.take', $flat), route('panel.flat_charges.receipt', $receipt), route('panel.flat_charges.receipt.print', $receipt), route('panel.flat_charges.levy', $levy)];

        foreach ($pages as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/-])(flats|flat_charges|ui|funds|reports)\.[a-z_]+(\.[a-z_]+)*(?![\w(\/])/', strip_tags((string) $html), $page);
        }

        $this->get(route('panel.flat_charges.index'))->assertSee('Owed in all');
    }

    public function test_the_lists_ask_the_database_a_fixed_number_of_times(): void
    {
        $this->rates(1000_00, '2026-10', 100_00);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            ChargeList::rows($this->building);
            Charges::dues($this->building);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $few = $count();
        Flats::many($this->building, array_map(fn (int $i) => ['number' => 'D'.$i, 'floor' => 4], range(1, 8)), $this->buildingUserId);
        $this->rates(1000_00, '2026-10', 100_00);
        $this->assertSame($few, $count());
    }

    public function test_the_demo_building_is_made_once(): void
    {
        $this->seed(EntityTypeSeeder::class);
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(BuildingDemoSeeder::class);
        $this->seed(BuildingDemoSeeder::class);
        $this->assertNotNull($demo = BuildingDemoSeeder::business());
        $this->assertSame([6, 7, 1], [Flats::active($demo)->count(), Flat::query()->withoutGlobalScopes()->join('flat_receipts as r', 'r.asset_id', '=', 'flats.asset_id')->where('r.business_id', $demo->getKey())->count(), Fund::query()->withoutGlobalScopes()->where('business_id', $demo->getKey())->where('kind', Fund::RESERVE)->count()]);
        $this->assertGreaterThan(0, Charges::dues($demo)->count());
        $this->assertSame(0, DB::table('parties')->where('business_id', $demo->getKey())->where('name', 'not like', 'নমুনা%')->count());
    }

    /** @return list<string> flats in use */
    private function ids(): array
    {
        return Flats::active($this->building)->map(fn (Flat $f) => (string) $f->getKey())->all();
    }

    private function rates(int $charge, string $month, ?int $reserve = null): void
    {
        $have = Rates::nows((string) $this->building->getKey(), $this->ids());
        Rates::set($this->building, array_fill_keys(array_values(array_filter($this->ids(), fn (string $id) => ! isset($have[$id]))), ['charge' => $charge, 'reserve' => $reserve]), $month, $this->buildingUserId);
    }

    private function take(Flat $flat, int $sum): FlatReceipt
    {
        return \App\Modules\FlatCharges\Support\Taking::take($this->building, [(string) $flat->getKey() => ['sum' => $sum]], ['account_id' => $this->buildingCash, 'day' => '2026-12-23', 'key' => (string) Str::uuid()], $this->buildingUserId)->first();
    }
}
