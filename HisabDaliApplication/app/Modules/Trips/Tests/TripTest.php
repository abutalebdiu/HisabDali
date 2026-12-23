<?php

namespace App\Modules\Trips\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Operations\Support\OperationCodes;
use App\Modules\Operations\Support\Operations;
use App\Modules\Parties\Models\Party;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Models\TripLoad;
use App\Modules\Trips\Support\TripList;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

/** M39.04 Writing a trip and its loads, and its way from planned to finished. Added by hand (batch 24). */
class TripTest extends TestCase
{
    use RefreshDatabase, TripTestSetup;

    public function test_one_form_writes_the_trip_its_load_the_road_money_and_that_it_left(): void
    {
        $this->ready();
        $form = $this->tripForm(['odometer_out' => '৪৫,২০০.৫', 'helper' => 'সুমন', 'started' => '1', 'road_amount' => '৫,০০০', 'road_account_id' => $this->account('1010'), 'road_key' => '0a4dbb8a-9d6c-4c21-8a93-0c7a5a1e0001',
            'load' => ['name' => 'করিম ট্রেডার্স', 'mobile' => '০১৭১১-২২৩৩৪৪', 'goods' => 'চাল', 'rate' => '১,২০০.৫০', 'rate_unit' => 'ton', 'weight_loaded' => '১২.৩৪৫', 'weight_unit' => 'ton', 'weigh_by' => 'loaded']]);
        $this->post(route('panel.trips.store'), $form)->assertSessionHasNoErrors();
        // The button pressed twice.
        $this->post(route('panel.trips.store'), $form)->assertSessionHasNoErrors();

        $trip = Trip::query()->with(['operation', 'loads.party'])->sole();
        $load = $trip->loads->sole();
        $this->assertSame(['active', 'active', Operation::TRIP, 45200.5, 'সুমন', self::DAY], [$trip->state, $trip->operation->status, $trip->operation->operation_type, $trip->odometer_out, $trip->helper, $trip->from_on->toDateString()]);
        $this->assertStringStartsWith('TP-', $trip->code());
        $this->assertSame(['+8801711223344', ['customer'], '12.345', 120050, $trip->code().'-1', 'ঢাকা', 'চট্টগ্রাম'], [$load->party->mobile, $load->party->roleKeys(), $load->weight_loaded, $load->rate_paisa, $load->challan_no, $load->from_place, $load->to_place]);
        $this->assertSame(['trip', 45200.5], [AssetReading::query()->sole()->source, (float) AssetReading::query()->sole()->value]);
        $this->assertSame([500000, -500000, 0], [$this->book('1130', null, (string) $this->driver->party_id), $this->book('1010'), $this->money($trip)['cost']], 'money for the road is no cost yet');
        $this->get(route('panel.trips.show', $trip))->assertOk()->assertSee('৳১৪,৮২০.১৭')->assertSee('করিম ট্রেডার্স')->assertDontSee('1711223344')->assertDontSee('১৭১১২২৩৩৪৪');
        // The number of a customer is in no log.
        $this->assertStringNotContainsString('1711223344', json_encode(AuditLog::query()->withoutGlobalScopes()->get()->toArray(), JSON_UNESCAPED_UNICODE));

        // The same mobile again is the same customer.
        $this->addLoad($trip, ['name' => 'অন্য নাম', 'mobile' => '01711223344']);
        $this->assertSame(1, Party::query()->whereHas('roles', fn ($q) => $q->where('role_key', 'customer'))->count());
    }

