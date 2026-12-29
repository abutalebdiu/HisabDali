<?php

namespace App\Modules\DiagPatients\Tests;

use App\Models\AuditLog;
use App\Modules\ChamberPatients\Models\ChamberConsent;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Models\ChamberPatientGate;
use App\Modules\ChamberPatients\Support\PatientGate;
use App\Modules\ChamberPatients\Support\PatientGates;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagPatients\Support\BillPatients;
use App\Modules\DiagReady\Support\Ready;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M77 Patients of a diagnostic centre: an opinion of its own, the consent of a centre, the choice on the form of a bill, tests only for who may see bills. Added by hand (batch 45). */
class DiagPatientsTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    private const OPINION = ['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2027-01-02', 'words' => 'টেস্টের নাম পাশে রেখে নাম রাখা যায়।', 'keep_months' => '১৮'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    public function test_an_opinion_on_chambers_opens_no_centre_and_the_other_way_round(): void
    {
        ['business' => $chamber] = $this->signInOwner('doctor');
        $this->openGate();
        $this->assertFalse(PatientGate::open($this->chamber));
        $this->assertTrue(PatientGate::open($chamber));
        $this->not('shut', fn () => $this->patient());

        $this->signInAdmin();
        $this->clear($this->get(route('admin.chamber_patients.index')))->assertSee('ডায়াগনস্টিক সেন্টারে রোগীর নাম রাখা')->assertSee('তাই কোনো সেন্টার রোগীর নাম');
        $this->clear($this->withSession(['locale' => 'en'])->get(route('admin.chamber_patients.index')))->assertSee('So no centre can keep a name');
        $this->withSession(['locale' => 'bn']);

        // What was typed for a centre comes up in its own form only.
        $this->followingRedirects()->from(route('admin.chamber_patients.index'))->post(route('admin.chamber_patients.open'), ['house' => 'diagnostic', 'keep_months' => '0'] + self::OPINION)->assertSee('name="house" value="diagnostic"', false)->assertDontSee('name="house" value="chamber"', false);
        $this->post(route('admin.chamber_patients.open'), ['house' => 'school'] + self::OPINION)->assertSessionHasErrors('house');
        $this->post(route('admin.chamber_patients.open'), ['house' => 'diagnostic'] + self::OPINION)->assertSessionHasNoErrors();
        $this->assertSame([['chamber', 24], ['diagnostic', 18]], ChamberPatientGate::query()->notShut()->orderBy('house')->get()->map(fn ($g) => [$g->house, $g->keep_months])->all());
        $this->assertTrue(PatientGate::open($this->chamber));
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'admin.chamber_patient.opened')->latest('id')->get()->pluck('summary')->implode(' ');
        $this->assertStringContainsString('ডায়াগনস্টিক সেন্টারে', $log);

        // Shutting one leaves the other.
        $this->post(route('admin.chamber_patients.shut', ChamberPatientGate::query()->notShut()->where('house', 'diagnostic')->sole()), ['house' => 'diagnostic', 'reason' => 'নতুন আইন এসেছে'])->assertSessionHasNoErrors();
        $this->assertSame([false, true], [PatientGate::open($this->chamber), PatientGate::open($chamber)]);
        $this->assertSame([18, 24], [PatientGate::months('diagnostic'), PatientGate::months()]);
        $this->clear($this->get(route('admin.chamber_patients.index')))->assertSee('নতুন আইন এসেছে')->assertSee('শেষ বিলের ১৮ মাস');
    }

    public function test_pages_of_a_centre_with_its_own_consent_and_no_way_into_those_of_a_chamber(): void
    {
        $shut = $this->clear($this->get(route('panel.diag_patients.index')))->assertSee('শুধু বিল নম্বর দিয়ে');
        $shut->assertDontSee(route('panel.diag_patients.create'));
        $this->get(route('panel.chamber_patients.index'))->assertRedirect();
        $this->openCentreGate();
        $form = ['name' => 'নমুনা রহিমা', 'mobile' => '০১৭১১-০০০০০১', 'how' => 'paper', 'given_by' => 'patient', 'agreed' => '1', 'sms' => '1', 'form_key' => (string) Str::uuid()];
        $this->clear($this->get(route('panel.diag_patients.create')))->assertSee('বিলের টেস্ট রাখা যাবে');
        $this->post(route('panel.diag_patients.store'), ['agreed' => ''] + $form)->assertSessionHasErrors('how');
        $this->post(route('panel.diag_patients.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $p = ChamberPatient::query()->withoutGlobalScopes()->sole();
        $this->assertSame(['diagnostic', 'নমুনা রহিমা', '+8801711000001'], [$p->house, $p->name(), $p->mobile()]);
        $this->assertSame(['2026-12-2', '2026-12-2'], ChamberConsent::query()->withoutGlobalScopes()->pluck('version')->all());
        $this->post(route('panel.diag_patients.store'), ['form_key' => (string) Str::uuid()] + $form)->assertSessionHasErrors('again');
        $bill = $this->bill('AC', ['patient_id' => (string) $p->getKey()]);
        $page = route('panel.diag_patients.show', $p);

        foreach (['bn', 'en'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $this->clear($this->get($page))->assertSee('নমুনা রহিমা')->assertSee('নমুনা টেস্ট ক, নমুনা টেস্ট গ')->assertSee(route('panel.diag_bills.show', $bill))->assertSee(route('panel.diag_bills.create', ['patient' => $p->id]));
            $this->clear($this->get(route('panel.diag_patients.index')))->assertSee('নমুনা রহিমা');
            $this->clear($this->get(route('panel.diag_patients.edit', $p)));
            $this->clear($this->get(route('panel.diag_patients.paper', ['patient' => $p->id])))->assertSee('নমুনা রহিমা');
        }

        $this->withSession(['locale' => 'bn']);
        $this->clear($this->get(route('panel.diag_patients.paper')))->assertSee('কোন কোন টেস্ট আছে')->assertSee('২৪ মাস')->assertDontSee('রহিমা');
        $this->clear($this->post(route('panel.diag_patients.search'), ['q' => '০১৭১১০০০০০১']))->assertSee('নমুনা রহিমা');
        $this->assertNowhereInCentre('রহিমা', '1711000001');

        // Who may not see bills sees numbers and days, never a test; who may not see patients sees the bill without a name.
        $this->asChamberStaff('manager', without: ['health.diagnostic.bill.view']);
        $this->clear($this->get($page))->assertSee($bill->label())->assertDontSee('নমুনা টেস্ট')->assertDontSee(route('panel.diag_bills.show', $bill));
        $this->asChamberStaff('manager', without: ['health.diagnostic.patient.view', 'health.diagnostic.patient.manage'], with: ['health.diagnostic.bill.view']);
        $this->get($page)->assertForbidden();
        $this->clear($this->get(route('panel.diag_bills.show', $bill)))->assertSee('নমুনা টেস্ট ক')->assertDontSee('রহিমা')->assertDontSee('1711000001');
        $this->clear($this->get(route('panel.diag_ready.index')))->assertSee($bill->label())->assertDontSee('রহিমা');
    }

    public function test_a_patient_is_chosen_on_the_form_of_a_bill(): void
    {
        $create = route('panel.diag_bills.create');
        $this->clear($this->get($create))->assertSee('বিল চলে নম্বর দিয়ে')->assertDontSee('patient_q');
        $this->openCentreGate();
        $p = $this->patient();
        $this->clear($this->get($create))->assertSee('name="patient_q"', false);
        $typed = ['tests' => [(string) $this->tests['A']->getKey()], 'less' => '৫০', 'less_why' => 'poor', 'pay' => 'later', 'form_key' => (string) Str::uuid()];

        // Search: posted, the form comes back filled in, nothing readable in the session.
        $this->from($create)->post(route('panel.diag_patients.pick'), $typed + ['patient_q' => 'রহিমা'])->assertRedirect($create);
        $this->assertStringNotContainsString('রহিমা', (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->clear($this->get($create))->assertSee('নমুনা রহিমা')->assertSee('value="'.$p->id.'"', false)->assertSee('value="৫০"', false);
        $this->from($create)->post(route('panel.diag_patients.pick'), $typed + ['patient_q' => '০১৭১১০০০০০৯']);
        $this->clear($this->get($create))->assertSee('কাউকে পাওয়া যায়নি')->assertDontSee('নমুনা রহিমা');

        // Somebody new: without consent refused with what was typed, which lies sealed in the session; then written once, also when pressed twice.
        $new = $typed + ['name' => 'নমুনা করিম', 'mobile' => '০১৭১১০০০০০২', 'how' => 'present', 'given_by' => 'patient'];
        $this->from($create)->post(route('panel.diag_patients.quick'), $new)->assertSessionHasErrors('how');
        $this->assertStringNotContainsString('করিম', (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->clear($this->get($create))->assertSee('নমুনা করিম');
        $this->from($create)->post(route('panel.diag_patients.quick'), ['agreed' => '1'] + $new)->assertSessionHasNoErrors();
        $this->from($create)->post(route('panel.diag_patients.quick'), ['agreed' => '1'] + $new)->assertSessionHasNoErrors();
        $karim = ChamberPatient::query()->withoutGlobalScopes()->where('number', 2)->sole();
        $this->assertSame(2, ChamberPatient::query()->withoutGlobalScopes()->count());
        $this->clear($this->get($create))->assertSee('নমুনা করিম')->assertSee('value="'.$karim->id.'" checked', false);

        // The bill, and one that is refused with a name still typed.
        $this->from($create)->post(route('panel.diag_bills.store'), ['tests' => []] + $new)->assertSessionHasErrors('tests');
        $this->assertStringNotContainsString('করিম', (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE));
        $this->post(route('panel.diag_bills.store'), ['patient' => (string) $karim->getKey()] + $typed)->assertSessionHasNoErrors();
        $bill = DiagBill::query()->withoutGlobalScopes()->sole();
        $this->assertSame([(string) $karim->getKey(), 45000], [$bill->patient_id, $bill->net_paisa]);
        $this->clear($this->get(route('panel.diag_bills.show', $bill)))->assertSee('নমুনা করিম');
        $this->assertNowhereInCentre('করিম', 'রহিমা', '1711000002');
    }

    public function test_a_patient_of_somebody_else_or_without_consent_stands_on_no_bill(): void
    {
        $this->openCentreGate();
        $p = $this->patient();
        ['business' => $theirs] = $this->signInOwner('diagnostic');
        $this->assertNull(BillPatients::name($theirs, (string) $p->getKey()));
        $this->not('patient', fn () => BillPatients::forBill($theirs, (string) $p->getKey(), '2027-01-12'));
        $this->get(route('panel.diag_patients.show', $p))->assertNotFound();
        $this->post(route('panel.diag_patients.pick'), ['patient_q' => '01711000001']);
        $this->assertSame([], session(BillPatients::FOUND));
        $this->asDoctor();

        // The consent is taken back: the name goes at once, the bill stays.
        $bill = $this->bill('A', ['patient_id' => (string) $p->getKey()]);
        $this->post(route('panel.diag_patients.consent', $p), ['kind' => 'data', 'given' => '0', 'how' => 'present', 'given_by' => 'patient', 'sure' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($p->refresh()->isWiped());
        $this->not('patient', fn () => $this->bill('B', ['patient_id' => (string) $p->getKey()]));
        $this->clear($this->get(route('panel.diag_bills.show', $bill)))->assertDontSee('রহিমা');
        $this->assertSame([], BillPatients::namesOf($this->chamber, [$bill->patient_id]));

        // Shut again: nothing is shown or written, taking off works.
        $q = $this->patient('নমুনা করিম', '01711000002');
        $second = $this->bill('B', ['patient_id' => (string) $q->getKey()]);
        $this->shutGate();
        $this->clear($this->get(route('panel.diag_bills.show', $second)))->assertDontSee('করিম');
        $this->clear($this->get(route('panel.diag_patients.show', $q)))->assertDontSee('করিম')->assertSee($second->label());
        $this->not('shut', fn () => $this->bill('A', ['patient_id' => (string) $q->getKey()]));
        $this->post(route('panel.diag_patients.pick'), ['patient_q' => 'করিম']);
        $this->assertSame([], session(BillPatients::FOUND));
        $this->post(route('panel.diag_patients.quick'), ['name' => 'নমুনা সালমা', 'agreed' => '1', 'how' => 'present', 'given_by' => 'patient'])->assertForbidden();
        $this->post(route('panel.diag_patients.wipe_all'), ['sure' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, ChamberPatient::query()->withoutGlobalScopes()->whereNotNull('data_enc')->count());
    }

    public function test_names_go_after_the_months_of_the_centres_but_not_while_papers_wait(): void
    {
        $this->openCentreGate(6);
        [$old, $waits, $new] = [$this->patient(), $this->patient('নমুনা করিম', '01711000002'), $this->patient('নমুনা সালমা', '01711000003')];
        $done = $this->bill('A', ['patient_id' => (string) $old->getKey()]);
        Ready::mark($this->chamber, $done, null, $this->by());
        Ready::hand($this->chamber, $done, null, 'self', $this->by());
        $this->bill('AB', ['patient_id' => (string) $waits->getKey()]);
        $this->clock('2027-07-11 10:00');
        $this->bill('A', ['patient_id' => (string) $new->getKey()]);
        $this->assertSame('2027-07-11', $new->refresh()->last_on->toDateString());
        $this->clock('2027-07-13 03:00');
        // The opinion on chambers says nothing here.
        PatientGates::open(['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2027-01-02', 'words' => 'সম্মতি নিয়ে নাম রাখা যায়।', 'keep_months' => 1], $this->signInAdmin());
        $this->assertSame(1, Patients::wipeOld());
        $this->assertSame([true, false, false], [$old->refresh()->isWiped(), $waits->refresh()->isWiped(), $new->refresh()->isWiped()]);
        $this->assertSame(500, $done->refresh()->net_paisa / 100);
    }

    public function test_a_closed_centre_keeps_nobody(): void
    {
        $this->openCentreGate();
        $p = $this->patient();
        $this->bill('AB', ['patient_id' => (string) $p->getKey()]);
        DB::table('businesses')->where('id', $this->chamber->getKey())->update(['status' => 'closed']);
        \App\Modules\DiagReady\Support\PaperSms::forget($this->by());
        Bills::forget($this->by());
        Patients::forget($this->by());
        $this->assertSame([0, 0, 0], [DB::table('chamber_patients')->count(), DB::table('chamber_consents')->count(), DB::table('diag_bills')->count()]);
        $this->assertGreaterThan(0, DB::table('vouchers')->where('voucher_type', 'diag_receipt')->count());
    }

    public function test_a_business_with_a_chamber_and_a_centre_keeps_both_apart(): void
    {
        \App\Models\BusinessModule::query()->updateOrCreate(['business_id' => $this->chamber->getKey(), 'module' => 'M76'], ['enabled' => true]);
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        $this->freshAccess();
        $this->openCentreGate();
        $form = ['name' => 'নমুনা রহিমা', 'mobile' => '01711000001', 'how' => 'present', 'given_by' => 'patient', 'agreed' => '1'];
        // The page says which: the opinion on centres opens nothing on the pages of the chamber.
        $this->post(route('panel.chamber_patients.store'), $form)->assertSessionHasErrors('form');
        $this->post(route('panel.diag_patients.store'), $form)->assertSessionHasNoErrors();
        $p = ChamberPatient::query()->withoutGlobalScopes()->sole();
        $this->assertSame('diagnostic', $p->house);
        $this->clear($this->get(route('panel.chamber_patients.index')))->assertDontSee('রহিমা');
        $this->get(route('panel.chamber_patients.show', $p))->assertNotFound();
        $this->clear($this->get(route('panel.diag_patients.index')))->assertSee('রহিমা');
        $this->openGate();
        $this->clear($this->get(route('panel.chamber_patients.index')))->assertDontSee('রহিমা');
        $this->post(route('panel.chamber_patients.wipe_all'), ['sure' => '1']);
        $this->assertFalse($p->refresh()->isWiped());
    }

    public function test_the_books_and_their_pages_name_neither_patient_nor_test(): void
    {
        $this->openCentreGate();
        $bill = $this->bill('AC', ['patient_id' => (string) $this->patient()->getKey()]);
        $voucher = $bill->money()->firstOrFail()->voucher_id;

        foreach ([route('panel.vouchers.show', $voucher), route('panel.vouchers.index')] as $page) {
            $this->get($page)->assertOk()->assertDontSee('রহিমা')->assertDontSee('নমুনা টেস্ট')->assertDontSee('1711000001');
        }

        foreach (['vouchers', 'voucher_lines', 'ledger_lines', 'notifications'] as $table) {
            $this->assertStringNotContainsString('নমুনা টেস্ট', (string) DB::table($table)->selectRaw("coalesce(string_agg(to_jsonb({$table})::text, ' '), '') as t")->value('t'), $table);
        }
    }

    public function test_the_migrations_go_back_with_rows_in_place(): void
    {
        $this->openCentreGate();
        PatientGates::open(['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2027-01-02', 'words' => 'সম্মতি নিয়ে নাম রাখা যায়।', 'keep_months' => 1], $this->signInAdmin());
        $this->asDoctor();
        $p = $this->patient();
        $bill = $this->bill('A', ['patient_id' => (string) $p->getKey()]);
        Ready::mark($this->chamber, $bill, null, $this->by());
        Ready::hand($this->chamber, $bill, null, 'self', $this->by());
        $papers = require app_path('Modules/DiagReady/Database/Migrations/2027_01_19_123100_create_diag_ready_tables.php');
        $house = require app_path('Modules/ChamberPatients/Database/Migrations/2027_01_19_123000_add_house_to_chamber_patients.php');
        $papers->down();
        $house->down();
        // Without a house no name of a centre is left to be shown in a chamber.
        $this->assertSame([1, 0], [DB::table('chamber_patient_gates')->count(), DB::table('chamber_patients')->whereNotNull('data_enc')->count()]);
        $house->up();
        $papers->up();
        $this->assertSame(['self'], DB::table('diag_bill_lines')->pluck('handed_how')->all());
        $this->assertSame(['chamber'], DB::table('chamber_patient_gates')->pluck('house')->all());
    }
}
