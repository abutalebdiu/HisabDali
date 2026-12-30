<?php

namespace App\Modules\ServicePlans\Tests;

use App\Models\User;
use App\Modules\ServiceOffices\Models\OfficePlace;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Support\OfficePeople;
use App\Modules\ServiceOffices\Support\Offices;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Modules\ServicePlans\Support\Contracts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.16 A yearly contract for a place of an office: who may ask, whose visits they are, and what stays when somebody leaves. Added by hand (batch 48). */
class OfficeContractTest extends TestCase
{
    use ContractTestSetup;
    use RefreshDatabase;

    private ServiceOffice $office;

    private OfficePlace $place;

    private function office(): void
    {
        $this->office = Offices::create($this->buyer, ['name' => 'নমুনা অফিস', 'kind' => 'office']);
        $this->place = Offices::savePlace($this->buyer, $this->office, ['label' => 'সাভার শাখা', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address_line' => 'প্লট ৫, অফিস রোড, ২ তলা']);
    }

    /** @param array<string, bool> $rights */
    private function colleague(array $rights): User
    {
        $user = User::factory()->create(['mobile_verified_at' => now()]);
        OfficePeople::answer($user, (string) OfficePeople::invite($this->buyer, $this->office, $user->mobile, $rights)->getKey(), true);

        return $user;
    }

    /** @return array<string, mixed> */
    private function form(): array
    {
        return ['n' => '1', 'units' => ['মিটিং রুম'], 'for' => (string) $this->place->getKey(), 'district' => 'sylhet', 'address' => 'অন্য ঠিকানা লেখা আছে', 'wish_month' => '2026-12', 'seen' => '200000', 'form_key' => (string) Str::uuid(), 'agree' => '1'];
    }

    public function test_an_office_has_a_contract_and_its_visits(): void
    {
        $plan = $this->package();
        $this->office();
        $asker = $this->colleague(['ask']);
        $boss = $this->colleague(['ask', 'approve']);

        $this->asBuyer($asker)->get(route('services.plan', [$plan->getKey(), 'for' => $this->place->getKey()]))->assertOk()->assertSee('সাভার শাখা');
        // Who needs somebody's yes for such a sum does not ask.
        $this->post(route('services.plan.ask', $plan->getKey()), $this->form())->assertSessionHasErrors('contract');
        $this->asBuyer($boss)->post(route('services.plan.ask', $plan->getKey()), $this->form())->assertSessionHasNoErrors();
        $c = ServiceContract::query()->sole();
        $this->assertSame([(string) $this->office->getKey(), 'নমুনা অফিস', 'dhaka', 'প্লট ৫, অফিস রোড, ২ তলা'], [(string) $c->service_office_id, $c->buyer_name, $c->district, $c->address]);
        Contracts::accept((string) $c->business_id, $c->number, $this->asProvider());

        // The colleague who may only ask does not see it; the manager does and books the visit.
        $this->asBuyer($asker)->get(route('account.service_contracts.show', $c->number))->assertNotFound();
        $this->asBuyer()->get(route('account.service_contracts.show', $c->number))->assertOk();
        $booking = $this->visitOf($c)->refresh();
        $this->assertSame([(string) $this->office->getKey(), (string) $this->place->getKey(), (string) $this->buyer->getKey()], [(string) $booking->service_office_id, (string) $booking->office_place_id, (string) $booking->user_id]);

        // While it runs the office cannot be closed, and the page says which contract (batch 51).
        $number = \App\Support\Display::digits($c->number);
        $close = fn () => Offices::close($this->buyer, $this->office->refresh());
        $says = function (string $reason) use ($close) {
            try {
                $close();
                $this->fail('closed');
            } catch (\App\Modules\ServiceOffices\Support\OfficeException $e) {
                $this->assertSame($reason, $e->reason);

                return $e->userMessage();
            }
        };
        \App\Modules\ServiceBookings\Models\ServiceBooking::query()->whereKey($booking->getKey())->update(['state' => 'cancelled']);
        $this->assertStringContainsString($number, $says('contract_runs'));
        $c->refresh()->forceFill(['state' => 'asked'])->save();
        $this->assertStringContainsString($number, $says('contract_asked'));
        $c->forceFill(['state' => 'active'])->save();

        // Who leaves sees nothing more, and the contract goes on with somebody else.
        OfficePeople::leave($boss, $this->office);
        $this->asBuyer($boss)->get(route('account.service_contracts.show', $c->number))->assertNotFound();
        $this->assertNotSame((string) $boss->getKey(), (string) $c->refresh()->user_id);
        $this->assertSame(ServiceContract::ACTIVE, $c->state);
        // Its last day went by, though the nightly job has not looked yet: closed.
        $this->travelTo($c->ends_on->copy()->addDays(2));
        $close();
        $this->assertSame('closed', $this->office->refresh()->state);
    }
}
