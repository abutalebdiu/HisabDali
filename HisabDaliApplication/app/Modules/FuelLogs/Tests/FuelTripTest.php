<?php

namespace App\Modules\FuelLogs\Tests;

use App\Models\BusinessModule;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Support\Fills;
use App\Modules\FuelLogs\Support\FuelTrips;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Tests\TripTestSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M40.02 with M39.04: fuel of a trip is a cost of it once, from whichever page it was written. Added by hand (batch 25). */
class FuelTripTest extends TestCase
{
    use RefreshDatabase;
    use TripTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ready();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M40'], ['enabled' => true]);
        $this->business->refresh();
        $this->asOwner();
    }

    /** @param array<string, mixed> $more */
    private function fuel(array $more = []): FuelFill
    {
        $this->post(route('panel.fuel_logs.store'), $more + ['form_key' => (string) Str::uuid(), 'asset_id' => (string) $this->truck->getKey(), 'kind' => 'diesel', 'qty' => '50', 'rate' => '105', 'full' => '1', 'meter_broken' => '1', 'filled_on' => self::DAY, 'filled_time' => '09:00', 'paid_by' => 'now', 'payment_account_id' => $this->account('1010')])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        return FuelFill::query()->with('voucher')->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    private function running(): Trip
    {
        $trip = $this->trip();
        $this->post(route('panel.trips.start', $trip), ['day' => self::DAY, 'odometer_out' => '1000'])->assertSessionHasNoErrors();

        return $trip->refresh();
    }

    public function test_the_trip_on_the_road_takes_the_cost_and_the_driver(): void
    {
        $trip = $this->running();
        $fill = $this->fuel();
        $this->assertSame([(string) $trip->getKey(), (string) $this->driver->getKey(), (string) $trip->getKey()], [(string) $fill->operation_id, (string) $fill->driver_id, (string) $fill->voucher->operation_id]);
        $this->assertSame([525000, 525000], [$this->money($trip)['cost'], $this->book('5180', $trip, null, $this->truck)]);
        $page = $this->get(route('panel.trips.show', $trip))->assertOk()->assertSee('৳৫,২৫০.০০ খরচ ওপরের মোটে ধরা আছে, আবার লিখবেন না');
        // The litres are proposed for the end of the trip.
        $page->assertSee('value="৫০"', false);
        Fills::undo($fill, 'ভুল লেখা হয়েছে এখানে', (string) $this->user->getKey());
        $this->assertSame(0, $this->money($trip)['cost']);
        $this->assertBalanced();
    }

    public function test_road_money_stays_out_until_it_is_settled_on_the_trip(): void
    {
        $trip = $this->running();
        $this->post(route('panel.trips.road', $trip), $this->moneyForm('10000'))->assertSessionHasNoErrors();
        $fill = $this->fuel(['paid_by' => 'road']);
        $this->assertSame([0, 525000], [$this->money($trip)['cost'], FuelTrips::sums((string) $trip->getKey())['road']]);
        $this->get(route('panel.trips.show', $trip))->assertOk()->assertSee('রাস্তার টাকা থেকে ভরা তেল ৳৫,২৫০.০০');
        $this->post(route('panel.trips.settle', $trip), $this->costForm(['fuel' => '5250', 'toll' => '500'], ['returned' => '4250', 'settle_account_id' => $this->account('1010')]))->assertSessionHasNoErrors();
        $line = VoucherLine::query()->where('voucher_id', $this->lastVoucher('staff_settlement')->id)->where('amount_paisa', 525000)->value('id');
        $toll = VoucherLine::query()->where('voucher_id', $this->lastVoucher('staff_settlement')->id)->where('amount_paisa', 50000)->value('id');
        $this->get(route('panel.fuel_logs.show', $fill))->assertOk()->assertSee($line)->assertDontSee($toll);
        $this->post(route('panel.fuel_logs.link', $fill), ['voucher_line_id' => $toll])->assertSessionHasErrors('voucher_line_id');
        $this->post(route('panel.fuel_logs.link', $fill), ['voucher_line_id' => $line])->assertSessionHasNoErrors();
        $this->assertSame([575000, 0, 0], [$this->money($trip)['cost'], $this->book('1130'), FuelTrips::sums((string) $trip->getKey())['road']]);
        $this->assertBalanced();
    }

    public function test_fuel_typed_on_the_trip_is_offered_and_not_doubled(): void
    {
        $trip = $this->running();
        $this->post(route('panel.trips.costs', $trip), $this->costForm(['fuel' => '5250']))->assertSessionHasNoErrors();
        $this->finish($trip, ['odometer_in' => '1400', 'fuel_litres' => '50']);
        $line = VoucherLine::query()->where('amount_paisa', 525000)->where('line_kind', 'account')->value('id');
        $page = $this->get(route('panel.fuel_logs.create', ['asset' => $this->truck->getKey(), 'trip' => $trip->getKey()]))->assertOk();
        $this->assertMatchesRegularExpression('/value="'.$line.'"\s+selected/', (string) $page->getContent());
        $page->assertSee('value="৫০"', false);
        // As a new cost it is asked about, as the one that is there it is written.
        $this->post(route('panel.fuel_logs.store'), ['form_key' => (string) Str::uuid(), 'asset_id' => (string) $this->truck->getKey(), 'kind' => 'diesel', 'qty' => '50', 'amount' => '5250', 'full' => '1', 'meter_broken' => '1', 'filled_on' => self::DAY, 'filled_time' => '09:00', 'paid_by' => 'now', 'payment_account_id' => $this->account('1010')])->assertSessionHasErrors('confirm');
        $fill = $this->fuel(['paid_by' => 'written', 'voucher_line_id' => $line, 'qty' => '50', 'rate' => '', 'operation_id' => (string) $trip->getKey()]);
        $this->assertSame([525000, 10500, 525000, 1], [$fill->amount_paisa, $fill->rate_paisa, $this->money($trip)['cost'], Voucher::query()->where('voucher_type', 'expense')->count()]);
    }

    public function test_a_trip_that_ended_long_ago_takes_no_cost_and_another_vehicles_trip_never(): void
    {
        $trip = $this->running();
        $this->finish($trip);
        Carbon::setTestNow('2027-01-30 06:00');
        $form = fn (array $more) => $more + ['form_key' => (string) Str::uuid(), 'asset_id' => (string) $this->truck->getKey(), 'kind' => 'diesel', 'qty' => '5', 'rate' => '105', 'full' => '1', 'meter_broken' => '1', 'filled_on' => self::DAY, 'paid_by' => 'now', 'payment_account_id' => $this->account('1010')];
        $this->post(route('panel.fuel_logs.store'), $form(['operation_id' => (string) $trip->getKey()]))->assertSessionHasErrors('operation_id');
        // By itself it then goes without the trip.
        $this->post(route('panel.fuel_logs.store'), $form([]))->assertSessionHasNoErrors();
        $this->assertNull(FuelFill::query()->sole()->operation_id);
        $other = $this->vehicle('ঢাকা মেট্রো-ট ২২-২২২২');
        $this->post(route('panel.fuel_logs.store'), $form(['asset_id' => (string) $other->getKey(), 'operation_id' => (string) $trip->getKey()]))->assertSessionHasErrors('operation_id');
    }
}
