<?php

namespace App\Modules\ServiceOffices\Tests;

use App\Models\User;
use App\Modules\ServiceBills\Tests\BillTestSetup;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\OfficePlace;
use App\Modules\ServiceOffices\Models\OfficeRequest;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Support\OfficePeople;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServiceOffices\Support\Offices;

/** An office with two places in Savar and Dhamrai, its boss (everything), a clerk (asks) and a head (approves); services, providers and clock of BookingTestSetup. Added by hand (batch 48). */
trait OfficeTestSetup
{
    use BillTestSetup {
        setUp as setUpBills;
    }

    private User $boss;

    private User $clerk;

    private User $head;

    private ServiceOffice $office;

    private OfficePlace $gulshan;

    private OfficePlace $second;

    protected function setUp(): void
    {
        $this->setUpBills();
        $this->boss = $this->somebody('রহমান সাহেব', '+8801755000001');
        $this->clerk = $this->somebody('সুমি আক্তার', '+8801755000002');
        $this->head = $this->somebody('হেড স্যার', '+8801755000003');
        $this->office = Offices::create($this->boss, ['name' => 'আলো ট্রেডিং', 'kind' => 'office', 'registration_no' => null, 'bin' => null, 'approval_above_paisa' => null]);
        $this->gulshan = $this->place('গুলশান শাখা', 'বাড়ি ১২, রোড ৩, দোতলা');
        $this->second = $this->place('কারখানা শাখা', 'বাড়ি ৯, মেইন রোড');
        $this->join($this->clerk, ['ask']);
        $this->join($this->head, ['approve']);
    }

    private function somebody(string $name, string $mobile): User
    {
        return User::factory()->create(['name' => $name, 'mobile' => $mobile]);
    }

    private function place(string $label, string $line, ?User $contact = null): OfficePlace
    {
        return Offices::savePlace($this->boss, $this->office, ['label' => $label, 'district' => 'dhaka', 'upazila' => 'সাভার', 'address_line' => $line, 'contact_user_id' => $contact?->getKey()]);
    }

    /** @param list<string> $rights */
    private function join(User $user, array $rights, ?ServiceOffice $office = null): OfficePerson
    {
        return OfficePeople::answer($user, (string) OfficePeople::invite($this->boss, $office ?? $this->office, $user->mobile, $rights)->getKey(), true);
    }

    /** What the form sends for a place of the office. @param array<string, mixed> $over */
    private function ask(array $over = [], ?OfficePlace $place = null): \Illuminate\Testing\TestResponse
    {
        return $this->send($over + ['for' => (string) ($place ?? $this->gulshan)->getKey(), 'reference' => 'WO-১৭']);
    }

    /** Asked without the pages, by this person. @param array<string, mixed> $over */
    private function wanted(User $user, array $over = [], ?OfficePlace $place = null): ServiceBooking|OfficeRequest
    {
        $data = $this->fields($over);
        $data['seen'] = null;

        return OfficeRequests::ask($user, $place ?? $this->gulshan, $this->item, ['quantity' => (int) $data['quantity'], 'name' => $user->name, 'mobile' => $user->mobile, 'reference' => null] + $data)->refresh();
    }

    /** A booking of the boss for the office, begun. @param array<string, mixed> $over */
    private function begun(array $over = [], ?OfficePlace $place = null, ?User $user = null): ServiceBooking
    {
        $b = $this->wanted($user ?? $this->boss, $over, $place);
        Bookings::confirm((string) $b->business_id, $b->number, $b->business->owner);
        $b->refresh()->forceFill(['state' => ServiceBooking::STARTED, 'started_at' => now()])->save();

        return $b->refresh();
    }
}
