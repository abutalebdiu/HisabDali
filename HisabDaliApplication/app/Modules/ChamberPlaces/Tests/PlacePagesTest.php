<?php

namespace App\Modules\ChamberPlaces\Tests;

use App\Modules\ChamberFees\Models\ChamberFee;
use App\Modules\ChamberPlaces\Support\Places;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Support\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M76.04 The pages of a doctor with one chamber (as before) and with two. Added by hand (batch 45). */
class PlacePagesTest extends TestCase
{
    use PageWalk;
    use PlaceSetup;
    use RefreshDatabase;

    /** Every page on which a chamber can be chosen. */
    private const PAGES = ['chamber_serials.index', 'chamber_serials.book', 'chamber_serials.coming', 'chamber_serials.screen', 'chamber_serials.print', 'chamber_hours.index', 'chamber_hours.create', 'chamber_hours.day', 'chamber_fees.index', 'chamber_fees.unpaid', 'chamber_fees.take',
        'chamber_fee_rates.index', 'chamber_fee_rates.create', 'chamber_fee_rates.print', 'chamber_income.index', 'chamber_pay.index', 'expenses.create', 'expenses.index', 'reports.index'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    public function test_a_doctor_with_one_chamber_sees_nothing_new(): void
    {
        $this->rate();
        $this->sits(null, ['tue', 'wed'], '17:00', '21:00');
        $serial = $this->serial();
        $this->took($serial);
        $this->serial('old', 'waiting');

        foreach ([...array_map(fn (string $p) => route('panel.'.$p), self::PAGES), route('panel.chamber_serials.show', $serial)] as $url) {
            $html = (string) $this->whole($this->get($url))->getContent();
            // The one door to it is the line in the menu.
            $page = (string) preg_replace('#<a [^>]*href="[^"]*/panel/chamber_places"[^>]*>.*?</a>#s', '', $html);

            foreach (['name="place"', 'place=', 'chamber_places', 'সব চেম্বার', 'কোন চেম্বার', 'চেম্বার ধরে হিসাব'] as $word) {
                $this->assertStringNotContainsString($word, $page, $url);
            }
        }

        $this->whole($this->get(route('panel.chamber_places.index')))->assertSee('এখন আপনার একটাই চেম্বার');
        $this->get(route('panel.chamber_places.report'))->assertRedirect(route('panel.chamber_income.index', ['period' => 'this_month']));
        // A chamber in the address or a form changes nothing.
        $this->get(route('panel.chamber_serials.index', ['place' => (string) Str::uuid()]))->assertOk();
        $this->post(route('panel.chamber_serials.store'), ['day' => '2027-01-12', 'kind' => 'new', 'came' => 'here', 'place' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(0, ChamberSerial::query()->whereNotNull('place_id')->count());
    }

    public function test_from_one_to_two_on_the_pages(): void
    {
        $this->sits(null, ['tue'], '17:00', '21:00');
        $this->whole($this->get(route('panel.chamber_places.create')))->assertSee('এখনকার চেম্বারের নাম');
        $this->post(route('panel.chamber_places.store'), ['name' => 'রোড'])->assertSessionHasErrors('now');
        $this->post(route('panel.chamber_places.store'), ['now' => 'বাজার', 'name' => ''])->assertSessionHasErrors('name');
        $this->post(route('panel.chamber_places.store'), ['now' => 'বাজার', 'name' => 'রোড', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect(route('panel.chamber_places.index'));
        [$bazar, $road] = Places::all($this->chamber)->values()->all();
        $this->whole($this->get(route('panel.chamber_places.index')))->assertSee('বাজার')->assertSee('রোড')->assertSee('মঙ্গল')->assertSee('শুধু একটা চেম্বার দেখানোর ব্যবস্থা এখনো নেই');
        $this->whole($this->get(route('panel.chamber_places.create')))->assertDontSee('এখনকার চেম্বারের নাম');

        // He sits in the bazar now, so that one is proposed; who chose the other one keeps it, and is told.
        $this->whole($this->get(route('panel.chamber_serials.index')))->assertSee('name="place" value="'.$bazar->getKey().'"', false)->assertDontSee('ওখানে যান');
        $this->whole($this->get(route('panel.chamber_serials.index', ['place' => (string) $road->getKey()])))->assertSee('name="place" value="'.$road->getKey().'"', false)->assertSee('ওখানে যান');
        $this->get(route('panel.chamber_serials.book'))->assertSee('name="place" value="'.$road->getKey().'"', false);
        $this->get(route('panel.chamber_serials.coming', ['place' => 'all']))->assertOk();
        $this->get(route('panel.chamber_serials.index'))->assertSee('name="place" value="'.$bazar->getKey().'"', false);

        // Hours of the new chamber, in Bangla digits; the same time as the other one is refused with its name.
        $hours = ['weekdays' => ['tue'], 'from' => '১৮:০০', 'until' => '২০:০০', 'starts_on' => '২০২৭-০১-১২', 'place' => (string) $road->getKey()];
        $this->followingRedirects()->from(route('panel.chamber_hours.create'))->post(route('panel.chamber_hours.store'), $hours)->assertSee('বাজার-এ আগে থেকেই বসার কথা আছে');
        $this->post(route('panel.chamber_hours.store'), ['from' => '১০:০০', 'until' => '১৩:০০'] + $hours)->assertSessionHasNoErrors();
        $this->whole($this->get(route('panel.chamber_hours.index')))->assertSee('সকাল ১০:০০');

        // A fee for the road, one for all; somebody without a serial pays there.
        $this->post(route('panel.chamber_fee_rates.store'), ['kind' => 'new', 'amount' => '৫০০', 'starts_on' => '2027-01-01', 'place' => ''])->assertSessionHasNoErrors();
        $this->post(route('panel.chamber_fee_rates.store'), ['kind' => 'new', 'amount' => '৭০০', 'starts_on' => '2027-01-01', 'place' => (string) $road->getKey()])->assertSessionHasNoErrors();
        $this->whole($this->get(route('panel.chamber_fee_rates.index')))->assertSee('সব চেম্বারের জন্য')->assertSee('পুরোনো রোগী (রোড)');
        $this->whole($this->get(route('panel.chamber_fee_rates.print', ['place' => (string) $road->getKey()])))->assertSee('৭০০')->assertDontSee('৫০০');
        $this->whole($this->get(route('panel.chamber_fees.take', ['place' => (string) $road->getKey()])))->assertSee('৳৭০০.০০');
        $this->press(null, ['place' => (string) $road->getKey(), 'sure' => 1])->assertSessionHasNoErrors();
        $fee = ChamberFee::query()->with('serial')->firstOrFail();
        $this->assertSame([70000, (string) $road->getKey(), 'সিরিয়াল ১, রোড, ১২-০১-২০২৭'], [$fee->paid_paisa, $fee->serial->place_id, $fee->serial->plain('bn')]);
        $this->get(route('panel.chamber_places.index')); // the words "taken" are shown once
        $this->whole($this->get(route('panel.chamber_fees.index', ['place' => (string) $bazar->getKey()])))->assertDontSee('৳৭০০.০০');
        $this->whole($this->get(route('panel.chamber_fees.index', ['place' => 'all'])))->assertSee('৳৭০০.০০')->assertSee('রোড');

        // The queue of a chamber, its next one, and the screen of its waiting room.
        foreach ([$bazar, $road] as $place) {
            $this->post(route('panel.chamber_serials.store'), ['day' => '2027-01-12', 'kind' => 'new', 'came' => 'here', 'place' => (string) $place->getKey(), 'sure' => 1, 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        }

        $this->post(route('panel.chamber_serials.next'), ['day' => '2027-01-12', 'from' => '10:00', 'seen' => '', 'place' => (string) $road->getKey()])->assertSessionHasNoErrors();
        $this->assertSame(1, Serials::query($this->chamber)->where('state', 'in')->where('place_id', $road->getKey())->count());
        $this->get(route('panel.chamber_serials.screen', ['place' => (string) $road->getKey()]))->assertOk()->assertSee('রোড')->assertDontSee('বাজার');
        $this->get(route('panel.chamber_serials.print', ['place' => (string) $road->getKey()]))->assertOk()->assertSee('রোড')->assertDontSee('বাজার');
        $this->get(route('panel.chamber_serials.print'))->assertOk()->assertSee('রোড')->assertSee('বাজার');

        // To another day at the other chamber.
        $serial = Serials::query($this->chamber)->where('place_id', $bazar->getKey())->firstOrFail();
        $this->post(route('panel.chamber_serials.move', $serial), ['what' => 'move', 'day' => '২০২৭-০১-১৯', 'place' => (string) $road->getKey()])->assertSessionHasNoErrors();
        $this->assertSame((string) $road->getKey(), Serials::query($this->chamber)->where('day', '2027-01-19')->value('place_id'));

        // Off at one chamber only.
        $this->post(route('panel.chamber_hours.off'), ['day' => '2027-01-26', 'what' => 'off', 'why' => 'ছুটি', 'place' => (string) $road->getKey()])->assertSessionHasNoErrors();
        $this->whole($this->get(route('panel.chamber_hours.index')))->assertSee('বসবেন না (সকাল ১০:০০)')->assertDontSee('বসবেন না (বিকাল ৫:০০)');

        $this->put(route('panel.chamber_places.update', $road), ['name' => 'বাজার'])->assertSessionHasErrors('name');
        $this->put(route('panel.chamber_places.update', $road), ['name' => 'হাসপাতাল রোড', 'sort' => '১'])->assertSessionHasNoErrors();
        $this->followingRedirects()->from(route('panel.chamber_places.edit', $road))->post(route('panel.chamber_places.close', $road))->assertSee('সিরিয়াল এখনো শেষ হয়নি');
    }

    public function test_who_may_and_another_doctor(): void
    {
        $this->split();
        [$b, $r] = [(string) $this->bazar->getKey(), (string) $this->road->getKey()];
        $this->asChamberStaff('data_entry');
        $this->get(route('panel.chamber_places.index'))->assertForbidden();
        $this->post(route('panel.chamber_places.store'), ['name' => 'আরেক'])->assertForbidden();
        $this->post(route('panel.chamber_places.close', $this->road))->assertForbidden();
        $this->get(route('panel.chamber_places.report'))->assertForbidden();
        // Who works at the desk sees both chambers (said on the page of the chambers).
        $this->whole($this->get(route('panel.chamber_serials.index', ['place' => $r])))->assertSee('রোড')->assertSee('বাজার');

        $mine = $this->chamber;
        $this->signInOwner('doctor');
        $this->get(route('panel.chamber_places.edit', $this->road))->assertNotFound();
        $this->put(route('panel.chamber_places.update', $this->road), ['name' => 'x y'])->assertNotFound();
        $this->post(route('panel.chamber_places.close', $this->road))->assertNotFound();
        $this->get(route('panel.chamber_serials.index', ['place' => $b]))->assertOk()->assertDontSee('বাজার');
        $this->post(route('panel.chamber_places.store'), ['now' => 'একটা', 'name' => 'দুইটা'])->assertSessionHasNoErrors();
        // A chamber of somebody else is none here.
        $this->post(route('panel.chamber_serials.store'), ['day' => '2027-01-12', 'kind' => 'new', 'came' => 'here', 'place' => $b])->assertSessionHasErrors('place');
        $this->post(route('panel.chamber_fee_rates.store'), ['kind' => 'new', 'amount' => '500', 'starts_on' => '2027-01-01', 'place' => $b])->assertSessionHasErrors('place');
        $this->assertSame(['বাজার', 'রোড'], Places::all($mine)->pluck('name')->all());
    }

    public function test_an_assistant_of_one_chamber(): void
    {
        $this->whole($this->get(route('panel.chamber_pay.index')))->assertDontSee('name="place"', false);
        $this->split();
        $this->whole($this->get(route('panel.chamber_pay.index')))->assertSee('name="place"', false)->assertSee('সব চেম্বারের জন্য');
        $form = ['name' => 'নমুনা সহকারী', 'post' => 'chamber_assistant', 'from' => '2026-01-01', 'monthly' => '৬০০০', 'rate_from' => '2026-01-01'];
        $this->post(route('panel.chamber_pay.person.store'), $form + ['place' => (string) Str::uuid()])->assertSessionHasErrors('place');
        $this->post(route('panel.chamber_pay.person.store'), $form + ['place' => (string) $this->road->getKey()])->assertSessionHasNoErrors();
        $staff = MosqueStaff::query()->firstOrFail();
        $this->assertSame((string) $this->road->getKey(), $staff->place_id);
        $this->whole($this->get(route('panel.chamber_pay.person', $staff)))->assertSee('চেম্বার সহকারী · রোড');
        $this->put(route('panel.chamber_pay.person.update', $staff), $form + ['place' => ''])->assertSessionHasNoErrors();
        $this->assertNull($staff->refresh()->place_id);
        Staff::change($staff, ['name' => 'নমুনা সহকারী', 'post' => 'receptionist', 'from' => '2026-01-01']);
        $this->assertNull($staff->refresh()->place_id);
    }

    public function test_every_page_in_both_languages(): void
    {
        $this->split();
        $this->rate();
        $this->sits($this->bazar, ['tue', 'thu'], '17:00', '21:00');
        $this->sits($this->road, ['tue', 'wed'], '10:00', '13:00');
        $this->press(null, ['kind' => 'new', 'place' => (string) $this->bazar->getKey()]);
        $serial = Serials::query($this->chamber)->firstOrFail();

        foreach (['bn', 'en'] as $locale) {
            $this->doctor->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);
            $urls = [...array_map(fn (string $p) => route('panel.'.$p), self::PAGES), route('panel.chamber_places.index'), route('panel.chamber_places.create'), route('panel.chamber_places.edit', $this->road), route('panel.chamber_places.report'), route('panel.chamber_serials.show', $serial)];

            foreach ($urls as $url) {
                $this->whole($this->get($url));
            }

            $found = $this->walkPages([route('panel.chamber_places.index'), route('panel.chamber_places.report')], '#^/panel/chamber_places#', $locale, ['পরীক্ষার দোকান', $this->doctor->name, 'বাজার', 'রোড'], 30);
            $this->assertSame([], $found['faults']);
        }
    }
}
