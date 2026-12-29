<?php

namespace App\Modules\ChamberPatients\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\ChamberPatients\Models\ChamberConsent;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Support\PatientConsents;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M76.01 Names of patients: only while the gate is open, only with consent, encrypted, found again, and taken off. Added by hand (batch 44). */
class PatientsTest extends TestCase
{
    use PatientSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    public function test_nothing_is_kept_while_the_gate_is_shut(): void
    {
        $this->not('shut', fn () => $this->patient());
        $this->whole($this->get(route('panel.chamber_patients.index')))->assertSee('শুধু নম্বর দিয়ে')->assertDontSee(route('panel.chamber_patients.search'))->assertDontSee(route('panel.chamber_patients.create'));
        $this->get(route('panel.chamber_patients.create'))->assertRedirect(route('panel.chamber_patients.index'));
        $this->post(route('panel.chamber_patients.store'), ['name' => 'নমুনা রহিমা', 'mobile' => '01711000001', 'agreed' => '1', 'how' => 'present', 'given_by' => 'patient'])->assertSessionHasErrors('form');
        $this->assertSame(0, ChamberPatient::query()->withoutGlobalScopes()->count());
        $this->assertNowhere('রহিমা', '1711000001');
    }

    public function test_a_patient_is_written_with_his_consent_and_stands_encrypted(): void
    {
        $this->openGate();
        $form = ['name' => 'নমুনা রহিমা', 'mobile' => '০১৭১১-০০০০০১', 'how' => 'phone', 'given_by' => 'guardian', 'form_key' => (string) Str::uuid()];
        $this->whole($this->get(route('panel.chamber_patients.create')));
        $this->post(route('panel.chamber_patients.store'), $form)->assertSessionHasErrors('how');
        $this->post(route('panel.chamber_patients.store'), ['name' => '', 'agreed' => '1'] + $form)->assertSessionHasErrors('name');
        $this->post(route('panel.chamber_patients.store'), ['mobile' => '', 'agreed' => '1', 'sms' => '1'] + $form)->assertSessionHasErrors('mobile');
        $this->assertSame(0, ChamberPatient::query()->withoutGlobalScopes()->count());

        // A form sent twice is one patient.
        foreach ([1, 2] as $i) {
            $this->post(route('panel.chamber_patients.store'), ['agreed' => '1'] + $form)->assertSessionHasNoErrors();
        }

        $p = ChamberPatient::query()->withoutGlobalScopes()->sole();
        $this->assertSame([1, 'নমুনা রহিমা', '+8801711000001', 'রোগী নং ১'], [$p->number, $p->name(), $p->mobile(), $p->plain()]);
        $consent = ChamberConsent::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['data', true, 'phone', 'guardian', $this->by()], [$consent->kind, $consent->given, $consent->how, $consent->given_by, $consent->created_by]);
        $this->assertSame([(string) $p->getKey() => false], PatientConsents::sms($this->chamber, [(string) $p->getKey()]));
        $this->assertNowhere('রহিমা', '1711000001');
        $this->assertSame(0, Party::query()->withoutGlobalScopes()->where('mobile', 'like', '%1711000001')->count());
        $this->assertStringNotContainsString('রহিমা', (string) json_encode($p->toArray(), JSON_UNESCAPED_UNICODE));

        // The same name and mobile is asked, a family is not.
        $this->assertTrue($this->not('known', fn () => $this->patient())->asks);
        $this->patient('নমুনা করিম');
        $this->patient(more: ['again' => true]);
        $this->assertSame([1, 2, 3], Patients::byMobile($this->chamber, '01711000001')->pluck('number')->sort()->values()->all());

