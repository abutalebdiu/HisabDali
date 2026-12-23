<?php

namespace App\Modules\FuelLogs\Tests;

use App\Modules\DataExports\Support\ExportSets;
use App\Modules\FuelLogs\Database\Seeders\FuelDemoSeeder;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Models\FuelTank;
use App\Modules\FuelLogs\Support\Fills;
use App\Modules\FuelLogs\Support\FuelSettings;
use App\Modules\FuelLogs\Support\Tanks;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\VehicleCosts\Support\VehicleMoney;
use App\Modules\Vouchers\Support\VoucherSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M40.02 The pages, who may open them, paper and Excel, the settings. Added by hand (batch 25). */
class FuelPagesTest extends TestCase
{
    use FuelSetup;
    use RefreshDatabase;

    private function words(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(fuel_logs|vouchers|reports|vehicles|vehicle_costs|asset_care)\.[a-z_]+/', preg_replace('/(name|href|action|id|for|src|aria-labelledby)="[^"]*"/', '', (string) $page->getContent()));

        return $page;
    }

    private function some(): FuelFill
    {
        $rahim = $this->driver($this->business);
        $this->duty($this->cng, $rahim);
        $this->fill('2026-12-01 09:00', 20, 10000, ['pump_name' => 'Meghna']);
        $this->fill('2026-12-05 09:00', 20, 10220, ['paid_by' => 'credit', 'pump_name' => 'Padma']);
        $this->fill('2026-12-08 09:00', 10, 10300, ['is_full' => false, 'paid_by' => 'road']);
        $this->fill('2026-12-10 09:00', 12, 10440, ['paid_by' => 'driver']);

        return $this->fill('2026-12-20 09:00', 20, 10560);
    }

    public function test_every_page_opens_without_anything_and_with_something(): void
    {
        foreach (['index', 'month', 'rounds', 'drivers', 'pumps', 'settings', 'create'] as $page) {
            $this->get(route('panel.fuel_logs.'.$page))->assertOk();
        }

        $this->get(route('panel.fuel_logs.vehicle', $this->cng))->assertOk()->assertSee('অন্তত ১০০ কিমির');
        $this->some();
        $this->get(route('panel.fuel_logs.index', ['period' => 'this_year']))->assertOk()->assertSee('৮২ লিটার')->assertSee('৳৮,২০০.০০')->assertSee('রহিম মিয়া')->assertSee('রাস্তার টাকা');
        $this->get(route('panel.fuel_logs.vehicle', $this->cng))->assertOk()->assertSee('১১ কিমি/লিটার')->assertSee('<polyline', false)->assertSee('এক কিমিতে তেল খরচ প্রায়');
        $this->get(route('panel.fuel_logs.month', ['month' => '২০২৬-১২']))->assertOk()->assertSee('হিসাব মেলানো বাকি');
        $this->get(route('panel.fuel_logs.index', ['kind' => 'cng']))->assertOk()->assertSee('এই সময়ে কিছু লেখা হয়নি');
        $this->get(route('panel.vehicles.show', $this->cng))->assertOk()->assertSee('এই মাসের তেল')->assertSee(route('panel.fuel_logs.vehicle', $this->cng), false);
        $this->get(route('panel.vehicle_costs.vehicle', $this->cng))->assertOk()->assertSee('এই মাসের তেল');
        $this->get(route('panel.asset_services.readings', ['asset' => $this->cng->id]))->assertOk()->assertSee('তেল ভরার সময়');
    }

    public function test_every_page_in_english_with_no_missing_words(): void
    {
        $last = $this->some();
        $this->diesel();
        $road = FuelFill::query()->where('paid_by', 'road')->sole();
        Tanks::save($this->cng, ['diesel' => ['size' => '15', 'expected' => '12']], (string) $this->user->id);
        $this->spend('5180', 100000, '2026-12-09');
        $this->user->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        $r = fn (string $name, mixed $with = []) => $this->words($this->get(route('panel.fuel_logs.'.$name, $with)));

        $r('index', ['period' => 'this_year'])->assertSee('entries to compare')->assertSee('The cost of 1 entry is not in the books yet (৳1,000.00)');
        $r('index', ['show' => 'unusual'])->assertSee('the tank holds 15 litres');
        $r('index', ['show' => 'open'])->assertSee('Road money');
        $r('vehicle', $this->cng)->assertSee('Should go')->assertSee('From one full tank to the next');
        $r('month')->assertSee('Still to settle');
        $r('rounds')->assertSee('Should go 12 km/litre')->assertSee('9 km/litre');
        $r('drivers')->assertSee('km/litre');
        $r('pumps')->assertSee('Owed now ৳2,000.00')->assertSee('Meghna');
        $r('settings')->assertSee('One notice a day');
        $r('create', ['asset' => $this->cng->id])->assertSee('Fuel out of your own stock')->assertSee('This cost is written already')->assertSee('Diesel ৳100.00');
        $r('show', $road)->assertSee('Where is the cost written');
        $r('show', $last)->assertSee('It went 6 km/litre this time and should go 12 km/litre');
        Fills::undo($last, 'Written for a wrong vehicle', (string) $this->user->id);
        $r('show', $last)->assertSee('Taken back on 22-12-2026');
        $this->vehicle($this->business, 'ঢাকা থ ১১-৯৯৯৯');
        $r('create')->assertSee('Which vehicle was filled');
        $this->words($this->get(route('panel.expenses.show', FuelFill::query()->where('paid_by', 'credit')->sole()->voucher_id)))->assertSee('In the fuel book: Diesel 20 litres');
    }

    public function test_paper_and_excel_carry_the_same_numbers(): void
    {
        $this->some();
        $year = ['period' => 'this_year'];
        $csv = fn (string $page, array $with = []) => (string) $this->get(route('panel.fuel_logs.'.$page, $with + ['export' => 'csv'] + $year))->assertOk()->getContent();
        $this->assertStringContainsString('8200.00', str_replace(',', '', $csv('index')));
        $this->assertStringContainsString('Meghna', $csv('pumps'));
        $this->assertStringContainsString('2345', $csv('vehicle', ['vehicle' => $this->cng]));
        $this->assertNotSame('', $csv('drivers'));
        $this->assertStringContainsString('2345', $csv('month'));
        $this->get(route('panel.fuel_logs.index', ['export' => 'pdf'] + $year))->assertOk()->assertSee('৳৮,২০০.০০');
        $this->get(route('panel.fuel_logs.month', ['export' => 'xlsx']))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get(route('panel.reports.index'))->assertOk()->assertSee(route('panel.fuel_logs.pumps'), false);
    }

    public function test_settings_and_tanks_in_bangla_digits(): void
    {
        $this->put(route('panel.fuel_logs.settings.save'), ['warn_percent' => '১৫', 'notice' => '0', 'notice_hour' => '১৯'])->assertSessionHasNoErrors();
        $this->assertSame(['warn_percent' => 15, 'notice' => 0, 'notice_hour' => 19], FuelSettings::of($this->business->fresh()));
        $this->put(route('panel.fuel_logs.settings.save'), ['warn_percent' => '1', 'notice' => '2', 'notice_hour' => '23'])->assertSessionHasErrors(['warn_percent', 'notice', 'notice_hour']);
        $this->put(route('panel.fuel_logs.tanks', $this->cng), ['tanks' => ['cng' => ['size' => '৯.৫', 'expected' => '২৫']]])->assertSessionHasNoErrors();
        $this->assertSame([9.5, 25.0], [FuelTank::query()->sole()->size, FuelTank::query()->sole()->expected]);
        $this->put(route('panel.fuel_logs.tanks', $this->cng), ['tanks' => ['cng' => ['size' => '0', 'expected' => 'x']]])->assertSessionHasErrors(['tanks.cng.size', 'tanks.cng.expected']);
        $this->put(route('panel.fuel_logs.tanks', $this->cng), ['tanks' => ['cng' => ['size' => '', 'expected' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(0, FuelTank::query()->count());
    }

    public function test_who_may_do_what(): void
    {
        $fill = $this->some();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.fuel_logs.index'))->assertOk();
        $this->post(route('panel.fuel_logs.store'), $this->fuelForm())->assertSessionHasNoErrors();
        $this->post(route('panel.fuel_logs.undo', $fill), ['reason' => 'ভুল গাড়িতে লেখা হয়েছে'])->assertForbidden();
        $this->post(route('panel.fuel_logs.checked', $fill))->assertForbidden();
        $this->get(route('panel.fuel_logs.settings'))->assertForbidden();
        // Another business sees nothing of it.
        ['user' => $other, 'business' => $theirs] = $this->signInOwner('transport');
        $mine = [$this->user, $this->business];
        [$this->user, $this->business] = [$other, $theirs];
        $this->modules($theirs);
        $this->get(route('panel.fuel_logs.show', $fill))->assertNotFound();
        $this->get(route('panel.fuel_logs.vehicle', $this->cng))->assertNotFound();
        $this->post(route('panel.fuel_logs.link', $fill), ['voucher_line_id' => (string) Str::uuid()])->assertNotFound();
        $this->get(route('panel.fuel_logs.index'))->assertOk()->assertDontSee('২৩৪৫');
        [$this->user, $this->business] = $mine;
    }

    public function test_the_pages_are_closed_and_the_boxes_gone_while_the_module_is_off(): void
    {
        DB::table('business_modules')->where('business_id', $this->business->id)->where('module', 'M40')->update(['enabled' => false]);
        $this->freshAccess();
        $this->openBusinessAs($this->user, $this->business);
        $this->assertNotSame(200, $this->get(route('panel.fuel_logs.index'))->getStatusCode());
        $this->get(route('panel.vehicles.show', $this->cng))->assertOk()->assertDontSee('এই মাসের তেল');
    }

    public function test_the_month_asks_the_database_the_same_number_of_times_for_many_vehicles(): void
    {
        $count = function (string $page): int {
            DB::enableQueryLog();
            $this->get(route('panel.fuel_logs.'.$page))->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();
            DB::flushQueryLog();

            return $n;
        };
        $this->some();
        $pages = ['index', 'month', 'rounds', 'drivers', 'pumps'];
        array_map($count, $pages);
        $one = array_map($count, $pages);

        foreach (range(1, 6) as $n) {
            $driver = $this->driver($this->business, 'চালক '.$n);
            $this->fill('2026-12-1'.$n.' 09:00', 20, 500, ['driver_id' => (string) $driver->id, 'pump_name' => 'পাম্প '.$n, 'paid_by' => 'credit'], $this->vehicle($this->business, 'ঢাকা থ ৩৩-১০০'.$n));
        }

        array_map($count, $pages);
        $this->assertSame($one, array_map($count, $pages));
    }

    public function test_a_chart_without_a_heading_for_fuel_still_says_fuel(): void
    {
        [$user, $shop] = $this->owner('retail');
        [$this->user, $this->business] = [$user, $shop];
        BusinessBooks::setUp($shop);
        $this->modules($shop);
        $van = $this->vehicle($shop, 'ঢাকা মেট্রো ন ১১-২২২২', 'van');
        $this->fill('2026-12-10 09:00', 20, 5000, [], $van);
        $this->assertSame([200000, 200000, 0], [$this->balance('5120', asset: $van->id), VehicleMoney::kinds($this->money($van))['fuel'], VehicleMoney::kinds($this->money($van))['other']]);
    }

    public function test_the_copy_of_the_business_the_words_and_the_type(): void
    {
        $this->some();
        Tanks::save($this->cng, ['diesel' => ['size' => '40', 'expected' => null]], (string) $this->user->id);
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertSame([5, 1, ['form_key']], [$sets['fuel_fills']['query']->count(), $sets['fuel_tanks']['query']->count(), $sets['fuel_fills']['drop']]);
        $keys = fn (string $locale) => array_keys(Arr::dot(require app_path('Modules/FuelLogs/lang/'.$locale.'/fuel_logs.php')));
        $this->assertSame($keys('bn'), $keys('en'));
        $this->assertTrue(class_exists((string) VoucherSettings::typeClass('vehicle_fuel')));
    }

    public function test_the_demo_rows_are_there_once(): void
    {
        $this->vehicle($this->business, 'ঢাকা মেট্রো-ঠ ১১-০০০১', 'pickup');
        FuelDemoSeeder::fill($this->business);
        FuelDemoSeeder::fill($this->business);
        $this->assertSame([10, -280000], [FuelFill::query()->count(), $this->balance('2010')]);
        $this->get(route('panel.fuel_logs.index', ['show' => 'unusual']))->assertOk()->assertSee('কম');
    }
}
