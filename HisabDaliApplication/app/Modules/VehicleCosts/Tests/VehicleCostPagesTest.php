<?php

namespace App\Modules\VehicleCosts\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Modules\AssetCare\Support\AssetServices;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\VehicleCosts\Database\Seeders\VehicleCostDemoSeeder;
use App\Modules\VehicleCosts\Models\VehicleJob;
use App\Modules\VehicleCosts\Support\CostLines;
use App\Modules\VehicleCosts\Support\Parts;
use App\Modules\VehicleCosts\Support\PerKm;
use App\Modules\VehicleCosts\Support\VehicleJobs;
use App\Modules\VehicleCosts\Support\VehicleMoney;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M37.05 What each vehicle cost and brought in, cost of one km, parts used, the pages and their copies. Added by hand (batch 24). */
class VehicleCostPagesTest extends TestCase
{
    use RefreshDatabase;
    use VehicleCostSetup;

    public function test_money_by_kind_from_the_books(): void
    {
        $truck = $this->vehicle($this->business, 'ঢাকা ট ১১-৫০০০', 'truck');
        $papers = $this->ownHeading('ফিটনেস ও ট্যাক্স টোকেন');
        $this->repair();
        $this->spend('5180', 250000);
        $this->spend($papers, 120000);
        $this->spend('5140', 70000);
        $this->due(500000);
        $this->let(50000);
        $this->spend('5180', 900000, vehicle: $truck);
        $this->spend('5180', 1000, '2026-11-30');

        $row = $this->money();
        $this->assertSame([450000, 110000 + 250000 + 120000 + 70000], [$row['income'], $row['cost']]);
        $this->assertSame(['repair' => 110000, 'fuel' => 250000, 'papers' => 120000, 'accident' => 0, 'other' => 70000, 'deposit' => 450000, 'rent' => 0, 'trip' => 0, 'other_income' => 0], VehicleMoney::kinds($row));
        $this->assertSame(900000, $this->money($truck)['cost']);
        $this->assertSame([], VehicleMoney::of($this->business, [], '2026-12-01', '2026-12-31'));
    }

    public function test_rent_trips_accidents_and_what_is_let_off_of_them(): void
    {
        $kind = fn (string $side, string $code, string $source = '') => VehicleMoney::kind($side, $code, '', $source, false, 'general');
        $this->assertSame(['rent', 'rent', 'trip', 'trip', 'deposit', 'other_income'], [$kind('income', '4951'), $kind('income', '4960', 'rental'), $kind('income', '4952'), $kind('income', '4960', 'trip'), $kind('income', '4960', 'daily'), $kind('income', '4090')]);
        $this->assertSame(['accident', 'accident', 'other', 'fuel'], [$kind('cost', '5955'), $kind('cost', '5960'), $kind('cost', '5290'), $kind('cost', '5180')]);
        // On the chart of a shop 5180 is licences and fees.
        $this->assertSame('papers', VehicleMoney::kind('cost', '5180', '', '', false, 'shop'));
    }

    public function test_the_cost_of_a_planned_service_is_a_repair_whatever_its_heading(): void
    {
        $service = AssetServices::create($this->cng, ['name' => 'ধোয়া', 'every_n' => 7, 'every_unit' => 'day', 'every_run' => null, 'run_kind' => null, 'start_on' => '2026-12-01', 'start_value' => null, 'remind_days' => 0, 'remind_run' => null, 'expected_paisa' => null, 'party_id' => null, 'note' => null], (string) $this->user->id);
        AssetServices::done($service, ['form_key' => (string) Str::uuid(), 'done_on' => '2026-12-15', 'cost_paisa' => 15000, 'pay' => 'now', 'account_id' => $this->account('5290'), 'payment_account_id' => $this->account('1010')], (string) $this->user->id);
        $this->assertSame(15000, VehicleMoney::kinds($this->money())['repair']);
        $this->get(route('panel.vehicle_costs.vehicle', $this->cng))->assertOk()->assertSee('ধোয়া');
    }

