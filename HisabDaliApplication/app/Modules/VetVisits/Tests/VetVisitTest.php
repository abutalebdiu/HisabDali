<?php

namespace App\Modules\VetVisits\Tests;

use App\Models\AuditLog;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetFees\Models\VetFee;
use App\Modules\VetFees\Support\VetFees;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Support\VetSettings;
use App\Modules\VetVisits\Support\VisitBills;
use App\Modules\VetVisits\Support\Visits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M78.02 Visits and fees through their pages: booking, coming, treatment, paper, bill, who may what. Added by hand (batch 45). */
class VetVisitTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpVet();
    }

    /** @param array<string, mixed> $more */
    private function press(array $animals, array $more = []): TestResponse
    {
        return $this->from(route('panel.vet_visits.create'))->post(route('panel.vet_visits.store'), $more + ['form_key' => (string) Str::uuid(), 'day' => '২০২৭-০১-১২', 'place' => 'clinic', 'animals' => array_map(fn ($a) => (string) $a->getKey(), $animals)]);
    }

    public function test_a_visit_from_coming_to_the_paper(): void
    {
        $med = $this->medicine('নমুনা সিরাপ');
        $cow = $this->animal('রহিম মিয়া', ['name' => 'লালি']);
        $this->press([$cow], ['says' => 'খাচ্ছে না', 'then' => ''])->assertSessionHasNoErrors()->assertRedirect(route('panel.vet_visits.show', $visit = VetVisit::query()->sole()));
        $this->assertSame([VetVisit::HERE, 1], [$visit->state, $visit->serial]);

        $id = (string) $cow->getKey();
        $this->put(route('panel.vet_visits.update', $visit), ['day' => '2027-01-12', 'place' => 'clinic', 'animals' => [$id], 'weights' => [$id => '২৫০.৫'], 'temperatures' => [$id => '১০২.৫'], 'says' => 'খাচ্ছে না', 'found' => 'গোপন কথা', 'treatment' => 'বিশ্রাম', 'vet_name' => 'ডা. নমুনা', 'vet_reg' => '১২৩৪',
            'medicines' => [['name' => 'নমুনা সিরাপ', 'how_much' => 'এক চামচ', 'how_often' => 'দুইবার', 'days' => '৫'], ['name' => ''], ['name' => 'নিজের কথার ওষুধ']], 'milk_days' => '৩', 'come_on' => '2027-01-17', 'then' => 'bill'])->assertSessionHasNoErrors()->assertRedirect(route('panel.vet_visits.bill', $visit));
        $visit = Visits::find($this->clinic, (string) $visit->getKey());
        $this->assertSame(VetVisit::DONE, $visit->state);
        $this->assertSame(['নমুনা সিরাপ', 'নিজের কথার ওষুধ'], $visit->medicines->pluck('name')->all());
        $this->assertSame([(string) $med->getKey(), null], $visit->medicines->pluck('item_id')->all());
        $this->assertSame([250.5, 102.5], [(float) $visit->animals[0]->pivot->weight_kg, (float) $visit->animals[0]->pivot->temperature]);
        // Advice takes nothing out of the stock, and none of its words is in the change log.
        $this->assertEqualsWithDelta(10.0, $this->inStore($med), 0.001);
        $this->assertDoesNotMatchRegularExpression('/গোপন|বিশ্রাম|সিরাপ|রহিম/u', json_encode(AuditLog::query()->where('event', 'like', 'health.vet.%')->get(['summary', 'changes', 'meta']), JSON_UNESCAPED_UNICODE));

        $paper = $this->whole($this->get(route('panel.vet_visits.paper', $visit)));
        $paper->assertSee('লালি')->assertSee('এক চামচ')->assertSee('ডা. নমুনা')->assertSee('১২৩৪')->assertSee('৩ দিন, ১৫')->assertDontSee('৳');
        // On the bill the advised medicine stands without a number: nothing is given by itself.
        $this->whole($this->get(route('panel.vet_visits.bill', $visit)))->assertSee('নমুনা সিরাপ')->assertDontSee('নিজের কথার ওষুধ');
    }

    public function test_a_booking_comes_on_its_day_or_not(): void
    {
        $cow = $this->animal();
        $this->press([$cow], ['day' => '2027-01-20'])->assertSessionHasNoErrors();
        $visit = VetVisit::query()->sole();
        $this->assertSame(VetVisit::BOOKED, $visit->state);
        $this->whole($this->get(route('panel.vet_visits.coming')))->assertSee('২০');
        // Comes earlier: the visit is of the day it happened.
        $this->post(route('panel.vet_visits.step', $visit), ['to' => 'here']);
        $this->assertSame([VetVisit::HERE, '2027-01-12'], [$visit->refresh()->state, $visit->day->toDateString()]);
        $this->get(route('panel.vet_visits.index'))->assertSee($visit->label());

        $this->press([$cow], ['then' => 'book']);
        $second = VetVisit::query()->where('serial', 2)->sole();
        $this->assertSame(VetVisit::BOOKED, $second->state);
        $this->post(route('panel.vet_visits.cancel', $second), ['cancel_why' => 'আসবে না'])->assertSessionHasNoErrors();
        $this->assertSame(VetVisit::CANCELLED, $second->refresh()->state);
        $this->whole($this->get(route('panel.vet_visits.show', $second)))->assertSee('আসবে না');
        $this->get(route('panel.vet_visits.edit', $second))->assertRedirect();
        $this->put(route('panel.vet_visits.update', $second), ['day' => '2027-01-12', 'place' => 'clinic', 'animals' => [(string) $cow->getKey()]])->assertSessionHasErrors('form');
    }

    public function test_what_a_visit_refuses(): void
    {
        $cow = $this->animal();
        $goat = $this->animal('করিম', ['species' => 'goat']);
        $this->press([])->assertSessionHasErrors('animals');
        $this->press([$cow, $goat])->assertSessionHasErrors('animals');
        $this->press([$cow], ['day' => '2026-10-01'])->assertSessionHasErrors('day');
        $this->press([$cow], ['day' => '2028-03-01'])->assertSessionHasErrors('day');
        $this->press([$cow], ['come_on' => '2027-01-12'])->assertSessionHasErrors('come_on');
        $this->press([$cow], ['place' => 'moon'])->assertSessionHasErrors('place');
        $this->press([$cow], ['temperatures' => [(string) $cow->getKey() => '৩']])->assertSessionHasErrors('temperatures.'.$cow->getKey());
        $this->press([$cow], ['medicines' => 'x', 'says' => ['y']])->assertSessionHasErrors(['medicines', 'says']);
        Animals::move($cow, 'dead');
        $this->press([$cow])->assertSessionHasErrors('animals');
        $this->assertSame(0, VetVisit::query()->count());
    }

    public function test_a_bill_through_the_page_with_bangla_digits(): void
    {
        $this->fee('clinic', 300);
        $med = $this->medicine();
        $visit = $this->visit($this->animal());
        $page = $this->whole($this->get(route('panel.vet_visits.bill', $visit)));
        $page->assertSee('name="fees[0][rate]"', false)->assertSee('value="৩০০"', false);
        $this->post(route('panel.vet_visits.bill.store', $visit), ['form_key' => (string) Str::uuid(), 'fees' => [['kind' => 'clinic', 'qty' => '১', 'rate' => '৩০০'], ['kind' => 'work', 'name' => 'ড্রেসিং', 'qty' => '১', 'rate' => '১৫০'], ['kind' => 'work', 'qty' => '1', 'rate' => '']], 'goods' => [2 => ['item_id' => (string) $med->getKey(), 'qty' => '২', 'rate' => ''], 3 => ['item_id' => '', 'qty' => '']], 'discount_type' => 'amount', 'discount_value' => '৫০', 'pay' => 'part', 'amount' => '৪০০', 'account_id' => $this->till()])->assertSessionHasNoErrors()->assertRedirect(route('panel.vet_visits.show', $visit));
        $this->assertSame([60000, 40000, 20000], array_values(array_intersect_key(VisitBills::figures($this->clinic, [$visit])[(string) $visit->getKey()], ['total' => 1, 'paid' => 1, 'open' => 1])));
        $this->whole($this->get(route('panel.vet_visits.show', $visit)))->assertSee('৳৬০০')->assertSee('৳২০০');
        $this->whole($this->get(route('panel.vet_visits.bills', ['tab' => 'owed'])))->assertSee($visit->label())->assertSee('৳২০০');
        $this->get(route('panel.vet_visits.bills', ['tab' => 'billed']))->assertSee($visit->label());
        $this->get(route('panel.vet_visits.bills'))->assertDontSee($visit->label());
        $this->get(route('panel.vet_visits.bill', $visit))->assertRedirect(route('panel.vet_visits.show', $visit));
        // Its day and animals stand; what was found may still be written.
        $id = [(string) $visit->animals()->sole()->getKey()];
        $this->put(route('panel.vet_visits.update', $visit), ['day' => '2027-01-11', 'place' => 'clinic', 'animals' => $id])->assertSessionHasErrors('form');
        $this->put(route('panel.vet_visits.update', $visit), ['day' => '2027-01-12', 'place' => 'clinic', 'animals' => $id, 'found' => 'ভালো আছে'])->assertSessionHasNoErrors();
        $this->assertSame('ভালো আছে', $visit->refresh()->found);

        // A good without a number is asked about, not left out quietly.
        $next = $this->visit($this->animal('করিম'));
        $this->post(route('panel.vet_visits.bill.store', $next), ['form_key' => (string) Str::uuid(), 'pay' => 'now', 'fees' => [['kind' => 'clinic', 'qty' => '1', 'rate' => '300']], 'goods' => [['item_id' => (string) $med->getKey(), 'qty' => '']]])->assertSessionHasErrors('goods.0.qty');
    }

    public function test_fees_are_set_by_the_owner_alone(): void
    {
        $this->whole($this->get(route('panel.vet_fees.index')))->assertSee(__('vet_fees.none'));
        $post = fn (array $d) => $this->from(route('panel.vet_fees.create'))->post(route('panel.vet_fees.store'), $d + ['starts_on' => '২০২৭-০১-০১']);
        $post(['kind' => 'clinic', 'amount' => '৩০০'])->assertSessionHasNoErrors();
        $post(['kind' => 'clinic', 'amount' => '350'])->assertSessionHasErrors('starts_on');
        $post(['kind' => 'work', 'amount' => '500'])->assertSessionHasErrors('name');
        $post(['kind' => 'again', 'amount' => '0'])->assertSessionHasErrors('within_days');
        $post(['kind' => 'work', 'name' => 'অপারেশন', 'amount' => '১৫০০'])->assertSessionHasNoErrors();
        $post(['kind' => 'work', 'name' => 'অপারেশন', 'species' => 'dog', 'amount' => '2500'])->assertSessionHasNoErrors();
        $this->assertSame(30000, VetFees::pick(VetFees::on($this->clinic, '2027-01-12'), 'clinic', 'cow')->amount_paisa);
        $this->assertNull(VetFees::pick(VetFees::on($this->clinic, '2026-12-31'), 'clinic', 'cow'));
        $this->whole($this->get(route('panel.vet_fees.paper')))->assertSee('অপারেশন (কুকুর)')->assertSee('৳২,৫০০');
        $fee = VetFee::query()->where('kind', 'clinic')->sole();
        $this->whole($this->get(route('panel.vet_fees.edit', $fee)))->assertSee('value="৩০০"', false);
        $this->delete(route('panel.vet_fees.destroy', $fee))->assertRedirect();
        $this->assertSame(2, VetFee::query()->count());

        $this->put(route('panel.vet_visits.settings.save'), ['vet_name' => 'ডা. নমুনা', 'vet_reg' => 'ক-১২', 'paper_words' => 'সকাল ৯টা থেকে'])->assertSessionHasNoErrors();
        $this->assertSame('ক-১২', VetSettings::of($this->clinic->refresh())['vet_reg']);
        $this->whole($this->get(route('panel.vet_visits.create', ['owner' => $this->animal()->party_id])))->assertSee('ডা. নমুনা');

        $this->asVetStaff('data_entry');
        $this->get(route('panel.vet_fees.index'))->assertForbidden();
        $this->get(route('panel.vet_visits.settings'))->assertForbidden();
    }

    public function test_who_may_what_and_another_clinic(): void
    {
        $visit = $this->visit($this->animal());
        $booked = $this->visit($this->animal('করিম'), ['booked' => true]);
        $this->asVetStaff('data_entry');
        $this->get(route('panel.vet_visits.bill', $visit))->assertOk();
        // One that has begun is taken back by who sets the fees; a booking by who writes it.
        $this->post(route('panel.vet_visits.cancel', $visit))->assertForbidden();
        $this->post(route('panel.vet_visits.cancel', $booked))->assertRedirect();
        $this->asVetStaff('data_entry', ['core.sales.sale.create']);
        $this->get(route('panel.vet_visits.show', $visit))->assertOk()->assertDontSee(route('panel.vet_visits.bill', $visit));
        $this->post(route('panel.vet_visits.bill.store', $visit), [])->assertForbidden();
        $this->asVetStaff('data_entry', ['health.vet.visit.record']);
        $this->get(route('panel.vet_visits.show', $visit))->assertOk();
        $this->post(route('panel.vet_visits.store'), [])->assertForbidden();
        $this->post(route('panel.vet_visits.free', $visit))->assertForbidden();

        $this->signInOwner('vet');
        foreach (['show', 'edit', 'bill', 'paper'] as $page) {
            $this->get(route('panel.vet_visits.'.$page, $visit))->assertNotFound();
        }
        $this->post(route('panel.vet_visits.free', $visit))->assertNotFound();
    }

    public function test_every_page_in_english(): void
    {
        $this->fee('clinic', 300);
        $this->fee('work', 500, ['name' => 'Dressing']);
        $cow = $this->animal('Rahim', ['age_n' => 2, 'age_unit' => 'year', 'sex' => 'female', 'breed' => 'Local']);
        $visit = $this->visit($cow, ['place' => 'farm', 'km' => '4', 'medicines' => [['name' => 'Sample', 'days' => 2]], 'meat_days' => 7, 'found' => 'x', 'come_on' => '2027-01-14']);
        $booked = $this->visit($cow, ['day' => '2027-01-15']);
        $this->vet->forceFill(['locale' => 'en'])->save();
        app()->setLocale('en');
        $pages = [route('panel.vet_animals.index'), route('panel.vet_animals.create'), route('panel.vet_animals.create', ['party' => $cow->party_id, 'then' => 'visit']), route('panel.vet_animals.show', $cow), route('panel.vet_animals.edit', $cow), route('panel.vet_fees.index'), route('panel.vet_fees.create', ['kind' => 'farm']), route('panel.vet_fees.paper'),
            route('panel.vet_visits.index'), route('panel.vet_visits.coming'), route('panel.vet_visits.create'), route('panel.vet_visits.create', ['q' => 'Rahim']), route('panel.vet_visits.create', ['q' => 'nobody']), route('panel.vet_visits.create', ['owner' => $cow->party_id]), route('panel.vet_visits.show', $visit), route('panel.vet_visits.show', $booked), route('panel.vet_visits.edit', $visit), route('panel.vet_visits.paper', $visit), route('panel.vet_visits.bill', $visit), route('panel.vet_visits.bills'), route('panel.vet_visits.settings')];

        foreach ($pages as $page) {
            $html = (string) $this->whole($this->get($page))->getContent();
            $this->assertDoesNotMatchRegularExpression('/ভিজিট|পশু|মালিক/u', strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', $html)), $page);
        }
    }
}
