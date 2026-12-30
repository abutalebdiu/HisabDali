<?php

namespace App\Modules\ServiceOffices\Tests;

use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\AccountSecurity\Support\DeletionBlocked;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Support\OfficePeople;
use App\Modules\ServiceOffices\Support\OfficeRules;
use App\Modules\ServiceOffices\Support\Offices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M81.16 People of an office: the invite says nothing of a person, who goes sees nothing more, there is always somebody who manages. Added by hand (batch 48). */
class OfficePeopleTest extends TestCase
{
    use OfficeTestSetup;
    use RefreshDatabase;

    public function test_an_office_is_opened_and_somebody_invited_with_bangla_digits(): void
    {
        $new = $this->somebody('নতুন মানুষ', '+8801755000010');
        $this->asBuyer($this->buyer)->post(route('account.service_offices.store'), ['name' => 'সবুজ স্কুল', 'kind' => 'school', 'approval' => 'above', 'approval_above' => '৫,০০০', 'bin' => '০০১২৩৪৫৬৭-০১০১'])->assertSessionHasNoErrors();
        $school = ServiceOffice::query()->where('name', 'সবুজ স্কুল')->sole();
        $this->assertSame([500000, '001234567-0101'], [$school->approval_above_paisa, $school->bin]);
        $this->post(route('account.service_offices.people.store', $school), ['mobile' => '০১৭৫৫০০০০১০', 'rights' => ['ask', 'pay']])->assertSessionHasNoErrors();
        $this->get(route('account.service_offices.people.index', $school))->assertOk()->assertSee('শেষে ০০১০')->assertDontSee('নতুন মানুষ')->assertDontSee('1755000010');
        $this->post(route('account.service_offices.people.store', $school), ['mobile' => '01755000010', 'rights' => ['ask']])->assertSessionHasErrors('mobile');
        $this->post(route('account.service_offices.people.store', $school), ['mobile' => '01755999999', 'rights' => ['ask']])->assertSessionHasErrors(['mobile' => 'এই নম্বরে HisabDali account নেই। তিনি account খুললে আবার ডাকুন।']);
        $this->post(route('account.service_offices.people.store', $school), ['mobile' => '01755000010'])->assertSessionHasErrors('rights');

        $invite = OfficePerson::query()->where('user_id', $new->id)->sole();
        // Not in it before the own yes.
        $this->asBuyer($new)->get(route('account.service_offices.show', $school))->assertNotFound();
        $this->get(route('account.service_offices.index'))->assertOk()->assertSee('সবুজ স্কুল');
        $this->asBuyer($this->clerk)->post(route('account.service_offices.people.accept', $invite))->assertNotFound();
        $this->asBuyer($new)->post(route('account.service_offices.people.accept', $invite))->assertRedirect(route('account.service_offices.show', $school));
        $this->get(route('account.service_offices.bills', $school))->assertOk();
        $this->get(route('account.service_offices.people.index', $school))->assertForbidden();
        $this->get(route('account.service_offices.edit', $school))->assertForbidden();
        $this->post(route('account.service_offices.close', $school))->assertForbidden();
        $this->assertSame(0, DB::table('service_office_people')->whereRaw("row_to_json(service_office_people)::text like '%1755000010%'")->count());
        $this->assertSame(0, DB::table('audit_logs')->whereRaw("row_to_json(audit_logs)::text like '%1755000010%'")->count());
    }