    public function test_every_cost_in_time_order_and_reversed_ones_left_out(): void
    {
        $fuel = $this->spend('5180', 20000, '2026-12-05', note: 'ডিজেল ২০ লিটার');
        $wrong = $this->spend('5180', 99900, '2026-12-06', note: 'ভুল এন্ট্রি');
        Vouchers::reverse($wrong, 'দুবার লেখা হয়েছিল', (string) $this->user->id);
        $job = $this->repair();
        $lines = CostLines::all($this->business, $this->cng, '2026-12-01', '2026-12-31', 50);

        $this->assertSame([['2026-12-20', 110000, (string) $job->id], ['2026-12-05', 20000, null]], $lines->map(fn ($l) => [$l['day'], $l['paisa'], $l['job'] === null ? null : (string) $l['job']])->all());
        $this->assertSame($this->money()['cost'], (int) $lines->sum('paisa'));
        $this->get(route('panel.vehicle_costs.vehicle', $this->cng))->assertOk()->assertSee('ডিজেল ২০ লিটার')->assertSee('ব্রেক প্যাড বদল')->assertDontSee('ভুল এন্ট্রি')->assertSee(route('panel.vouchers.show', $fuel), false);
    }

    public function test_the_cost_of_one_km_counts_only_the_days_between_two_readings(): void
    {
        $read = fn (string $day, float $km) => Readings::write($this->cng, 'km', $day, $km, (string) $this->user->id);
        $this->assertNull(PerKm::of($this->business, $this->cng, '2026-12-01', '2026-12-22'));
        $read('2026-12-05', 10000);
        $this->spend('5180', 500000, '2026-12-03');
        $this->spend('5180', 100000, '2026-12-10');
        $this->assertNull(PerKm::of($this->business, $this->cng, '2026-12-01', '2026-12-22'));
        $read('2026-12-20', 10500);
        $this->spend('5180', 700000, '2026-12-21');
        $this->assertSame(['from' => '2026-12-06', 'to' => '2026-12-20', 'km' => 500.0, 'cost' => 100000, 'paisa' => 200], PerKm::of($this->business, $this->cng, '2026-12-01', '2026-12-22'));
        $this->get(route('panel.vehicle_costs.vehicle', $this->cng))->assertOk()->assertSee('প্রতি কিলোমিটারে খরচ ৳২.০০')->assertSee('৫০০ কিমি');
    }

    public function test_the_same_part_again_and_the_parts_used(): void
    {
        $this->repair(['done_on' => '2026-11-10']);
        $this->repair(['done_on' => '2026-12-20', 'bought' => [['name' => ' ব্রেক-প্যাড ', 'qty' => null, 'amount_paisa' => 45000], ['name' => 'টায়ার', 'qty' => null, 'amount_paisa' => 300000]]]);
        VehicleJobs::undo($this->repair(['done_on' => '2026-12-21']), 'ভুল করে লেখা হয়েছিল', (string) $this->user->id);
        $id = (string) $this->cng->id;

        $this->assertSame([$id => [['key' => 'ব্রেকপ্যাড', 'name' => ' ব্রেক-প্যাড ', 'times' => 2, 'days' => 40]]], Parts::repeats($this->business, [$id]));
        $this->get(route('panel.vehicle_costs.index'))->assertOk()->assertSee('৪০ দিনে ২ বার');
        $this->get(route('panel.vehicles.show', $this->cng))->assertOk()->assertSee('৪০ দিনে ২ বার')->assertSee(route('panel.vehicle_costs.vehicle', $this->cng), false);
        $this->get(route('panel.vehicle_costs.parts'))->assertOk()->assertSeeInOrder(['টায়ার', '৳৩,০০০.০০', '২ বার', '৳১,২৫০.০০']);
        $this->get(route('panel.vehicle_costs.parts', ['q' => 'টায়া']))->assertOk()->assertSee('টায়ার')->assertDontSee('২ বার');
        $this->get(route('panel.vehicle_costs.parts', ['part' => 'ব্রেকপ্যাড']))->assertOk()->assertSee('১০-১১-২০২৬')->assertSee('২০-১২-২০২৬')->assertDontSee('২১-১২-২০২৬');
    }