        // The page of a patient and the paper, in both languages.
        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $this->whole($this->get(route('panel.chamber_patients.show', $p)))->assertSee('নমুনা রহিমা');
            $this->whole($this->get(route('panel.chamber_patients.edit', $p)));
            $this->whole($this->get(route('panel.chamber_patients.paper', ['patient' => $p->id])))->assertSee('নমুনা রহিমা');
            $this->whole($this->get(route('panel.chamber_patients.paper')))->assertDontSee('রহিমা');
        }
    }

    public function test_the_search_is_posted_and_finds_by_mobile_name_and_number(): void
    {
        $this->openGate();
        $this->patient();
        $this->patient('নমুনা করিম', '01711000002');
        $search = fn (string $q) => $this->whole($this->post(route('panel.chamber_patients.search'), ['q' => $q]));
        $search('০১৭১১০০০০০২')->assertSee('নমুনা করিম')->assertDontSee('নমুনা রহিমা');
        $search('রহিমা')->assertSee('নমুনা রহিমা')->assertDontSee('নমুনা করিম');
        $search('২')->assertSee('নমুনা করিম')->assertDontSee('নমুনা রহিমা');
        $search('কেউ না')->assertDontSee('নমুনা করিম');
        $this->assertNowhere('রহিমা', '1711000002');
        $this->whole($this->get(route('panel.chamber_patients.index')))->assertSeeInOrder(['নমুনা করিম', 'নমুনা রহিমা']);
    }

    public function test_a_change_and_the_log_without_the_name(): void
    {
        $this->openGate();
        $p = $this->patient();
        $this->put(route('panel.chamber_patients.update', $p), ['name' => 'নমুনা রহিমা খাতুন', 'mobile' => '01711000009'])->assertSessionHasNoErrors();
        $this->assertSame(['নমুনা রহিমা খাতুন', '+8801711000009'], [$p->refresh()->name(), $p->mobile()]);
        $this->assertCount(1, Patients::byMobile($this->chamber, Mobile::local('+8801711000009')));
        $this->assertNowhere('রহিমা', '1711000009');
    }

    public function test_consents_are_only_added_to_and_can_be_taken_back(): void
    {
        $this->openGate();
        $p = $this->patient();
        $to = route('panel.chamber_patients.consent', $p);
        $sms = fn () => PatientConsents::sms($this->chamber, [(string) $p->getKey()])[(string) $p->getKey()];
        $this->post($to, ['kind' => 'sms', 'given' => '1', 'how' => 'phone', 'given_by' => 'patient'])->assertSessionHasNoErrors();
        $this->assertTrue($sms());
        $this->post($to, ['kind' => 'sms', 'given' => '0', 'how' => 'phone', 'given_by' => 'patient'])->assertSessionHasNoErrors();
        $this->assertFalse($sms());
        $this->assertSame('নমুনা রহিমা', $p->refresh()->name());

        // That of the data: asked once more, then the name goes at once.
        $this->post($to, ['kind' => 'data', 'given' => '0', 'how' => 'present', 'given_by' => 'patient'])->assertSessionHasErrors('sure');
        $this->post($to, ['kind' => 'data', 'given' => '0', 'how' => 'present', 'given_by' => 'patient', 'sure' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($p->refresh()->isWiped());
        $this->assertSame([null, null, null], [$p->name(), $p->mobile(), DB::table('chamber_patients')->value('mobile_hash')]);
        $this->assertSame(4, ChamberConsent::query()->withoutGlobalScopes()->count());
        $this->whole($this->get(route('panel.chamber_patients.show', $p)))->assertSee('মুছে দেওয়া হয়েছে');

        try {
            DB::transaction(fn () => DB::table('chamber_consents')->update(['given' => true]));
            $this->fail('A consent was changed.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('never changed', $e->getMessage());
        }
    }

    public function test_names_go_by_themselves_after_the_months_and_can_be_taken_off_while_it_is_shut(): void
    {
        $this->openGate(6);
        $old = $this->patient();
        $booked = $this->patient('নমুনা করিম', '01711000002');
        $new = $this->patient('নমুনা সালমা', '01711000003');
        $this->clock('2027-07-12 10:00');
        Serials::step($this->give(['day' => '2027-07-12', 'patient' => (string) $new->getKey()]), 'done', $this->by());
        $this->give(['day' => '2027-07-20', 'patient' => (string) $booked->getKey(), 'by_phone' => true]);
        $this->assertSame(0, Patients::wipeOld());
        $this->shutGate();

        // While it is shut no name is shown, and nothing is changed but taking off.
        $page = $this->whole($this->get(route('panel.chamber_patients.index')))->assertSee('৩ জনের নাম রাখা আছে')->assertSee('রোগী নং ১')->assertDontSee('নমুনা রহিমা');
        $this->whole($this->get(route('panel.chamber_patients.show', $old)))->assertDontSee('নমুনা রহিমা')->assertDontSee('01711000001');
        $this->post(route('panel.chamber_patients.search'), ['q' => 'রহিমা'])->assertOk()->assertDontSee('নমুনা রহিমা');
        $this->not('shut', fn () => Patients::change($old, ['name' => 'আর কেউ']));
        $this->get(route('panel.chamber_patients.edit', $old))->assertRedirect();

        $this->clock('2027-07-13 03:00');
        $this->assertSame(1, Patients::wipeOld());
        $this->assertSame([true, false, false], [$old->refresh()->isWiped(), $booked->refresh()->isWiped(), $new->refresh()->isWiped()]);
        $this->post(route('panel.chamber_patients.wipe', $booked))->assertSessionHasErrors('wipe');
        $this->post(route('panel.chamber_patients.wipe', $booked), ['sure' => '1'])->assertSessionHasNoErrors();
        $this->post(route('panel.chamber_patients.wipe_all'), ['sure' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, ChamberPatient::query()->withoutGlobalScopes()->whereNotNull('data_enc')->count());
        $this->assertNotNull($page);
    }

    public function test_walls_between_chambers_and_permissions(): void
    {
        $this->openGate();
        $p = $this->patient();
        ['user' => $other, 'business' => $theirs] = $this->signInOwner('doctor');
        $this->assertCount(0, Patients::byMobile($theirs, '01711000001'));
        $this->get(route('panel.chamber_patients.show', $p))->assertNotFound();
        $this->post(route('panel.chamber_patients.wipe', $p), ['sure' => '1'])->assertNotFound();
        $this->post(route('panel.chamber_patients.search'), ['q' => '01711000001'])->assertDontSee('রহিমা');
        $this->post(route('panel.chamber_serials.store'), ['day' => '2027-01-12', 'kind' => 'new', 'came' => 'here', 'patient' => $p->id])->assertSessionHasErrors('patient');
        $this->assertFalse($p->refresh()->isWiped());

        // Without the key no page; who only looks changes nothing.
        $this->asChamberStaff(without: ['health.chamber.patient.view', 'health.chamber.patient.manage']);
        $this->get(route('panel.chamber_patients.index'))->assertForbidden();
        $this->asChamberStaff('manager', without: ['health.chamber.patient.manage']);
        $this->whole($this->get(route('panel.chamber_patients.show', $p)))->assertSee('নমুনা রহিমা')->assertDontSee(route('panel.chamber_patients.wipe', $p));
        $this->post(route('panel.chamber_patients.wipe', $p), ['sure' => '1'])->assertForbidden();
        $this->assertInstanceOf(User::class, $other);
    }

    public function test_a_file_of_the_business_has_no_name_and_a_closed_chamber_keeps_none(): void
    {
        $this->openGate();
        $p = $this->patient();
        $serial = $this->give(['patient' => (string) $p->getKey()]);
        $sets = (string) json_encode(collect(ExportSets::business($this->chamber)['sets'])->filter(fn (array $s) => str_starts_with($s['key'], 'chamber_'))->map(fn (array $s) => [$s['key'], $s['columns'] ?? []])->values());
        $this->assertStringContainsString('chamber_patients', $sets);
        $this->assertStringNotContainsString('data_enc', $sets);
        DB::table('businesses')->where('id', $this->chamber->getKey())->update(['status' => 'closed']);
        Serials::forget($this->by());
        $this->assertSame([0, 0, null], [DB::table('chamber_patients')->count(), DB::table('chamber_consents')->count(), $serial->refresh()->patient_id]);
    }
}
