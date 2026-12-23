<?php

namespace App\Modules\Rentals\Tests;

use App\Models\AuditLog;
use App\Models\Operation;
use App\Modules\Parties\Models\Party;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Models\RentalRate;
use App\Modules\Rentals\Support\Bookings;
use App\Modules\Rentals\Support\Charges;
use App\Modules\Rentals\Support\Rates;
use App\Modules\Rentals\Support\RentalException;
use App\Modules\Rentals\Support\Rentals;
use App\Modules\Rentals\Support\RentalSettings;
use App\Modules\Rentals\Support\VehicleDays;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M39.01 A vehicle is never booked twice; rates, changes, more time and calling off. Added by hand (batch 24). */
class BookingTest extends TestCase
{
    use RefreshDatabase;
    use RentalTestSetup;

    public function test_a_booking_is_an_operation_with_its_customer(): void
    {
        $rental = $this->booking(['pickup' => 'মিরপুর ১০']);
        $operation = $rental->fresh()->operation;
        $this->assertSame([Operation::RENTAL, 'planned', (string) $this->car->getKey(), '2026-12-24', '2026-12-25', 500000], [$operation->operation_type, $operation->status, (string) $operation->asset_id, $operation->starts_on->toDateString(), $operation->planned_end_on->toDateString(), $operation->planned_amount_paisa]);
        $this->assertStringStartsWith('RB-', $operation->code);
        $party = Party::query()->withoutGlobalScope('business')->findOrFail($rental->party_id);
        $this->assertSame(['+8801711000009', ['customer']], [$party->mobile, $party->load('roles')->roleKeys()]);
        $this->assertSame((string) $this->user->getKey(), (string) $rental->fresh()->papers_seen_by);
        $this->assertStringNotContainsString('মিরপুর', AuditLog::query()->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_a_vehicle_is_not_booked_twice(): void
    {
        $first = $this->booking();
        $other = ['name' => 'আরেকজন', 'mobile' => '+8801711000010'];

        // Inside it, around it, touching its end within the hour between two rentals.
        foreach ([['2026-12-24 12:00', '2026-12-24 14:00'], ['2026-12-24 08:30', '2026-12-26 09:00'], ['2026-12-25 09:59', '2026-12-25 20:00'], ['2026-12-24 08:05', '2026-12-24 08:30']] as [$from, $to]) {
            $this->refused('taken', fn () => $this->booking($other + ['from_at' => $this->at($from), 'to_at' => $this->at($to)]));
        }

        $this->assertSame([1, 1, 1], [Rental::query()->withoutGlobalScope('business')->count(), Operation::query()->withoutGlobalScope('business')->where('operation_type', Operation::RENTAL)->count(), Party::query()->withoutGlobalScope('business')->count()], 'nothing of a refused booking stays');

        // Right after the hour between, and another vehicle at the same time.
        $next = $this->booking($other + ['from_at' => $this->at('2026-12-25 10:00'), 'to_at' => $this->at('2026-12-25 20:00')]);
        $this->booking($other + ['asset_id' => (string) $this->vehicle('ঢাকা মেট্রো গ ৯৯-৯৯৯৯')->getKey()]);

        // Moving one onto the other is refused as well; moving it where only itself is in the way is not.
        $this->refused('taken', fn () => Bookings::change($next, $this->data($other + ['from_at' => $this->at('2026-12-25 08:00'), 'to_at' => $this->at('2026-12-25 20:00')]), null));
        Bookings::change($next, $this->data($other + ['from_at' => $this->at('2026-12-25 10:30'), 'to_at' => $this->at('2026-12-25 22:00')]), null);

        // Called off: the time is free again.
        Bookings::cancel($first, ['reason' => 'ক্রেতা আর যাবেন না', 'keep' => 0, 'now' => false, 'account_id' => null, 'day' => '2026-12-24', 'key' => (string) Str::uuid()], null);
        $this->booking($other + ['from_at' => $this->at('2026-12-24 12:00'), 'to_at' => $this->at('2026-12-24 14:00')]);
    }

    public function test_the_vehicle_is_locked_before_anybody_looks_whether_it_is_free(): void
    {
        $seen = [];
        DB::listen(function ($query) use (&$seen) {
            if (str_contains($query->sql, '"assets"') && str_contains($query->sql, 'for update')) {
                $seen[] = 'lock';
            } elseif (str_contains($query->sql, 'from "rentals"') && str_contains($query->sql, '"from_at" <')) {
                $seen[] = 'look';
            }
        });
        $rental = $this->booking();
        $this->assertSame(['lock', 'look'], array_slice($seen, 0, 2));
        $seen = [];
        Bookings::change($rental, $this->data(['to_at' => $this->at('2026-12-26 09:00')]), null);
        $this->assertSame(['lock', 'look'], array_slice($seen, 0, 2));
        $this->clock('2026-12-24 09:00');
        Rentals::out($rental, $this->at('2026-12-24 09:00'), null);
        $seen = [];
        Bookings::prolong($rental, $this->at('2026-12-27 09:00'), null, null, null);
        $this->assertSame(['lock', 'look'], array_slice($seen, 0, 2));
    }

    public function test_the_same_form_twice_makes_one_booking(): void
    {
        $data = $this->data();
        $one = Bookings::make($this->business, $data, null);
        $two = Bookings::make($this->business, $data, null);
        $this->assertSame((string) $one->getKey(), (string) $two->getKey());
        $this->assertFalse($two->wasRecentlyCreated);
        $this->assertSame(1, Rental::query()->withoutGlobalScope('business')->count());
    }

    public function test_one_that_is_late_holds_the_vehicle(): void
    {
        $rental = $this->booking();
        $this->clock('2026-12-24 09:00');
        Rentals::out($rental, $this->at('2026-12-24 09:00'), null);
        $this->clock('2026-12-25 15:00');
        $this->assertTrue($rental->fresh()->isLate());
        $new = ['name' => 'আরেকজন', 'mobile' => '+8801711000010'];
        $this->refused('taken_late', fn () => $this->booking($new + ['from_at' => $this->at('2026-12-25 15:30'), 'to_at' => $this->at('2026-12-25 20:00')]));
        $this->assertCount(0, VehicleDays::free($this->business, $this->at('2026-12-25 15:30'), $this->at('2026-12-25 20:00')));
        $tomorrow = $this->booking($new + ['from_at' => $this->at('2026-12-26 09:00'), 'to_at' => $this->at('2026-12-26 20:00')]);

        // The next one cannot go out while it is still out, and it cannot be made longer over the next one.
        $this->clock('2026-12-26 09:00');
        $this->refused('still_out', fn () => Rentals::out($tomorrow, $this->at('2026-12-26 09:00'), null));
        $this->refused('taken', fn () => Bookings::prolong($rental, $this->at('2026-12-26 10:00'), null, null, null));
        Rentals::back($rental, $this->at('2026-12-26 09:00'), null);
        Rentals::out($tomorrow, $this->at('2026-12-26 09:00'), null);
        $this->refused('still_out', fn () => Rentals::undoBack($rental, null));
    }

    public function test_steps_forward_and_back(): void
    {
        $rental = $this->booking();
        $this->refused('state', fn () => Rentals::back($rental, $this->at('2026-12-24 08:00'), null));
        $this->refused('future', fn () => Rentals::out($rental, $this->at('2026-12-24 09:00'), null));
        Rentals::out($rental, $this->at('2026-12-24 07:50'), null);
        $this->assertSame('active', $this->stateOf($rental));
        $this->refused('state', fn () => Bookings::change($rental, $this->data(), null));
        $this->refused('state', fn () => Bookings::cancel($rental, ['reason' => 'ক্রেতা আর যাবেন না', 'keep' => 0, 'now' => false, 'day' => '2026-12-24', 'key' => (string) Str::uuid()], null));
        $this->refused('before_out', fn () => Rentals::back($rental, $this->at('2026-12-24 07:49'), null));
        Rentals::undoOut($rental, null);
        $this->assertSame('planned', $this->stateOf($rental));
        $this->assertNull($rental->fresh()->out_at);

        $this->wentAndCame($rental);
        Charges::put($rental, 'handover', [['kind' => 'fuel', 'amount_paisa' => 50000]], null);
        Charges::put($rental, 'hand', [['kind' => 'toll', 'amount_paisa' => 20000]], null);
        Rentals::undoBack($rental, null);
        $this->assertSame('active', $this->stateOf($rental));
        $this->assertSame(['toll'], $rental->charges()->pluck('kind')->all(), 'what the way back had added is gone');
    }

    public function test_the_cheapest_of_hour_half_day_and_day_is_proposed(): void
    {
        $settings = RentalSettings::of($this->business);
        $rates = array_fill_keys(RentalRate::FIELDS, null);
        $all = ['hour_paisa' => 50000, 'half_paisa' => 220000, 'day_paisa' => 400000, 'day_km' => 101, 'deposit_paisa' => 300000] + $rates;
        $of = fn (array $r, string $to, array $s = []) => Rates::propose($r, $this->at('2026-12-24 09:00'), $this->at($to), $s + $settings);
        $this->assertSame(['hour', 3.0, 150000, null], array_values(array_intersect_key($p = $of($all, '2026-12-24 11:10'), array_flip(['unit', 'units', 'rent_paisa', 'km_included']))));
        $this->assertSame(300000, $p['deposit_asked_paisa']);
        $this->assertSame(['half', 1.0, 220000, 51], array_values(array_intersect_key($of($all, '2026-12-24 15:00'), array_flip(['unit', 'units', 'rent_paisa', 'km_included']))));
        $this->assertSame(['day', 2.0, 800000, 202], array_values(array_intersect_key($of($all, '2026-12-25 09:01'), array_flip(['unit', 'units', 'rent_paisa', 'km_included']))));
        $this->assertSame(80000, $of($all, '2026-12-25 09:01', ['advance_percent' => 10])['advance_asked_paisa']);
        $this->assertNull($of($rates, '2026-12-24 15:00')['rent_paisa']);

        // One vehicle over the usual.
        Rates::save($this->business, null, $all, null);
        Rates::save($this->business, $this->car, ['day_paisa' => 600000], null);
        $holds = Rates::for((string) $this->business->getKey(), (string) $this->car->getKey());
        $this->assertSame([50000, 600000], [$holds['hour_paisa'], $holds['day_paisa']]);
        Rates::save($this->business, $this->car, [], null);
        $this->assertCount(1, Rates::all((string) $this->business->getKey()));
    }

    public function test_longer_at_the_agreed_rate_or_for_another_sum(): void
    {
        $rental = $this->booking(['km_included' => 100]);
        $this->receive($rental, 1000);
        $this->clock('2026-12-24 09:00');
        Rentals::out($rental, $this->at('2026-12-24 09:00'), null);
        $this->refused('not_longer', fn () => Bookings::prolong($rental, $this->at('2026-12-25 09:00'), null, null, null));
        Bookings::prolong($rental, $this->at('2026-12-26 21:00'), null, null, null);
        $this->assertSame([3.0, 1500000, 300], array_values($rental->fresh()->only(['units', 'rent_paisa', 'km_included'])));
        $this->assertSame('2026-12-26', $rental->fresh()->operation->planned_end_on->toDateString());
        Bookings::prolong($rental, $this->at('2026-12-27 21:00'), 1800050, 350, null);
        $this->assertSame(['whole', 1.0, 1800050, 1800050, 350], array_values($rental->fresh()->only(['unit', 'units', 'rate_paisa', 'rent_paisa', 'km_included'])));
        $this->assertMoney(['due' => 1700050], $rental);
    }

    public function test_the_customer_by_mobile_and_a_changed_customer(): void
    {
        $rental = $this->booking();
        $this->refused('same_person', fn () => $this->booking(['name' => 'অন্য নাম', 'from_at' => $this->at('2026-12-28 09:00'), 'to_at' => $this->at('2026-12-28 19:00')]));
        $same = $this->booking(['name' => 'অন্য নাম', 'same_person' => true, 'from_at' => $this->at('2026-12-28 09:00'), 'to_at' => $this->at('2026-12-28 19:00')]);
        $this->assertSame((string) $rental->party_id, (string) $same->party_id);
        $this->assertSame('করিম সাহেব', $same->fresh()->party->name);

        $other = $this->data(['name' => 'সালাম', 'mobile' => '+8801711000011']);
        Bookings::change($rental, $other, null);
        $this->assertSame(['সালাম', (string) $rental->fresh()->party_id], [$rental->fresh()->party->name, (string) $rental->fresh()->operation->party_id]);
        $this->receive($rental, 100);
        $this->refused('customer_money', fn () => Bookings::change($rental, $this->data(), null));
    }

    public function test_what_of_another_business_is_refused(): void
    {
        ['business' => $their] = $this->signInOwner('transport');
        $this->switchOn($their);
        $car = $this->vehicle('ঢাকা মেট্রো চ ১১-১১১১', $their);
        $this->refused('vehicle', fn () => $this->booking(['asset_id' => (string) $car->getKey()]));
        $party = new Party(['name' => 'অচেনা', 'mobile' => '+8801711000099']);
        $party->forceFill(['business_id' => $their->getKey()])->save();
        $this->refused('customer', fn () => $this->booking(['party_id' => (string) $party->getKey()]));
        $rental = $this->booking();
        $this->get(route('panel.rentals.show', $rental))->assertNotFound();
        $this->post(route('panel.rentals.receive', $rental), $this->form('receive', ['amount' => '1']))->assertNotFound();
        $this->get(route('panel.rentals.index'))->assertOk()->assertDontSee('করিম সাহেব');
        $this->get(route('panel.rentals.rates.edit', $this->car->getKey()))->assertNotFound();
    }

    private function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (RentalException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertNotSame('rentals.errors.'.$reason, $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }
}
