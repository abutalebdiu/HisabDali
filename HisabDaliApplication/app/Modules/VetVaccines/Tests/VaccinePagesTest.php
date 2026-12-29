<?php

namespace App\Modules\VetVaccines\Tests;

use App\Models\Schedule;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\VetVaccines\Models\VetVaccine;
use App\Modules\VetVaccines\Models\VetVaccineKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M78.03 The pages: from the animal to the next day and the sale, the own list with its drafts, who may see and press what, in both languages. Added by hand (batch 45). */
class VaccinePagesTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;
    use VetSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClinic();
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function form(array $data = []): array
    {
        return $data + ['form_key' => (string) Str::uuid(), 'name' => 'এফএমডি', 'given_on' => '2027-01-20'];
    }

    public function test_from_the_animal_to_the_next_day_and_the_sale(): void
    {
        $this->get('/panel/vet_vaccines')->assertOk()->assertSee('এখনো কোনো টিকা লেখা হয়নি');
        $cow = $this->animal();
        $good = $this->good();
        $lot = 'lot:'.DB::table('lots')->where('item_id', $good->item_id)->value('id');
        $this->get('/panel/vet_vaccines/create')->assertOk()->assertSee('করিম মিয়া');
        $this->get('/panel/vet_vaccines/create?q=নেই')->assertOk()->assertDontSee('করিম মিয়া');
        $this->get('/panel/vet_vaccines/create?animal='.$cow->id)->assertOk()->assertSee('এফএমডি টিকা · লট L1');
        $this->post('/panel/vet_vaccines', $this->form(['name' => null, 'animals' => [(string) $cow->id]]))->assertSessionHasErrors('name');
        $this->post('/panel/vet_vaccines', $this->form())->assertSessionHasErrors('animals');
        $this->post('/panel/vet_vaccines', $this->form(['animals' => [(string) $cow->id], 'next_on' => '2027-01-01']))->assertSessionHasErrors('next_on');
        $this->post('/panel/vet_vaccines', $this->form(['animals' => [(string) $cow->id], 'name' => '', 'stock' => $lot, 'next_on' => '2027-02-15']))->assertSessionHasNoErrors()->assertRedirect();
        $row = VetVaccine::query()->where('state', 'given')->sole();
        $this->get('/panel/vet_vaccines/'.$row->id)->assertOk()->assertSee('১৫-০২-২০২৭')->assertSee('বিক্রি এখনো লেখা হয়নি');
        $this->get('/panel/vet_vaccines')->assertOk()->assertSee('স্টক থেকে দেওয়া, এখনো বিক্রি লেখা হয়নি: ১টি')->assertSee('লালি (গরু)');
        $this->get('/panel/vet_vaccines/'.$row->id.'/sell')->assertOk()->assertSee('১২০');
        $sell = ['rows' => [(string) $row->id => ['on' => 1, 'qty' => '১', 'rate' => '১৫০']], 'day' => '2027-01-20', 'pay' => 'part'];
        $this->post('/panel/vet_vaccines/'.$row->id.'/sell', $sell)->assertSessionHasErrors('amount');
        $this->post('/panel/vet_vaccines/'.$row->id.'/sell', ['rows' => []] + $sell + ['amount' => '1'])->assertSessionHasErrors('rows');
        $this->post('/panel/vet_vaccines/'.$row->id.'/sell', $sell + ['amount' => '১০০'])->assertSessionHasNoErrors();
        $this->assertSame([10000, 5000], [$this->onAccount('1010'), $this->onAccount('1100')]);
        $this->get('/panel/vet_vaccines/'.$row->id.'/sell')->assertNotFound();
        $this->delete('/panel/vet_vaccines/'.$row->id)->assertSessionHas('error');

        // The next day is answered from the list; another one is called off and comes back.
        $next = VetVaccine::query()->where('state', 'planned')->sole();
        $this->clockAt('2027-02-15 09:00');
        $this->get('/panel/vet_vaccines/create?planned='.$next->id)->assertOk()->assertSee('value="এফএমডি টিকা"', false);
        $this->post('/panel/vet_vaccines', $this->form(['animals' => [(string) $cow->id], 'planned' => (string) $next->id, 'name' => 'এফএমডি টিকা', 'given_on' => '2027-02-15', 'next_on' => '2027-06-15']))->assertSessionHasNoErrors();
        $third = VetVaccine::query()->where('state', 'planned')->sole();
        $this->post('/panel/vet_vaccines/'.$third->id.'/move', ['due_on' => '2027-02-01'])->assertSessionHasErrors('due_on');
        $this->post('/panel/vet_vaccines/'.$third->id.'/move', ['due_on' => '2027-06-20'])->assertSessionHasNoErrors();
        $this->post('/panel/vet_vaccines/'.$third->id.'/drop')->assertSessionHas('success');
        $this->get('/panel/vet_vaccines/'.$third->id)->assertOk()->assertSee('দিনটা ফিরিয়ে আনুন');
        $this->post('/panel/vet_vaccines/'.$third->id.'/restore')->assertSessionHas('success');
        $this->get('/panel/vet_vaccines/card/'.$cow->id)->assertOk()->assertSee('টিকার কার্ড')->assertSee('২০-০৬-২০২৭')->assertDontSee('01711111111');

        // The common list of days knows it and leads to its own page.
        $this->clockAt('2027-06-20 09:00');
        // The night job writes days that were too far ahead before.
        ScheduleEngine::generate(Schedule::query()->findOrFail($third->fresh()->schedule_id));
        $this->get('/panel/tasks')->assertOk()->assertSee('/panel/vet_vaccines/'.$third->id, false);

        // No name of a vaccine in the change log.
        $this->assertSame(0, DB::table('audit_logs')->where('subject_type', 'vet_vaccine')->whereRaw("audit_logs::text like '%এফএমডি%'")->count());
    }

    public function test_the_own_list_and_a_draft_with_its_source(): void
    {
        $this->get('/panel/vet_vaccine_kinds')->assertOk()->assertSee('এখনো কিছু লেখা হয়নি');
        $this->post('/panel/vet_vaccine_kinds', ['name' => 'কৃমি টিকা', 'species' => 'goat', 'again_n' => '৬', 'again_unit' => 'month'])->assertSessionHasNoErrors();
        $this->post('/panel/vet_vaccine_kinds', ['name' => 'কৃমি  টিকা', 'species' => 'goat', 'again_n' => '৩', 'again_unit' => 'month'])->assertSessionHasErrors('name');
        $kind = VetVaccineKind::query()->sole();
        $this->put('/panel/vet_vaccine_kinds/'.$kind->id, ['name' => 'কৃমি টিকা', 'species' => '', 'again_n' => '1', 'again_unit' => 'year'])->assertSessionHasNoErrors();
        $this->get('/panel/vet_vaccine_kinds')->assertOk()->assertSee('প্রতি ১ বছরে')->assertSee('সব পশু');

        $this->get('/panel/vet_vaccine_kinds/draft/cow')->assertOk()->assertSee('dls.rangpursadar.rangpur.gov.bd')->assertSee('প্রতি ৪ মাসে');
        $this->assertSame(1, VetVaccineKind::query()->count());
        $this->post('/panel/vet_vaccine_kinds/draft/cow', [])->assertSessionHasErrors('lines');
        $this->post('/panel/vet_vaccine_kinds/draft/cow', ['lines' => ['0']])->assertSessionHasNoErrors();
        $this->post('/panel/vet_vaccine_kinds/draft/cow', ['lines' => ['0', '1']])->assertSessionHasNoErrors();
        $this->assertSame(3, VetVaccineKind::query()->count());
        $this->assertStringContainsString('dls.', (string) VetVaccineKind::query()->where('species', 'cow')->first()->note);
        $this->get('/panel/vet_vaccine_kinds/draft/dragon')->assertNotFound();
        $this->delete('/panel/vet_vaccine_kinds/'.$kind->id)->assertRedirect();
        $this->assertSame(2, VetVaccineKind::query()->count());
    }

    public function test_who_may_see_and_press(): void
    {
        $row = $this->given($this->animal(), ['next_on' => '2027-02-10'])[0];
        $this->signInStaff($this->clinic, 'viewer');
        $this->get('/panel/vet_vaccines')->assertOk()->assertSee('করিম মিয়া')->assertDontSee('01711111111')->assertDontSee('vet_sms/consent');
        $this->get('/panel/vet_vaccines/'.$row->id)->assertOk();
        foreach (['/panel/vet_vaccines/create', '/panel/vet_sms', '/panel/vet_vaccine_kinds/create'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->delete('/panel/vet_vaccines/'.$row->id)->assertForbidden();
        $this->post('/panel/vet_sms/consent/'.$row->animal->party_id, ['yes' => 1])->assertForbidden();

        // Another kind of business has no such pages.
        $this->owner('retail');
        $this->get('/panel/vet_vaccines')->assertRedirect();
    }

    public function test_every_page_in_both_languages(): void
    {
        $cow = $this->animal('Karim', ['name' => 'Lali']);
        $good = $this->good('Vaccine A');
        $row = $this->given($cow, ['name' => null, 'stock' => 'lot:'.DB::table('lots')->where('item_id', $good->item_id)->value('id'), 'next_on' => '2027-01-20'] + ['given_on' => '2027-01-10'])[0];
        $this->given($cow, ['name' => 'Vaccine B', 'given_on' => '2026-12-01', 'next_on' => '2027-01-15']);
        $this->clinic->forceFill(['name' => 'Sample clinic'])->save();
        $starts = ['/panel/vet_vaccines', '/panel/vet_vaccines/'.$row->id, '/panel/vet_vaccine_kinds', '/panel/vet_sms', '/panel/feed_goods', '/panel/expiry_watch', '/panel/licences'];

        foreach (['bn', 'en'] as $locale) {
            // The SMS is in the language of the papers of the clinic.
            $this->clinic->forceFill(['settings' => ['document_language' => $locale] + (array) $this->clinic->settings])->save();
            $walk = $this->walkPages($starts, '#^/panel/(vet_vaccines|vet_vaccine_kinds|vet_sms|feed_goods|expiry_watch|licences)#', $locale, ['Karim', 'Lali', 'Sample clinic', 'Vaccine A', 'Vaccine B'], 90);
            $this->assertSame([], $walk['faults'], $locale);
            $this->assertGreaterThan(9, $walk['pages']);
        }
    }
}
