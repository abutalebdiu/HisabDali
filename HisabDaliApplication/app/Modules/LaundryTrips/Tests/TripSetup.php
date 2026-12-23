<?php

namespace App\Modules\LaundryTrips\Tests;

use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPiece;
use App\Modules\LaundryOrders\Tests\LaundrySetup;
use App\Modules\LaundryTrips\Models\LaundryArea;
use App\Modules\LaundryTrips\Models\LaundryTrip;
use App\Modules\LaundryTrips\Support\TripException;
use App\Modules\LaundryTrips\Support\Trips;
use App\Modules\LaundryWork\Support\Work;
use App\Modules\Parties\Models\Party;
use Illuminate\Support\Str;

/** M43.04 A laundry with জামাল মিয়া, who fetches and brings. People are invented. Added by hand (batch 27). */
trait TripSetup
{
    use LaundrySetup;

    protected Party $jamal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLaundry();
        $this->jamal = new Party(['name' => 'জামাল মিয়া', 'mobile' => '+8801811000077']);
        $this->jamal->forceFill(['business_id' => $this->laundry->getKey()])->save();
        $this->jamal->roles()->create(['role_key' => 'worker']);
    }

    /** @param array<string, mixed> $data as Trips::ask() */
    protected function ask(array $data): LaundryTrip
    {
        return Trips::ask($this->laundry, $data + ['address' => 'বাসা ৫, রোড ২', 'day' => '2026-12-23', 'who' => 'p:'.$this->jamal->getKey(), 'key' => (string) Str::uuid()], $this->laundryUserId);
    }

    /** @param array<string, mixed> $data */
    protected function fetch(array $data = []): LaundryTrip
    {
        return $this->ask($data + ['kind' => 'fetch', 'party_id' => (string) $this->rasheda->getKey(), 'day' => now('Asia/Dhaka')->toDateString()]);
    }

    /** An order of ৳240 that is to be brought. @param array<string, mixed> $data @return array{0: LaundryOrder, 1: LaundryTrip} */
    protected function bring(array $data = []): array
    {
        $order = $this->laundryOrder();

        return [$order, $this->ask($data + ['kind' => 'bring', 'order_id' => (string) $order->getKey()])];
    }

    /** Brought already, with so much money taken at the door. @return array{0: LaundryOrder, 1: LaundryTrip} */
    protected function brought(int $paisa): array
    {
        [$order, $trip] = $this->bring();
        Work::ready($order, $this->laundryUserId);
        Trips::brought($trip, $this->pieces($order), null, $paisa, $this->laundryUserId);

        return [$order, $trip->fresh()];
    }

    /** @return list<string> */
    protected function pieces(LaundryOrder $order): array
    {
        return $order->pieces()->get()->map(fn (LaundryPiece $p) => (string) $p->getKey())->all();
    }

    protected function area(string $name, int $fee, ?int $free = null): LaundryArea
    {
        $area = new LaundryArea(['name' => $name, 'fee' => $fee, 'free_from' => $free]);
        $area->forceFill(['business_id' => $this->laundry->getKey()])->save();

        return $area;
    }

    protected function refused(string $reason, \Closure $do): void
    {
        try {
            $do();
        } catch (TripException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('laundry_trips.errors', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }
}