    public function test_the_month_with_bangla_digits_and_a_sold_vehicle(): void
    {
        $old = $this->vehicle($this->business, 'ঢাকা থ ৭৭-৭৭৭৭');
        $this->spend('5180', 40000, '2026-11-10', $old);
        Asset::query()->whereKey($old->id)->update(['status' => 'sold']);
        $this->get(route('panel.vehicle_costs.index'))->assertOk()->assertDontSee('৭৭-৭৭৭৭');
        $this->get(route('panel.vehicle_costs.index', ['month' => '২০২৬-১১']))->assertOk()->assertSee('৭৭-৭৭৭৭')->assertSee('৳৪০০.০০');
        // A month to come is this month.
        $this->get(route('panel.vehicle_costs.index', ['month' => '2027-05']))->assertOk()->assertDontSee('৭৭-৭৭৭৭');
        $this->get(route('panel.vehicle_costs.vehicle', ['vehicle' => $old, 'span' => 3]))->assertOk()->assertSee('৳৪০০.০০');
        $this->get(route('panel.vehicle_costs.jobs.create', ['asset' => $old->id]))->assertOk()->assertSee('২৩৪৫');
    }

    public function test_a_business_with_no_vehicle_yet(): void
    {
        $this->owner();

        foreach (['index' => 'গাড়ি যোগ করুন', 'parts' => 'কোনো পার্টস লেখা নেই', 'jobs.create' => 'গাড়ি যোগ করুন'] as $page => $words) {
            $this->get(route('panel.vehicle_costs.'.$page))->assertOk()->assertSee($words);
        }
    }

    public function test_income_only_for_who_may_see_the_profit(): void
    {
        $this->due(500000);
        $this->spend('5180', 20000);
        $this->get(route('panel.vehicle_costs.index'))->assertOk()->assertSee('৳৫,০০০.০০')->assertSee('৳৪,৮০০.০০');
        $this->signInStaff($this->business, 'data_entry');

        foreach ([route('panel.vehicle_costs.index'), route('panel.vehicle_costs.vehicle', $this->cng)] as $page) {
            $this->get($page)->assertOk()->assertSee('৳২০০.০০')->assertDontSee('৳৫,০০০.০০')->assertDontSee('৳৪,৮০০.০০');
        }
    }

