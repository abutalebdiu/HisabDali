<?php

namespace App\Modules\TravelPackages\Tests;

use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Models\TravelPrice;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\TravelException;
use App\Modules\TravelPackages\Support\TravelSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M44.01 Groups of a package: days, seats, prices and the steps of the journey. Added by hand (batch 27). */
class TravelGroupTest extends TestCase
{
    use RefreshDatabase;
    use TravelSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTravel();
    }

    public function test_a_group_has_a_number_seats_and_prices(): void
    {
        $this->assertStringStartsWith('TG-', $this->group->number());
        $this->assertSame('active', $this->group->state);
        $this->assertSame('active', $this->group->operation->status);
        $this->assertSame(10, Groups::seatsLeft($this->group));
        $this->assertSame([14500000, 12000000, 3000000], $this->group->prices->pluck('price_paisa')->all());
        $this->assertFalse($this->infant->takes_seat);
        $this->assertTrue(Groups::open($this->agency)->first()->is($this->group));
        $this->assertTrue($this->group->takesBookings());
    }

    public function test_changing_prices_keeps_the_rows_and_takes_none_away(): void
    {
        $data = ['name' => 'ওমরাহ মার্চ', 'departs_on' => '2027-03-11', 'returns_on' => '2027-03-24', 'seats' => 12, 'prices' => [
            ['id' => (string) $this->adult->getKey(), 'name' => '৩ জনের রুম', 'for_whom' => 'adult', 'takes_seat' => true, 'price_paisa' => 15500000],
        ]];
        $row = Groups::update($this->group, $data, (string) $this->agencyOwner->getKey());
        $this->assertSame('2027-03-11', $row->departs_on->toDateString());
        $this->assertSame('2027-03-11', $row->operation->planned_start_on->toDateString());
        $this->assertSame(15500000, $this->adult->fresh()->price_paisa);
        $this->assertFalse($this->child->fresh()->active);
        $this->assertSame(3, TravelPrice::query()->where('group_id', $row->getKey())->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'service.travel.group.updated']);
    }

    public function test_the_steps_of_a_journey(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        $this->refused('not_left', fn () => Groups::move($this->group, TravelGroup::TRAVELLING, $me));
        $this->refused('step', fn () => Groups::move($this->group, TravelGroup::COMPLETED, $me));
        $this->travelClock('2027-03-10 09:00');
        $this->assertSame('travelling', Groups::move($this->group, TravelGroup::TRAVELLING, $me)->state);
        $this->assertSame('active', Groups::move($this->group, TravelGroup::ACTIVE, $me)->state);
        Groups::move($this->group, TravelGroup::TRAVELLING, $me);
        $this->travelClock('2027-03-25 09:00');
        $done = Groups::move($this->group, TravelGroup::COMPLETED, $me);
        $this->assertSame('2027-03-24', $done->operation->fresh()->ends_on->toDateString());
        $this->refused('over', fn () => Groups::update($done, ['name' => 'x', 'departs_on' => '2027-03-10', 'returns_on' => '2027-03-24', 'seats' => 1], $me));
    }

    public function test_cancelling_needs_a_reason(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        $this->refused('reason', fn () => Groups::move($this->group, TravelGroup::CANCELLED, $me));
        $this->assertSame('cancelled', Groups::move($this->group, TravelGroup::CANCELLED, $me, 'যাত্রী হয়নি')->state);
        $this->assertCount(0, Groups::open($this->agency));
    }

    public function test_a_group_without_prices_does_not_open(): void
    {
        $bare = Groups::create($this->umrah, ['name' => 'রমজান', 'departs_on' => '2027-02-20', 'returns_on' => '2027-03-05', 'seats' => 5, 'prices' => []], (string) $this->agencyOwner->getKey());
        $this->refused('no_price', fn () => Groups::move($bare, TravelGroup::ACTIVE, (string) $this->agencyOwner->getKey()));
    }

    public function test_a_copy_keeps_length_seats_and_prices(): void
    {
        $copy = Groups::copy($this->group, '2027-04-10', 'ওমরাহ এপ্রিল', (string) $this->agencyOwner->getKey());
        $this->assertSame('2027-04-24', $copy->returns_on->toDateString());
        $this->assertSame('planned', $copy->state);
        $this->assertSame([14500000, 12000000, 3000000], $copy->prices->pluck('price_paisa')->all());
        $this->assertNotSame($this->group->number(), $copy->number());
    }

    public function test_licences_are_missing_until_written(): void
    {
        $this->assertTrue(TravelSettings::licence($this->agency, 'agency')['missing']);
        $this->assertNull(TravelSettings::licenceText($this->agency, 'agency'));
        TravelSettings::save($this->agency, ['agency_no' => 'TA-1234', 'agency_until' => '2026-12-01', 'nothing' => 1]);
        $this->assertTrue(TravelSettings::licence($this->agency, 'agency')['over']);
        $this->assertArrayNotHasKey('nothing', $this->agency->fresh()->settings['travel']);
        $this->assertStringContainsString('TA-1234', TravelSettings::licenceText($this->agency, 'agency'));
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (TravelException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('travel_packages.', $e->userMessage());
        }
    }
}
