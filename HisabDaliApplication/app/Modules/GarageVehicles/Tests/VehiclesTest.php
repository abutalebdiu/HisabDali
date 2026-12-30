<?php

namespace App\Modules\GarageVehicles\Tests;

use App\Modules\GarageBills\Tests\BillSetup;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageVehicles\Support\GarageVehicleException;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorMeasures\Support\TailorException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M84.01 Vehicles of customers: one number however it is written, search, the owner by day, the meter. Added by hand (batch 47). */
class VehiclesTest extends TestCase
{
    use BillSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGarage();
    }

    private function vehicle(array $more = []): GarageVehicle
    {
        return Vehicles::write($this->garage, $more + ['reg_no' => 'ঢাকা মেট্রো-ল ১২-৩৪৫৬', 'kind' => 'motorcycle', 'model' => 'নমুনা ১৫০', 'owner_name' => 'রহিম উদ্দিন', 'mobile' => '+8801711556601'], $this->by);
    }

    /** @param \Closure(): mixed $do */
    private function refused(string $reason, \Closure $do): GarageVehicleException
    {
        try {
            $do();
        } catch (GarageVehicleException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('garage_vehicles.', $e->userMessage());

            return $e;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_one_number_is_one_vehicle_however_it_is_written(): void
    {
        $first = $this->vehicle();
        $e = $this->refused('reg_there', fn () => $this->vehicle(['reg_no' => 'Dhaka Metro LA-12 3456', 'owner_name' => 'অন্য কেউ', 'mobile' => null]));
        $this->assertTrue($e->there?->is($first));
        $this->assertSame('ঢাকা মেট্রো-ল ১২-৩৪৫৬', $first->label());
        $this->assertSame(0, Party::query()->where('name', 'অন্য কেউ')->count(), 'nobody is written for a vehicle that is refused');

        $this->refused('reg_or_name', fn () => $this->vehicle(['reg_no' => null]));
        $this->refused('reg_no', fn () => $this->vehicle(['reg_no' => 'ঢাকা মেট্রো']));
        $this->refused('driver_number', fn () => $this->vehicle(['reg_no' => 'ঢাকা মেট্রো-ল ১২-৯৯৯৯', 'driver' => 'কামাল ০১৭১১-৫৫৬৬০২']));

        // Two without a number are two vehicles.
        $a = $this->vehicle(['reg_no' => null, 'name' => 'সাদা পিকআপ', 'kind' => 'pickup']);
        $b = $this->vehicle(['reg_no' => null, 'name' => 'সাদা পিকআপ', 'kind' => 'pickup']);
        $this->assertFalse($a->is($b));
        $this->assertSame((string) $first->party_id, (string) $a->party_id, 'the same mobile is the same customer');
    }

    public function test_the_search_takes_any_part_in_bangla_and_english(): void
    {
        $v = $this->vehicle();
        $this->vehicle(['reg_no' => 'চট্ট মেট্রো-ত ১১-৭৮৯০', 'kind' => 'truck', 'model' => 'নমুনা ট্রাক', 'owner_name' => 'করিম মিয়া', 'mobile' => '+8801811556602']);

        foreach (['৩৪৫৬', '3456', '12-3456', 'ঢাকা মেট্রো ল', 'রহিম', '01711556601', '০১৭১১৫৫৬৬০১', 'নমুনা ১৫০'] as $words) {
            $this->assertSame([(string) $v->getKey()], Vehicles::search($this->garage, $words)->map(fn ($x) => (string) $x->getKey())->all(), $words);
        }

        $this->assertCount(2, Vehicles::search($this->garage, 'নমুনা'));
        $this->assertCount(0, Vehicles::search($this->garage, '%'));
    }

    public function test_the_meter_goes_up_or_somebody_says_why_not(): void
    {
        $v = $this->vehicle(['km' => 10000]);
        $this->assertSame(10000, Vehicles::lastKm($v));
        $this->assertNull(Vehicles::perDay($v));
        $this->clock('2027-01-05 10:00');
        Vehicles::read($v, '2027-01-05', 10300, $this->by);
        $this->assertNull(Vehicles::perDay($v), 'ten days say too little');
        $this->clock('2027-01-15 10:00');
        Vehicles::read($v, '2027-01-15', 10500, $this->by);
        $this->assertSame(25.0, Vehicles::perDay($v), '500 km in 20 days');

        $this->refused('km_less', fn () => Vehicles::read($v, '2027-01-15', 200, $this->by));
        $odd = Vehicles::read($v, '2027-01-15', 200, $this->by, true);
        $this->assertTrue($odd->odd);
        $this->assertSame(200, Vehicles::lastKm($v));
        $this->assertNull(Vehicles::perDay($v), 'with another meter it starts anew');
        $this->clock('2027-02-04 10:00');
        Vehicles::read($v, '2027-02-04', 800, $this->by);
        $this->assertSame(30.0, Vehicles::perDay($v), '600 km in 20 days');
    }

    public function test_a_new_owner_does_not_see_the_one_before(): void
    {
        $job = $this->readyJob(['reg_no' => 'ঢাকা মেট্রো-ল ১২-৩৪৫৬', 'owner_name' => 'রহিম উদ্দিন', 'mobile' => '+8801711556601']);
        $this->bill($job, ['deliver' => true]);
        $v = $job->vehicle;
        $this->clock('2027-01-10 10:00');
        $this->refused('same_owner', fn () => Vehicles::changeOwner($v, ['owner_name' => 'রহিম উদ্দিন', 'mobile' => '+8801711556601'], null, $this->by));
        $this->refused('owner_day', fn () => Vehicles::changeOwner($v, ['owner_name' => 'সেলিম রেজা', 'mobile' => '+8801911556603'], '2027-01-11', $this->by));

        $this->post(route('panel.garage_vehicles.owner', $v), ['owner_name' => 'সেলিম রেজা', 'mobile' => '০১৯১১৫৫৬৬০৩', 'owner_from' => '2027-01-08'])->assertRedirect(route('panel.garage_vehicles.show', $v))->assertSessionHasNoErrors();
        $v->refresh();
        $this->assertSame('সেলিম রেজা', $v->party->name);
        $this->assertSame('রহিম উদ্দিন', $job->refresh()->party->name, 'the job keeps its customer');
        $this->assertSame([['2026-12-26', '2027-01-08'], ['2027-01-08', null]], $v->owners->map(fn ($o) => [$o->from_on->toDateString(), $o->until_on?->toDateString()])->all());

        $paper = $this->get(route('panel.garage_vehicles.history', $v))->assertOk()->assertSee('ব্রেক ঠিক করা')->assertSee('১,০০০');
        $paper->assertDontSee('রহিম')->assertDontSee('1711556601');
        $this->get(route('panel.garage_vehicles.history', ['garageVehicle' => $v, 'export' => 'xlsx']))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get(route('panel.garage_vehicles.show', $v))->assertOk()->assertSee(__('garage_vehicles.show.before_owner'))->assertDontSee('1711556601');
    }

    public function test_the_form_with_bangla_digits_and_a_customer_of_the_same_name(): void
    {
        $this->post(route('panel.garage_vehicles.store'), ['reg_no' => 'ঢাকা মেট্রো-গ ২১-১১১১', 'kind' => 'car', 'year' => '২০১৮', 'km' => '৪৫,০০০', 'owner_name' => 'রহিম উদ্দিন', 'mobile' => '০১৭১১৫৫৬৬০১'])->assertSessionHasNoErrors();
        $v = Vehicles::byNumber($this->garage, 'Dhaka Metro GA 21-1111');
        $this->assertSame([2018, 45000, '+8801711556601'], [$v->year, Vehicles::lastKm($v), $v->party->mobile]);

        // The number is there: the form shows the way to it.
        $this->from(route('panel.garage_vehicles.create'))->followingRedirects()->post(route('panel.garage_vehicles.store'), ['reg_no' => 'ঢাকা মেট্রো গ-২১ ১১১১', 'kind' => 'car', 'owner_name' => 'করিম'])->assertOk()->assertSee(route('panel.garage_vehicles.show', $v), false);
        // The name without a mobile: those of this name are there to pick from.
        $this->from(route('panel.garage_vehicles.create'))->followingRedirects()->post(route('panel.garage_vehicles.store'), ['name' => 'লাল গাড়ি', 'kind' => 'car', 'owner_name' => 'রহিম উদ্দিন'])->assertOk()->assertSee('value="'.$v->party_id.'"', false);
        $this->post(route('panel.garage_vehicles.store'), ['name' => 'লাল গাড়ি', 'kind' => 'car', 'party_id' => (string) $v->party_id])->assertSessionHasNoErrors();
        $this->assertSame(2, GarageVehicle::query()->where('party_id', $v->party_id)->count());

        $this->put(route('panel.garage_vehicles.update', $v), ['reg_no' => 'ঢাকা মেট্রো-গ ২১-১১১১', 'kind' => 'car', 'model' => 'নমুনা কার', 'state' => 'away'])->assertSessionHasNoErrors();
        $this->assertSame(['নমুনা কার', 'away'], [$v->refresh()->model, $v->state]);
        $this->post(route('panel.garage_vehicles.reading', $v), ['km' => '৪০০'])->assertSessionHasErrors('km_ok');
        $this->post(route('panel.garage_vehicles.reading', $v), ['km' => '৪০০', 'km_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(400, Vehicles::lastKm($v));
    }

    public function test_the_same_person_is_asked_about(): void
    {
        $this->vehicle();

        try {
            $this->vehicle(['reg_no' => 'ঢাকা মেট্রো-ল ১৩-০০০১', 'owner_name' => 'অন্য নাম']);
            $this->fail('A number of somebody else is not taken without a question.');
        } catch (TailorException $e) {
            $this->assertSame('same_person', $e->field);
        }

        $this->assertNull(Vehicles::byNumber($this->garage, 'ঢাকা মেট্রো-ল ১৩-০০০১'));
    }

    public function test_another_garage_and_somebody_without_the_right_see_nothing(): void
    {
        $v = $this->vehicle();
        $this->signInOwner('garage');
        $this->get(route('panel.garage_vehicles.show', $v))->assertNotFound();
        $this->post(route('panel.garage_vehicles.reading', $v), ['km' => 1])->assertNotFound();
    }
}