    public function test_who_is_taken_off_sees_nothing_more_and_the_bookings_go_on(): void
    {
        Offices::update($this->boss, $this->office, ['approval_above_paisa' => 100000]);
        $bill = $this->done($this->begun(user: $this->clerk));
        $own = $this->booking(['slot' => '14-16'], $this->clerk);
        $waits = $this->wanted($this->clerk, ['quantity' => '3', 'slot' => '16-18']);
        $b = $bill->booking;
        $this->asBuyer($this->clerk)->get(route('services.booking', $b->number))->assertOk();
        $person = OfficePerson::query()->where('user_id', $this->clerk->id)->sole();
        $this->asBuyer($this->boss)->delete(route('account.service_offices.people.destroy', [$this->office, $person]))->assertSessionHasNoErrors();

        foreach ([route('services.booking', $b->number), route('account.service_offices.show', $this->office), route('account.service_offices.bookings.show', [$this->office, $b->number])] as $url) {
            $this->asBuyer($this->clerk)->get($url)->assertNotFound();
        }

        $this->get(route('services.booking', $own->number))->assertOk();
        $this->get(route('account.bookings'))->assertOk()->assertDontSee('আলো ট্রেডিং');
        $b->refresh();
        $this->assertSame([(string) $this->boss->id, (string) $this->clerk->id, 'রহমান সাহেব', '+8801755000001'], [$b->user_id, $b->office_asked_by, $b->buyer_name, $b->buyer_mobile]);
        $this->assertSame([(string) $this->boss->id, 'taken_back'], [(string) $bill->refresh()->user_id, $waits->refresh()->state]);
        $this->asBuyer($this->boss)->get(route('services.booking', $b->number))->assertOk();
        $this->assertSame((string) $this->clerk->id, (string) $own->refresh()->user_id);
    }

    public function test_people_see_the_bookings_of_the_office_and_never_the_own_ones_of_each_other(): void
    {
        $own = $this->booking(['slot' => '14-16'], $this->boss);
        $ours = $this->wanted($this->boss);
        $this->asBuyer($this->head)->get(route('account.service_offices.bookings.index', $this->office))->assertOk()->assertSee(\App\Support\Display::digits($ours->number))->assertDontSee(\App\Support\Display::digits($own->number));
        $this->get(route('account.service_offices.bookings.show', [$this->office, $own->number]))->assertNotFound();
        // Who may only ask sees the own ones of the office.
        $this->asBuyer($this->clerk)->get(route('account.service_offices.bookings.index', $this->office))->assertOk()->assertDontSee(\App\Support\Display::digits($ours->number));
        $this->get(route('account.service_offices.bills', $this->office))->assertForbidden();
    }

    public function test_there_is_always_somebody_who_manages(): void
    {
        $mine = OfficePerson::query()->where('user_id', $this->boss->id)->sole();
        $this->asBuyer($this->boss)->post(route('account.service_offices.leave', $this->office))->assertSessionHasErrors('office');
        $this->put(route('account.service_offices.people.update', [$this->office, $mine]), ['rights' => ['ask']])->assertSessionHasErrors('office');

        try {
            AccountDeletion::request($this->boss, 'web', null);
            $this->fail('An office without anybody to manage it.');
        } catch (DeletionBlocked $e) {
            $this->assertStringContainsString('আলো ট্রেডিং', $e->getMessage());
        }

        $head = OfficePerson::query()->where('user_id', $this->head->id)->sole();
        $this->put(route('account.service_offices.people.update', [$this->office, $head]), ['rights' => ['approve', 'manage']])->assertSessionHasNoErrors();
        $b = $this->wanted($this->boss);
        $request = AccountDeletion::request($this->boss, 'web', null);
        $this->travel(31)->days();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $b->refresh();
        // The booking of the office is not cancelled, only its time has gone; the head has it, nothing of the boss is left in it.
        $this->assertSame([ServiceBooking::REQUESTED, (string) $this->head->id, 'হেড স্যার', null], [$b->state, $b->user_id, $b->buyer_name, $b->office_asked_by]);
        $this->assertNull(OfficeRules::person((string) $this->boss->id, (string) $this->office->id));
    }

    public function test_closing_waits_for_bookings_and_then_everybody_may_go(): void
    {
        $b = $this->wanted($this->boss);
        $this->asBuyer($this->boss)->post(route('account.service_offices.close', $this->office))->assertSessionHasErrors('office');
        \App\Modules\ServiceBookings\Support\Bookings::cancel($this->boss, $b->number);
        $this->post(route('account.service_offices.close', $this->office))->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->office->refresh()->state);
        $this->get(route('account.service_offices.show', $this->office))->assertOk()->assertSee('এই অফিস বন্ধ');
        $this->assertNull(OfficePeople::whyNot($this->boss));
        $this->ask()->assertSessionHasErrors('for');
        $this->assertSame(0, ServiceBill::query()->count());
    }
}
