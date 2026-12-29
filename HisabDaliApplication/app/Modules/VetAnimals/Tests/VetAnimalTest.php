<?php

namespace App\Modules\VetAnimals\Tests;

use App\Models\AuditLog;
use App\Modules\Parties\Models\Party;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetAnimals\Support\Animals;
use App\Modules\VetAnimals\Support\VetException;
use App\Modules\VetVisits\Tests\VetSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M78.01 Animals and owners: writing, age, search, dead or sold, who may what, another business. Added by hand (batch 45). */
class VetAnimalTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpVet();
    }

    /** @param array<string, mixed> $more */
    private function press(array $more = []): TestResponse
    {
        return $this->from(route('panel.vet_animals.create'))->post(route('panel.vet_animals.store'), $more + ['form_key' => (string) Str::uuid(), 'owner_name' => 'রহিম মিয়া', 'owner_mobile' => '০১৭১২-৩৪৫৬৭৮', 'species' => 'cow', 'count' => '১', 'name' => 'লালি']);
    }

    public function test_an_animal_and_its_owner_are_written_in_one_form(): void
    {
        $key = (string) Str::uuid();
        $this->press(['form_key' => $key, 'age_n' => '২', 'age_unit' => 'year', 'tag' => 'BD-৪৫'])->assertRedirect()->assertSessionHasNoErrors();
        $this->press(['form_key' => $key]);
        $animal = VetAnimal::query()->sole();
        $this->assertSame(['রহিম মিয়া', '+8801712345678'], [$animal->party->name, $animal->party->mobile]);
        $this->assertContains('customer', $animal->party->roleKeys());
        $this->assertSame(['2025-01-12', true], [$animal->born_on->toDateString(), $animal->born_about]);
        $this->assertSame('প্রায় ২ বছর', $animal->ageText());
        $this->assertSame('about 2 years', $animal->ageText(null, 'en'));
        $this->assertSame('লালি (গরু)', $animal->label());

        // A second animal of the same owner by the mobile; another name with this number is asked about.
        $this->press(['name' => '', 'species' => 'chicken', 'count' => '২০০'])->assertSessionHasNoErrors();
        $this->assertSame('মুরগি, ২০০টি', VetAnimal::query()->where('species', 'chicken')->sole()->label());
        $this->press(['owner_name' => 'করিম'])->assertSessionHasErrors('same_person');
        $this->assertSame(1, Party::query()->where('mobile', '+8801712345678')->count());
        // No name of the owner and no number in the change log.
        $this->assertDoesNotMatchRegularExpression('/রহিম|1712345678/u', json_encode(AuditLog::query()->where('event', 'like', 'health.vet.%')->get(['summary', 'changes', 'meta']), JSON_UNESCAPED_UNICODE));
    }

    public function test_what_the_form_refuses(): void
    {
        $this->press(['species' => 'other'])->assertSessionHasErrors('species_word');
        $this->press(['species' => 'dragon'])->assertSessionHasErrors('species');
        $this->press(['count' => '0'])->assertSessionHasErrors('count');
        $this->press(['age_n' => '900', 'age_unit' => 'year'])->assertSessionHasErrors('age_n');
        $this->press(['born_on' => '2027-02-01'])->assertSessionHasErrors('born_on');
        $this->press(['owner_name' => '', 'owner_mobile' => ''])->assertSessionHasErrors('owner_name');
        $this->press(['species' => ['cow'], 'name' => ['x']])->assertSessionHasErrors(['species', 'name']);
        $this->assertSame(0, VetAnimal::query()->count());
    }

    public function test_the_age_is_worked_out_and_a_guess_does_not_drift(): void
    {
        $born = fn (?string $day) => $this->animal('রহিম মিয়া', ['born_on' => $day])->ageText();
        $this->assertNull($born(null));
        $this->assertSame('১২ দিন', $born('2026-12-31'));
        $this->assertSame('৩ মাস', $born('2026-10-01'));
        $this->assertSame('২ বছর ৩ মাস', $born('2024-10-01'));

        $about = $this->animal('রহিম মিয়া', ['age_n' => 2, 'age_unit' => 'year', 'name' => 'লালি']);
        Carbon::setTestNow(Carbon::parse('2027-08-12 11:00', 'Asia/Dhaka')->utc());
        [$n, $unit] = Animals::aboutOf($about);
        $this->assertSame([2, 'year'], [$n, $unit]);
        $same = Animals::save($this->clinic, $about, ['species' => 'cow', 'count' => 1, 'name' => 'লালি', 'age_n' => $n, 'age_unit' => $unit], $this->by());
        $this->assertSame('2025-01-12', $same->born_on->toDateString());
        // After its death it grows no older.
        $dead = Animals::move($same, 'dead', '2027-03-01');
        Carbon::setTestNow(Carbon::parse('2031-01-12 11:00', 'Asia/Dhaka')->utc());
        $this->assertSame('প্রায় ২ বছর', $dead->ageText());
    }

    public function test_the_owner_can_be_changed_only_before_the_first_visit(): void
    {
        $animal = $this->animal();
        $other = $this->animal('করিম')->party_id;
        $facts = ['species' => 'cow', 'count' => 1, 'party_id' => (string) $other];
        $this->assertSame((string) $other, (string) Animals::save($this->clinic, $animal, $facts, $this->by())->party_id);
        $this->visit($animal->refresh());

        try {
            Animals::save($this->clinic, $animal, ['party_id' => (string) $this->animal('সালাম')->party_id] + $facts, $this->by());
            $this->fail('owner changed');
        } catch (VetException $e) {
            $this->assertSame('owner_kept', $e->reason);
        }
        $this->expectException(TailorException::class);
        Animals::save($this->clinic, null, ['form_key' => (string) Str::uuid(), 'party_id' => (string) Str::uuid(), 'species' => 'cow'], $this->by());
    }

    public function test_it_is_found_by_owner_mobile_tag_and_name(): void
    {
        $this->press(['tag' => 'BD-45']);
        $this->press(['owner_name' => 'করিম শেখ', 'owner_mobile' => '01811111111', 'name' => 'টমি', 'species' => 'dog', 'tag' => '']);
        $names = fn (array $f) => Animals::search($this->clinic, $f)->pluck('name')->sort()->values()->all();
        $this->assertSame(['লালি'], $names(['q' => 'রহিম']));
        $this->assertSame(['লালি'], $names(['q' => '৩৪৫৬৭৮']));
        $this->assertSame(['লালি'], $names(['q' => 'bd-৪৫']));
        $this->assertSame(['টমি'], $names(['q' => 'টমি']));
        $this->assertSame(['টমি'], $names(['species' => 'dog']));
        $this->assertSame([], $names(['q' => '%']));

        $page = $this->whole($this->get(route('panel.vet_animals.index', ['q' => '01712345678'])));
        $page->assertSee('লালি')->assertDontSee('করিম শেখ')->assertDontSee('+8801712345678');
        $this->assertStringNotContainsString('01811111111', (string) $this->get(route('panel.vet_animals.create', ['q' => 'করিম']))->assertSee('করিম শেখ')->getContent());
    }

    public function test_dead_sold_and_here_again(): void
    {
        $animal = $this->animal();
        $this->post(route('panel.vet_animals.state', $animal), ['state' => 'sold', 'state_on' => '২০২৭-০১-১০'])->assertSessionHasNoErrors();
        $this->assertSame(['sold', '2027-01-10'], [$animal->refresh()->state, $animal->state_on->toDateString()]);
        $this->assertCount(0, Animals::ofOwner($this->clinic, (string) $animal->party_id));
        $this->get(route('panel.vet_animals.index'))->assertDontSee(route('panel.vet_animals.show', $animal));
        $this->get(route('panel.vet_animals.index', ['state' => 'sold']))->assertSee(route('panel.vet_animals.show', $animal));
        $this->post(route('panel.vet_animals.state', $animal), ['state' => 'dead', 'state_on' => '2027-01-13'])->assertSessionHasErrors('state_on');
        $this->post(route('panel.vet_animals.state', $animal), ['state' => 'here']);
        $this->assertTrue($animal->refresh()->isHere());
        $this->assertNull($animal->state_on);
    }

    public function test_who_may_what_and_another_clinic(): void
    {
        $animal = $this->animal();
        $this->asVetStaff('data_entry', ['health.vet.animal.manage']);
        $this->get(route('panel.vet_animals.show', $animal))->assertOk();
        $this->get(route('panel.vet_animals.create'))->assertForbidden();
        $this->post(route('panel.vet_animals.state', $animal), ['state' => 'dead'])->assertForbidden();

        $this->signInOwner('vet');
        $this->get(route('panel.vet_animals.show', $animal))->assertNotFound();
        $this->put(route('panel.vet_animals.update', $animal), ['species' => 'cow', 'count' => 1])->assertNotFound();
        $this->post(route('panel.vet_animals.store'), ['form_key' => (string) Str::uuid(), 'party_id' => (string) $animal->party_id, 'species' => 'cow', 'count' => 1])->assertSessionHasErrors('party_id');
        // A shop has no clinic.
        $this->signInOwner('retail');
        $this->assertContains($this->get(route('panel.vet_animals.index'))->getStatusCode(), [302, 403, 404]);
    }
}
