<?php

namespace App\Modules\ChargingGarage\Tests;

use App\Models\AuditLog;
use App\Modules\ChargingGarage\Database\Seeders\ChargingDemoSeeder;
use App\Modules\ChargingGarage\Models\ChargingBill;
use App\Modules\ChargingGarage\Models\ChargingLog;
use App\Modules\ChargingGarage\Models\ChargingRate;
use App\Modules\ChargingGarage\Models\ChargingVehicle;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\ChargingGarage\Support\MonthBills;
use App\Modules\ChargingGarage\Support\Rates;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M40.04 The pages, vehicles and customers, prices, who may do what, paper and Excel. Added by hand (batch 26). */
class GaragePagesTest extends TestCase
{
    use ChargingSetup;
    use RefreshDatabase;

    private const PAGES = ['index', 'create', 'bills', 'dues', 'vehicles.index', 'vehicles.create', 'logs', 'month', 'power', 'rates', 'settings'];

    /** No page shows a key instead of words. */
    private function words(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/(charging|charging_vehicles|vouchers|reports|vehicles|ui)\.[a-z_]+/', preg_replace('/(name|href|action|id|for|src|aria-labelledby)="[^"]*"/', '', (string) $page->getContent()));

        return $page;
    }

    /** @return array{0: ChargingLog, 1: ChargingBill, 2: ChargingVehicle} */
    private function some(): array
    {
        $this->prices();
        $red = $this->garageVehicle('Red bike', 'charge', 'Karim', ['mobile' => '+8801711223344']);
        $log = $this->write($red, ['paid' => 5000, 'units' => 9500, 'time_in' => '19:30', 'time_out' => '06:15', 'note' => 'new battery']);
        $this->write($this->garageVehicle('Yellow auto', 'unit', 'Babul', ['kind' => 'auto']), ['before' => 100000, 'after' => 109000, 'paid_by' => 'credit']);
        $this->write($this->garageVehicle('Black', 'charge', 'Hasan'), ['state' => 'absent']);
        $this->write(null, ['name' => 'Stranger', 'kind' => 'other', 'amount' => 10000, 'reason' => 'half a night']);
        $this->write($this->ownVehicle(), ['units' => 4000]);
        $this->write($white = $this->garageVehicle('White', 'month', 'Matin'));
        $this->garageVehicle('Green', 'charge', 'Sohel');
        $this->garageVehicle('Blue auto', 'unit', 'Jalil');
        $made = MonthBills::many($this->business, '2026-12', '2026-12-22', [(string) $white->id => ['price' => null, 'less' => 20000, 'reason' => 'two days away']], false, null, (string) $this->user->id);
        $this->garageVehicle('Grey', 'month', 'Rafiq');

        return [$log, $made['made'][0], $red];
    }

    public function test_every_page_opens_empty_and_filled_in_both_languages(): void
    {
        foreach (self::PAGES as $page) {
            $this->get(route('panel.charging.'.$page))->assertOk();
        }

        [$log, $bill, $red] = $this->some();
        ChargingSettings::save($this->business, ['meter_id' => null]);
        $urls = [...array_map(fn (string $p) => route('panel.charging.'.$p), self::PAGES), route('panel.charging.vehicles.create', ['whose' => 'own']), route('panel.charging.vehicles.show', $red), route('panel.charging.vehicles.edit', $red), route('panel.charging.logs.show', $log), route('panel.charging.logs.edit', $log),
            route('panel.charging.logs.receipt', $log), route('panel.charging.bills.show', $bill), route('panel.charging.bills.receipt', $bill), route('panel.charging.create', ['vehicle' => $red->id]), route('panel.vouchers.show', $log->voucher_id)];

        $title = ['en' => 'Charging garage', 'bn' => 'চার্জিং গ্যারেজ'];

        foreach (['en', 'bn'] as $language) {
            $this->user->forceFill(['locale' => $language])->save();
            $this->withSession(['locale' => $language]);
            app()->setLocale($language);

            $this->get(route('panel.charging.index'))->assertSee($title[$language]);

            foreach ($urls as $url) {
                $page = $this->words($this->get($url));
                // The whole number of a customer stands on none of these pages.
                $page->assertDontSee('01711223344')->assertDontSee('০১৭১১২২৩৩৪৪');
            }
        }

        $this->get(route('panel.charging.logs.show', $log))->assertSee('Red bike')->assertSee('৯.৫ ইউনিট')->assertSee('১৯:৩০ থেকে ০৬:১৫')->assertSee('পেয়েছি ৳৫০.০০, বাকি ৳৭০.০০');
        $this->get(route('panel.charging.logs.receipt', [$log, 'paper' => 'a4']))->assertSee('Karim')->assertSee('৳১২০.০০')->assertSee('৳৭০.০০');
        $this->get(route('panel.charging.index'))->assertSee('গ্যাস বের হতে পারে');
    }

    public function test_every_word_is_there_in_both_languages(): void
    {
        foreach (['charging', 'charging_vehicles'] as $file) {
            $keys = fn (string $locale) => array_keys(Arr::dot(require app_path('Modules/ChargingGarage/lang/'.$locale.'/'.$file.'.php')));
            $this->assertSame($keys('bn'), $keys('en'));
            $this->assertStringNotContainsString('—', (string) file_get_contents(app_path('Modules/ChargingGarage/lang/bn/'.$file.'.php')));
        }
    }

    public function test_a_vehicle_with_its_customer(): void
    {
        $form = ['whose' => 'customer', 'name' => 'লাল ইজিবাইক', 'kind' => 'easybike', 'bill_by' => 'charge', 'regular' => '1', 'customer_name' => 'করিম মিয়া', 'mobile' => '০১৭১১২২৩৩৪৪', 'batteries' => '৪'];
        $this->post(route('panel.charging.vehicles.store'), $form)->assertSessionHasNoErrors();
        $vehicle = ChargingVehicle::query()->with('party')->sole();
        $this->assertSame([4, '+8801711223344', true, true], [$vehicle->batteries, $vehicle->party->mobile, $vehicle->regular, $vehicle->party->roles()->where('role_key', 'customer')->exists()]);
        // The same vehicle twice; the same mobile under another name is asked about once.
        $this->post(route('panel.charging.vehicles.store'), $form)->assertSessionHasErrors('name');
        $other = ['name' => 'নীল', 'customer_name' => 'রহিম'] + $form;
        $this->post(route('panel.charging.vehicles.store'), $other)->assertSessionHasErrors('same_person');
        $this->post(route('panel.charging.vehicles.store'), ['same_person' => '1'] + $other)->assertSessionHasNoErrors();
        $this->assertSame([2, 1], [ChargingVehicle::query()->count(), Party::query()->count()]);
        // A picked customer, and a new one without a number.
        $this->post(route('panel.charging.vehicles.store'), ['name' => 'সবুজ', 'party_id' => (string) $vehicle->party_id, 'customer_name' => '', 'mobile' => ''] + $form)->assertSessionHasNoErrors();
        $this->post(route('panel.charging.vehicles.store'), ['name' => 'কালো', 'customer_name' => 'হাসান', 'mobile' => ''] + $form)->assertSessionHasNoErrors();
        $this->post(route('panel.charging.vehicles.store'), ['name' => 'সাদা', 'customer_name' => '', 'mobile' => ''] + $form)->assertSessionHasErrors('customer_name');
        $this->assertSame(2, Party::query()->count());
        $this->get(route('panel.charging.vehicles.index', ['q' => 'হাসান']))->assertOk()->assertSee('কালো')->assertDontSee('লাল ইজিবাইক');
        $this->assertSame(0, AuditLog::query()->where('summary', 'like', '%1711223344%')->count());

        // Once something is written its customer stays.
        $this->prices();
        $this->write($vehicle);
        $this->get(route('panel.charging.vehicles.edit', $vehicle))->assertOk()->assertDontSee('name="customer_name"', false);
        $this->put(route('panel.charging.vehicles.update', $vehicle), ['name' => 'লাল বাইক', 'kind' => 'auto', 'bill_by' => 'month', 'customer_name' => 'অন্য কেউ'])->assertSessionHasNoErrors();
        $this->assertSame(['লাল বাইক', 'month', false, (string) $vehicle->party_id], [$vehicle->refresh()->name, $vehicle->bill_by, $vehicle->regular, (string) $vehicle->party_id]);
    }

    public function test_an_own_vehicle_and_one_that_does_not_come_any_more(): void
    {
        $asset = $this->vehicle($this->business, 'ঢাকা থ ৯৯-০০০১', 'easybike');
        $form = ['whose' => 'own', 'asset_id' => (string) $asset->id, 'kind' => 'easybike', 'regular' => '1'];
        $this->post(route('panel.charging.vehicles.store'), $form)->assertSessionHasNoErrors();
        $own = ChargingVehicle::query()->sole();
        $this->assertStringContainsString('৯৯-০০০১', $own->name);
        $this->post(route('panel.charging.vehicles.store'), $form)->assertSessionHasErrors('asset_id');
        $this->post(route('panel.charging.vehicles.store'), ['asset_id' => (string) Str::uuid()] + $form)->assertSessionHasErrors('asset_id');

        $this->post(route('panel.charging.vehicles.leave', $own), ['here' => 0])->assertSessionHasNoErrors();
        $this->get(route('panel.charging.index'))->assertOk()->assertDontSee($own->name);
        $this->post(route('panel.charging.logs.store'), $this->logForm($own))->assertSessionHasErrors('state');
        $this->get(route('panel.charging.vehicles.index', ['gone' => 1]))->assertOk()->assertSee($own->name);
        $this->post(route('panel.charging.vehicles.leave', $own), ['here' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($own->fresh()->isActive());
    }

    public function test_prices_in_bangla_digits(): void
    {
        $red = $this->garageVehicle();
        $form = ['what' => 'charge', 'kind' => '', 'charging_vehicle_id' => '', 'price' => '১২০.৫', 'from_on' => '২০২৬-১২-০১'];
        $this->post(route('panel.charging.rates.save'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.charging.rates.save'), ['price' => '১৩০'] + $form)->assertSessionHasNoErrors();
        $this->post(route('panel.charging.rates.save'), ['charging_vehicle_id' => $red->id, 'price' => '100', 'from_on' => '2027-01-01'] + $form)->assertSessionHasNoErrors();
        $this->assertSame([2, 13000], [ChargingRate::query()->count(), Rates::pick(Rates::book($this->business, self::NIGHT), 'charge', 'auto')]);
        $this->get(route('panel.charging.rates'))->assertOk()->assertSee('৳১৩০.০০')->assertSee('পরে শুরু হবে')->assertDontSee('৳১২০.৫০');
        $this->post(route('panel.charging.rates.save'), ['price' => ''] + $form)->assertSessionHasErrors('price');
        $this->post(route('panel.charging.rates.save'), ['price' => '0'] + $form)->assertSessionHasErrors('price');
        $this->post(route('panel.charging.rates.save'), ['charging_vehicle_id' => (string) Str::uuid()] + $form)->assertSessionHasErrors('charging_vehicle_id');
        $this->post(route('panel.charging.rates.save'), ['stop' => '1', 'price' => '', 'from_on' => self::NIGHT] + $form)->assertSessionHasNoErrors();
        $this->assertNull(Rates::pick(Rates::book($this->business, self::NIGHT), 'charge', 'auto'));
    }

    public function test_the_rules(): void
    {
        $form = ['turn_hour' => '১১', 'back_days' => '১৫', 'paper' => 'a5', 'meter_id' => '', 'notice_day' => '৭'];
        $this->put(route('panel.charging.settings.save'), $form)->assertSessionHasNoErrors();
        $this->assertSame(['back_days' => 15, 'turn_hour' => 11, 'meter_id' => null, 'paper' => 'a5', 'notice' => 0, 'notice_day' => 7], ChargingSettings::of($this->business->fresh()));
        $this->put(route('panel.charging.settings.save'), ['turn_hour' => '24', 'back_days' => '99', 'paper' => 'x', 'meter_id' => (string) Str::uuid(), 'notice_day' => '31'])->assertSessionHasErrors(['turn_hour', 'back_days', 'paper', 'meter_id', 'notice_day']);
    }

    public function test_who_may_do_what_and_nobody_sees_another_garage(): void
    {
        [$log, $bill, $red] = $this->some();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.charging.index'))->assertOk();
        $green = ChargingVehicle::query()->where('name', 'Green')->sole();
        $this->post(route('panel.charging.store'), ['night' => self::NIGHT, 'do' => $green->id.':now'])->assertSessionHasNoErrors();
        $this->get(route('panel.charging.logs.edit', $log))->assertForbidden();
        $this->put(route('panel.charging.logs.update', $log), $this->logForm(null, ['why' => $this->reason()]))->assertForbidden();
        $this->post(route('panel.charging.logs.undo', $log), ['reason' => $this->reason()])->assertForbidden();
        $this->post(route('panel.charging.bills.undo', $bill), ['reason' => $this->reason()])->assertForbidden();
        // Without money in it, the one who writes may correct it.
        $absent = ChargingLog::query()->where('state', 'absent')->sole();
        $this->put(route('panel.charging.logs.update', $absent), $this->logForm(null, ['why' => $this->reason()]))->assertSessionHasNoErrors();

        foreach (['rates', 'settings', 'power', 'vehicles.create'] as $page) {
            $this->get(route('panel.charging.'.$page))->assertForbidden();
        }

        $this->signInStaff($this->business, 'viewer');
        $this->post(route('panel.charging.store'), ['night' => self::NIGHT, 'do' => $green->id.':now'])->assertForbidden();

        ['user' => $other, 'business' => $theirs] = $this->signInOwner('transport');
        [$this->user, $this->business] = [$other, $theirs];
        $this->garageOn($theirs);

        foreach ([['logs.show', $log], ['logs.receipt', $log], ['logs.edit', $log], ['bills.show', $bill], ['bills.receipt', $bill], ['vehicles.show', $red], ['vehicles.edit', $red]] as [$page, $row]) {
            $this->get(route('panel.charging.'.$page, $row))->assertNotFound();
        }

        $this->post(route('panel.charging.logs.undo', $log), ['reason' => $this->reason()])->assertNotFound();
        $this->post(route('panel.charging.logs.store'), $this->logForm($red))->assertNotFound();
        // A vehicle of somebody else on the list is passed over.
        $this->post(route('panel.charging.store'), ['night' => self::NIGHT, 'do' => $red->id.':absent']);
        $this->assertSame(0, ChargingLog::query()->count());
        $this->get(route('panel.charging.index'))->assertOk()->assertDontSee('Red bike');
    }

    public function test_closed_while_the_module_is_off(): void
    {
        DB::table('business_modules')->where('business_id', $this->business->id)->where('module', 'M40')->update(['enabled' => false]);
        $this->freshAccess();
        $this->openBusinessAs($this->user, $this->business);
        $this->assertNotSame(200, $this->get(route('panel.charging.index'))->getStatusCode());
    }

    public function test_paper_excel_and_the_copy_of_the_business(): void
    {
        $this->some();
        $this->assertStringContainsString('Red bike', (string) $this->get(route('panel.charging.logs', ['export' => 'csv']))->assertOk()->getContent());
        $this->assertStringContainsString('Karim', (string) $this->get(route('panel.charging.month', ['export' => 'csv']))->assertOk()->getContent());
        $this->assertStringContainsString('Karim', (string) $this->get(route('panel.charging.dues', ['export' => 'csv']))->assertOk()->getContent());
        $this->get(route('panel.charging.power', ['export' => 'pdf']))->assertOk()->assertSee('ডিসেম্বর ২০২৬');
        $this->get(route('panel.charging.month', ['export' => 'xlsx']))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $sets = collect(ExportSets::business($this->business)['sets'])->keyBy('key');
        $this->assertSame([8, 6, 1, ['form_key']], [$sets['charging_vehicles']['query']->count(), $sets['charging_logs']['query']->count(), $sets['charging_bills']['query']->count(), $sets['charging_logs']['drop']]);
        $this->assertTrue($sets->has('charging_rates') && $sets->has('charging_power_bills'));
    }

    public function test_the_demo_rows_are_there_once(): void
    {
        $this->vehicle($this->business, null, 'easybike', ['name' => 'নীল ইজিবাইক ২']);
        ChargingDemoSeeder::fill($this->business);
        ChargingDemoSeeder::fill($this->business);
        $this->assertSame([5, 25], [ChargingVehicle::query()->count(), ChargingLog::query()->count()]);
        $this->get(route('panel.charging.index', ['night' => '2026-12-21']))->assertOk()->assertSee('নমুনা');
    }
}