    public function test_print_and_excel(): void
    {
        $this->due(500000);
        $this->repair();
        $this->get(route('panel.vehicle_costs.index', ['export' => 'pdf']))->assertOk()->assertSee('৳৩,৯০০.০০')->assertSee('২৩৪৫');
        $csv = $this->get(route('panel.vehicle_costs.index', ['export' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString(',1100.00,0.00,0.00,0.00,0.00,1100.00,5000.00,3900.00', $csv);
        $csv = $this->get(route('panel.vehicle_costs.vehicle', ['vehicle' => $this->cng, 'export' => 'csv', 'span' => 12]))->assertOk()->getContent();
        $this->assertStringContainsString('ব্রেক প্যাড বদল', $csv);
        $this->assertStringContainsString('1100.00', $csv);
        $this->get(route('panel.vehicle_costs.index', ['export' => 'xlsx']))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('800.00', $this->get(route('panel.vehicle_costs.parts', ['export' => 'csv']))->assertOk()->getContent());
        $this->get(route('panel.reports.index'))->assertOk()->assertSee(route('panel.vehicle_costs.parts'), false);
    }

    public function test_what_is_let_off_without_a_vehicle_is_said(): void
    {
        $this->let(30000, false);
        $this->assertSame(30000, VehicleMoney::looseLetOffs($this->business, '2026-12-01', '2026-12-31'));
        $this->get(route('panel.vehicle_costs.index'))->assertOk()->assertSee('৳৩০০.০০ ছাড়ে');
    }

    public function test_every_page_in_english_with_no_missing_words(): void
    {
        $this->due(500000);
        $this->spend('5180', 20000);
        $this->repair(['done_on' => '2026-12-01', 'value' => 1000.0, 'bought' => [['name' => 'Brake pad', 'qty' => '2', 'amount_paisa' => 45000]]]);
        $job = $this->repair(['value' => 3000.0, 'pay' => 'due', 'party_id' => $this->party('Majid')->id, 'note' => 'ok', 'bought' => [['name' => 'brake pad', 'qty' => null, 'amount_paisa' => 45000]], 'stock' => [['item_id' => $this->item('Oil')->id, 'qty' => '2', 'stock_location_id' => $this->store()]]]);
        $this->vehicle($this->business, 'ঢাকা থ ১১-৯৯৯৯');
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        $r = fn (string $name, mixed $with = []) => $this->words($this->get(route('panel.vehicle_costs.'.$name, $with)));

        $r('index')->assertSee('brake pad 2 times in 19 days')->assertSee('Repairs and parts');
        $r('vehicle', ['vehicle' => $this->cng, 'span' => 3])->assertSee('Cost of one km');
        $r('parts', ['part' => 'brakepad'])->assertSee('When "brake pad" was put in');
        $r('jobs.create')->assertSee('Which vehicle was repaired');
        $r('jobs.create', ['asset' => $this->cng->id])->assertSee('Oil (8')->assertSee('Brake shoe');
        $r('jobs.show', $job)->assertSee('Still to pay')->assertSee('out of own stock');
        VehicleJobs::undo($job, 'Written for a wrong vehicle', (string) $this->user->id);
        $r('jobs.show', $job)->assertSee('Taken back on 22-12-2026');
        $this->words($this->get(route('panel.vehicles.show', $this->cng)))->assertSee('Cost of this month');
    }

    public function test_the_list_asks_the_database_the_same_number_of_times_for_many_vehicles(): void
    {
        $count = function (): int {
            DB::enableQueryLog();
            $this->get(route('panel.vehicle_costs.index'))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();
            DB::flushQueryLog();

            return $n;
        };
        $this->repair();
        $count();
        $one = $count();

        foreach (range(1, 8) as $n) {
            $this->repair(vehicle: $this->vehicle($this->business, 'ঢাকা থ ৩৩-১০০'.$n));
        }

        // The first page after an expense also looks at the budgets.
        $count();
        $this->assertSame($one, $count());
    }

    public function test_the_copy_of_the_business_and_the_words(): void
    {
        $this->repair();
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertSame([1, 2, ['form_key']], [$sets['vehicle_jobs']['query']->count(), $sets['vehicle_job_lines']['query']->count(), $sets['vehicle_jobs']['drop']]);
        $keys = fn (string $locale) => array_keys(Arr::dot(require app_path('Modules/VehicleCosts/lang/'.$locale.'/vehicle_costs.php')));
        $this->assertSame($keys('bn'), $keys('en'));
    }

    public function test_the_demo_rows_are_there_once(): void
    {
        VehicleCostDemoSeeder::fill($this->business);
        VehicleCostDemoSeeder::fill($this->business);
        $this->assertSame([2, -85000], [VehicleJob::query()->count(), $this->balance('2010')]);
        $this->get(route('panel.vehicle_costs.index'))->assertOk()->assertSee('৪০ দিনে ২ বার');
    }

    public function test_the_pages_are_closed_while_the_module_is_off(): void
    {
        DB::table('business_modules')->where('business_id', $this->business->id)->where('module', 'M37')->update(['enabled' => false]);
        $this->freshAccess();
        $this->openBusinessAs($this->user, $this->business);
        $this->assertNotSame(200, $this->get(route('panel.vehicle_costs.index'))->getStatusCode());
    }

    private function words(\Illuminate\Testing\TestResponse $page): \Illuminate\Testing\TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(vehicle_costs|vouchers|reports|vehicles)\.[a-z_]+/', preg_replace('/(name|href|action|id|for|src)="[^"]*"/', '', (string) $page->getContent()));

        return $page;
    }

    private function ownHeading(string $name): string
    {
        $like = Account::query()->where('code', '5290')->sole();
        (new Account)->forceFill(['code' => '5310', 'name_bn' => $name, 'name_en' => $name, 'is_system' => false] + collect($like->getAttributes())->except(['id', 'created_at', 'updated_at'])->all())->save();

        return '5310';
    }

    private function let(int $paisa, bool $vehicle = true): void
    {
        $account = SystemAccounts::ensure($this->business, '4960');
        Vouchers::create($this->business, 'daily_waiver', ['voucher_date' => '2026-12-11', 'party_id' => $this->party('করিম')->id, 'asset_id' => $vehicle ? $this->cng->id : null], [['line_kind' => 'account', 'account_id' => $account->id, 'amount_paisa' => $paisa]], (string) $this->user->id);
    }
}
