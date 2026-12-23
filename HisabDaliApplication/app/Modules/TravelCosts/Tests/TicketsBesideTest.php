<?php

namespace App\Modules\TravelCosts\Tests;

use App\Models\Membership;
use App\Modules\AirTickets\Tests\TicketSetup;
use App\Modules\TravelBookings\Support\Bookings;
use App\Modules\TravelCosts\Support\Costs;
use App\Modules\TravelCosts\Support\Profit;
use App\Support\BanglaInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M44.05 Air tickets sold apart in the name of a group (M44.04) beside the costs of its package, and pages for who holds only some of the rights. Added by hand (batch 28). */
class TicketsBesideTest extends TestCase
{
    use RefreshDatabase;
    use TicketSetup;

    private function profit(bool $air): array
    {
        return Profit::of([$this->group->fresh()], $air)[(string) $this->group->getKey()];
    }

    public function test_a_ticket_sold_apart_counts_once_and_only_for_who_may_see_it(): void
    {
        $this->sell([['X', 60000, 52000]], ['group_id' => (string) $this->group->id]);
        // The buying price is net on the account of the portal: nothing of it among the costs of the package.
        Costs::add($this->group, ['kind' => 'tickets', 'what' => 'গ্রুপের টিকিট', 'party_id' => (string) $this->portal->id, 'total_paisa' => 1000000, 'day' => '2026-12-23', 'form_key' => (string) Str::uuid()], $this->me());
        $row = $this->profit(true);
        $this->assertSame([800000, 1000000, 1000000, -200000, 1000000], [$row['air'], $row['tickets'], $row['cost'], $row['profit'], $row['owed']]);
        $this->assertSame([null, -1000000], [$this->profit(false)['air'], $this->profit(false)['profit']]);
        $this->assertSame(62000, -$this->balance('2010'));

        $plain = fn () => (string) BanglaInput::digits(strip_tags($this->get(route('panel.travel_costs.show', $this->group))->assertOk()->getContent()));
        $this->assertStringContainsString('8,000', $plain());

        $manager = $this->asAgencyStaff('manager');
        $this->drop($manager, 'service.travel.ticket.cost');
        $this->assertStringNotContainsString('8,000', $plain());
        $this->get(route('panel.travel_costs.show', $this->group))->assertSee('দেখার অনুমতি আপনার নেই');
        $this->get(route('panel.travel_costs.report', ['ahead' => 1]))->assertOk()->assertDontSee('আলাদা বিক্রি টিকিটের লাভ');
    }

    public function test_steps_and_numbers_only_with_their_own_rights(): void
    {
        $booking = Bookings::make($this->agency, ['group_id' => (string) $this->group->getKey(), 'party_id' => (string) $this->rahim->getKey(), 'counts' => [(string) $this->adult->getKey() => 1], 'plan' => ['kind' => 'once'], 'key' => (string) Str::uuid()], $this->me());
        $manager = $this->asAgencyStaff('manager');
        $this->drop($manager, 'service.travel.booking.cancel', 'service.travel.booking.manage', 'service.travel.money.receive', 'service.travel.money.manage');
        $this->get(route('panel.travel_costs.cancel', $this->group))->assertOk()->assertDontSee('01711223344')->assertDontSee('8801711223344')->assertSee('এই ধাপের অনুমতি আপনার নেই');
        $this->post(route('panel.travel_costs.cancel.bookings', $this->group), ['why' => 'যাত্রী কম হয়েছে তাই'])->assertForbidden();
        $this->post(route('panel.travel_costs.cancel.money', $this->group), [])->assertForbidden();
        $this->assertTrue($booking->fresh()->isOpen());
    }

    private function drop(object $user, string ...$keys): void
    {
        DB::table('role_permissions')->where('role_id', Membership::withoutGlobalScope('business')->where('user_id', $user->getKey())->value('role_id'))->whereIn('permission', $keys)->delete();
        $this->freshAccess();
    }
}