    public function test_what_a_trip_refuses(): void
    {
        $this->ready();
        $other = $this->signInOwner('transport');
        $foreign = $other['business'];
        $this->asOwner();
        foreach ([['asset_id' => ''], ['route_from' => ''], ['route_to' => ''], ['from_on' => 'x'], ['kind' => 'boat'], ['odometer_out' => 'কখগ']] as $bad) {
            $this->post(route('panel.trips.store'), $this->tripForm($bad))->assertSessionHasErrors(array_key_first($bad));
        }
        $this->post(route('panel.trips.store'), $this->tripForm(['to_on' => '2026-12-20']))->assertSessionHasErrors('to_on');
        $this->post(route('panel.trips.store'), $this->tripForm(['from_on' => '2026-12-25', 'started' => '1']))->assertSessionHasErrors('from_on');
        $this->post(route('panel.trips.store'), $this->tripForm(['from_on' => '2031-12-25']))->assertSessionHasErrors('from_on');
        $this->post(route('panel.trips.store'), $this->tripForm(['load' => ['name' => 'করিম', 'rate' => '1000', 'rate_unit' => 'ton', 'weigh_by' => 'loaded']]))->assertSessionHasErrors('weight_loaded');
        $this->post(route('panel.trips.store'), $this->tripForm(['load' => ['rate' => '1000', 'rate_unit' => 'trip']]))->assertSessionHasErrors('party_id');
        $this->post(route('panel.trips.store'), $this->tripForm(['load' => ['name' => 'করিম', 'goods' => 'চাল']]))->assertSessionHasErrors('load.rate');
        // Money for the road without anybody to give it to.
        $this->post(route('panel.trips.store'), $this->tripForm(['driver_id' => '', 'road_amount' => '500', 'road_account_id' => $this->account('1010'), 'road_key' => '0a4dbb8a-9d6c-4c21-8a93-0c7a5a1e0001']))->assertSessionHasErrors('road_amount');
        $this->assertSame([0, 0, 0], [Trip::query()->count(), Operation::query()->withTrashed()->count(), AssetReading::query()->count()], 'nothing is left of what was refused');

        // A vehicle, driver or customer of another business is not found.
        $this->openBusinessAs($other['user'], $foreign);
        $theirs = Vehicles::save($foreign, null, ['name' => 'X', 'ownership' => 'own', 'vehicle_kind' => 'truck', 'reg_no' => 'ঢাকা মেট্রো-ট ২২-২২২২']);
        $this->asOwner();
        $this->post(route('panel.trips.store'), $this->tripForm(['asset_id' => (string) $theirs->getKey()]))->assertSessionHasErrors('asset_id');

        $trip = $this->trip();
        $this->actingAs($other['user'])->withSession([CurrentBusiness::SESSION_KEY => $foreign->getKey()]);
        BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $foreign->getKey(), 'module' => 'M39'], ['enabled' => true]);
        $this->freshAccess();
        $this->get(route('panel.trips.show', $trip))->assertNotFound();
        $this->post(route('panel.trips.start', $trip), ['day' => self::DAY])->assertNotFound();
    }

    public function test_the_driver_on_duty_is_taken_when_none_is_named(): void
    {
        $this->ready();
        Duties::give($this->business, ['asset_id' => (string) $this->truck->getKey(), 'driver_id' => (string) $this->driver->getKey(), 'shift' => 'full', 'from_on' => '2026-12-01'], (string) $this->user->getKey());
        $this->assertSame((string) $this->driver->getKey(), (string) $this->trip(['driver_id' => ''])->driver_id);
    }

    public function test_from_planned_to_finished_and_back(): void
    {
        $this->ready();
        $trip = $this->trip(['from_on' => '2026-12-24', 'to_on' => '2026-12-26']);
        $this->assertSame('planned', $trip->state);
        // Changed before it went: the plan of the operation follows.
        $this->put(route('panel.trips.update', $trip), $this->tripForm(['route_to' => 'সিলেট', 'from_on' => '2026-12-22', 'to_on' => '2026-12-26', 'odometer_out' => '1000']))->assertSessionHasNoErrors();
        $trip->refresh()->load('operation');
        $this->assertSame(['সিলেট', 'ঢাকা|সিলেট', '2026-12-22', '2026-12-22', 1000.0], [$trip->route_to, $trip->route_key, $trip->from_on->toDateString(), $trip->operation->starts_on->toDateString(), $trip->odometer_out]);
        $this->assertStringContainsString('সিলেট', $trip->operation->title);

        $this->post(route('panel.trips.start', $trip), ['day' => '2026-12-24'])->assertSessionHasErrors('day');
        $this->post(route('panel.trips.start', $trip), ['day' => '2026-12-22', 'odometer_out' => '1010'])->assertSessionHasNoErrors();
        $this->post(route('panel.trips.start', $trip), ['day' => '2026-12-22'])->assertSessionHasErrors('trip');
        $this->assertSame([1000.0, 1010.0], AssetReading::query()->withoutGlobalScope('business')->orderBy('created_at')->pluck('value')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(1, AssetReading::query()->whereNull('cancelled_at')->count(), 'the first km were taken away');

        $this->post(route('panel.trips.finish', $trip), ['day' => '2026-12-21'])->assertSessionHasErrors('day');
        $this->post(route('panel.trips.finish', $trip), ['day' => self::DAY, 'odometer_in' => '900'])->assertSessionHasErrors('odometer_in');
        $this->assertSame('active', $trip->refresh()->state);
        $this->finish($trip, ['odometer_in' => '১৫১০', 'fuel_litres' => '১০০']);
        $trip->refresh()->load('operation');
        $this->assertSame(['completed', 'completed', self::DAY, self::DAY, 500.0, 100.0], [$trip->state, $trip->operation->status, $trip->to_on->toDateString(), $trip->operation->ends_on->toDateString(), $trip->km(), $trip->fuel_litres]);
        $this->get(route('panel.trips.edit', $trip))->assertRedirect(route('panel.trips.show', $trip));

        $this->post(route('panel.trips.reopen', $trip), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.trips.reopen', $trip), ['reason' => 'এখনো ফেরেনি, ভুল চাপ'])->assertSessionHasNoErrors();
        $this->assertSame(['active', null], [$trip->refresh()->state, $trip->odometer_in]);
        $this->post(route('panel.trips.cancel', $trip), ['reason' => 'গাড়ি নষ্ট হয়ে গেছে'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'cancelled'], [$trip->refresh()->state, $trip->operation()->value('status')]);
        $this->get(route('panel.trips.show', $trip))->assertOk()->assertSee('গাড়ি নষ্ট হয়ে গেছে');
        $this->post(route('panel.trips.loads.store', $trip), $this->loadForm())->assertSessionHasErrors('trip');
    }

    public function test_a_trip_that_is_over_is_written_in_one_go(): void
    {
        $this->ready();
        $trip = $this->trip(['from_on' => '2026-12-20', 'load' => $this->loadForm()]);
        $this->finish($trip, ['day' => '2026-12-21']);
        $trip->refresh()->load('operation');
        $this->assertSame(['completed', '2026-12-20', '2026-12-21', '2026-12-20', 4500000], [$trip->state, $trip->from_on->toDateString(), $trip->to_on->toDateString(), $trip->operation->starts_on->toDateString(), $this->money($trip)['freight']]);
        $this->assertSame('2026-12-21', $this->lastVoucher('trip_freight')->voucher_date->toDateString());
    }

    public function test_loads_are_added_changed_and_removed_until_their_freight_is_in_the_books(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1']);
        $load = $this->addLoad($trip, ['challan_no' => 'ক-১২']);
        $back = $this->addLoad($trip, ['name' => 'সালাম', 'goods' => 'সার', 'from_place' => 'চট্টগ্রাম', 'to_place' => 'ঢাকা', 'rate' => '900', 'rate_unit' => 'ton', 'weight_loaded' => '10', 'weigh_by' => 'unloaded']);
        $this->assertSame(['ক-১২', $trip->code().'-2', 'চট্টগ্রাম'], [$load->challan_no, $back->challan_no, $back->from_place]);

        $this->get(route('panel.trips.loads.edit', [$trip, $load]))->assertOk()->assertSee('ক-১২');
        $this->put(route('panel.trips.loads.update', [$trip, $load]), $this->loadForm(['party_id' => (string) $load->party_id, 'name' => '', 'rate' => '৪৬,০০০']))->assertSessionHasNoErrors();
        $this->assertSame([4600000, 'ক-১২'], [$load->refresh()->rate_paisa, $load->challan_no]);

        // By the weight unloaded: nothing goes into the books before it is written, and the trip stays open.
        $this->post(route('panel.trips.finish', $trip), ['day' => self::DAY])->assertSessionHasErrors('weights.'.$back->id);
        $this->assertSame(['active', 0], [$trip->refresh()->state, $this->money($trip)['freight']]);
        $this->finish($trip, ['weights' => [(string) $back->id => '৯.৮৫০']]);
        $this->assertSame([4600000 + 886500, '9.850'], [$this->money($trip)['freight'], $back->refresh()->weight_unloaded]);

        $this->put(route('panel.trips.loads.update', [$trip, $load]), $this->loadForm(['rate' => '1']))->assertSessionHasErrors('load');
        $this->delete(route('panel.trips.loads.destroy', [$trip, $load]))->assertSessionHasErrors('load');
        $this->get(route('panel.trips.loads.edit', [$trip, $load]))->assertRedirect(route('panel.trips.show', $trip));
        // One written by mistake goes; one of another trip is not found here.
        $extra = $this->addLoad($trip, ['name' => 'ভুল']);
        $second = $this->trip(['from_on' => '2026-12-24']);
        $this->delete(route('panel.trips.loads.destroy', [$second, $extra]))->assertNotFound();
        $this->delete(route('panel.trips.loads.destroy', [$trip, $extra]))->assertSessionHasNoErrors();
        $this->assertNull(TripLoad::query()->find($extra->id));
    }

    public function test_the_same_vehicle_twice_is_said_and_not_refused(): void
    {
        $this->ready();
        $first = $this->trip(['started' => '1', 'to_on' => '2026-12-25']);
        $second = $this->trip(['from_on' => '2026-12-24', 'driver_id' => (string) $this->makeDriver('করিম')->getKey()]);
        $this->get(route('panel.trips.show', $second))->assertOk()->assertSee(Display::digits($first->code()))->assertSee('মিলিয়ে দেখুন');
        $third = $this->trip(['from_on' => '2027-01-10', 'asset_id' => (string) $this->vehicle('ঢাকা মেট্রো-ট ১১-১১১২')->getKey()]);
        $this->get(route('panel.trips.show', $third))->assertOk()->assertDontSee('মিলিয়ে দেখুন');
        $this->finish($first);
        $this->get(route('panel.trips.show', $second))->assertDontSee('মিলিয়ে দেখুন');

        // Rented out on these days.
        $operation = Operations::create($this->business, Operation::RENTAL, ['title' => 'ভাড়া', 'planned_start_on' => '2026-12-24', 'asset_id' => $this->truck->getKey()]);
        $rental = new Rental;
        $rental->forceFill(['operation_id' => $operation->getKey(), 'business_id' => $this->business->getKey(), 'asset_id' => $this->truck->getKey(), 'party_id' => $this->customer('ভাড়াটে')->getKey(), 'from_at' => '2026-12-24 04:00:00+00', 'to_at' => '2026-12-24 12:00:00+00', 'unit' => 'day', 'units' => 1, 'rate_paisa' => 100, 'rent_paisa' => 100])->save();
        $this->get(route('panel.trips.show', $second))->assertSee(Display::digits($operation->code));
    }

    public function test_rights(): void
    {
        $this->ready();
        $trip = $this->trip(['started' => '1']);
        $load = $this->addLoad($trip);
        $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.trips.index'))->assertOk();
        $this->get(route('panel.trips.show', $trip))->assertOk()->assertDontSee(route('panel.trips.finish', $trip))->assertDontSee(route('panel.trips.costs', $trip));
        foreach ([['create', 'get', []], ['store', 'post', []], ['finish', 'post', [$trip]], ['cancel', 'post', [$trip]], ['costs', 'post', [$trip]], ['settle', 'post', [$trip]], ['loads.store', 'post', [$trip]], ['loads.receive', 'post', [$trip, $load]], ['loads.reduce', 'post', [$trip, $load]]] as [$route, $method, $of]) {
            $this->{$method}(route('panel.trips.'.$route, $of))->assertForbidden();
        }

        // Data entry writes and takes money, but takes nothing back and lets nothing off.
        $this->signInStaff($this->business, 'data_entry');
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['toll' => '50']))->assertSessionHasNoErrors();
        $this->post(route('panel.trips.finish', $trip), ['day' => self::DAY])->assertSessionHasNoErrors();
        $this->post(route('panel.trips.loads.reduce', [$trip, $load]), $this->moneyForm('100', ['why' => 'কম হয়েছে']))->assertForbidden();
        $this->post(route('panel.trips.reverse', [$trip, Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'expense')->sole()]), ['reason' => 'ভুল লেখা হয়েছিল'])->assertForbidden();
        $this->get(route('panel.trips.show', $trip))->assertOk()->assertDontSee(route('panel.trips.loads.reduce', [$trip, $load]));

        // Without M39 there are no trips.
        $this->asOwner();
        BusinessModule::query()->where('module', 'M39')->update(['enabled' => false]);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.trips.index'))->getStatusCode());
    }

    /** Batch 26: TR is the prefix of account transfers; trips written before keep their number. */
    public function test_new_trips_have_their_own_prefix_and_go_on_after_the_old_numbers(): void
    {
        $this->ready();
        $old = $this->trip();
        Operation::query()->withoutGlobalScopes()->whereKey($old->getKey())->update(['code' => 'TR-26-SRV0-0007']);
        $this->assertSame('TP-26-SRV0-0008', OperationCodes::next($this->business, Operation::TRIP, self::DAY));
        $this->assertSame('RB-26-SRV0-0001', OperationCodes::next($this->business, 'rental_booking', self::DAY));

        $this->get(route('panel.trips.show', $old))->assertOk()->assertSee('TR-২৬-SRV০-০০০৭');
        $this->assertSame([(string) $old->getKey()], TripList::query((string) $this->business->id, ['q' => 'TR-26-SRV0-0007'])->pluck('operation_id')->all());
        $this->assertSame([(string) $old->getKey()], TripList::query((string) $this->business->id, ['q' => '০০০৭'])->pluck('operation_id')->all());
        // No other kind of number begins like this.
        $all = collect([config('hisabdali.vouchers.prefixes'), config('hisabdali.vouchers.owner_money_prefixes'), config('hisabdali.stock.prefixes'), Arr::except((array) config('hisabdali.operations.prefixes'), 'trip'), config('hisabdali.assets.code_prefixes')])->flatMap(fn ($list) => array_values((array) $list));
        $this->assertNotContains(config('hisabdali.operations.prefixes.trip'), $all->all());
    }
}
