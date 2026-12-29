<?php

namespace App\Modules\DiagPatients\Tests;

use App\Models\BusinessModule;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagReady\Support\PaperSms;
use App\Modules\DiagReady\Support\Ready;
use App\Modules\DiagReady\Support\ReadySettings;
use App\Modules\DiagReferrers\Models\DiagReferrer;
use App\Modules\DiagReferrers\Support\ReferralGates;
use App\Modules\DiagReferrers\Support\ReferralRates;
use App\Modules\DiagReferrers\Support\Referrals;
use App\Modules\DiagReferrers\Support\Referrers;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

/** M77 Review of privacy, walls and permissions of a diagnostic centre: every route from outside, ids of another centre in every form, the general pages, no trace of a name that was taken off. Everything is invented. Added by hand (batch 45). */
class DiagPrivacyReviewTest extends TestCase
{
    use CentreSetup;
    use RefreshDatabase;

    private const NAMES = ['রহিমা', '1711000001', '১৭১১০০০০০১'];

    /** What the doctor of filled() is owed: a sum nothing else has. */
    private const FEES = ['১২৩.৪৫', '123.45', '২৩.৪৫', '23.45'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    private function openFees(): void
    {
        ReferralGates::open(['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2027-01-01', 'words' => 'নমুনা মত, পরীক্ষার জন্য লেখা।'], $this->signInAdmin());
        $this->asDoctor();
    }

    private function referrer(string $name = 'ডা. নমুনা হাসান'): DiagReferrer
    {
        return Referrers::save($this->chamber, null, ['party_name' => $name, 'party_mobile' => null], $this->by());
    }

    /** A centre in which everything happened once. @return array<string, string> ids by the names in the addresses */
    private function filled(): array
    {
        $this->openCentreGate();
        $this->openFees();
        SmsWallet::credit($this->chamber, 50, 'purchase');
        ReadySettings::save($this->chamber->refresh(), ['sms_name' => 'নমুনা সেন্টার', 'sms' => true]);
        $doctor = $this->referrer();
        $rate = ReferralRates::add($this->chamber, ['how' => 'each', 'each' => '123.45', 'starts_on' => '2027-01-01'], $this->by());
        $p = $this->patient(sms: true);
        $bill = $this->bill('A', ['patient_id' => (string) $p->getKey(), 'referrer_id' => (string) $doctor->getKey()]);
        Ready::mark($this->chamber, $bill, null, $this->by());
        PaperSms::send($this->chamber, $bill->refresh(), $this->by());
        $referral = Referrals::write($this->chamber, $doctor, '2027-01-12', 12345, (string) Str::uuid(), $this->by());
        $pay = Referrals::give($this->chamber, $doctor, 10000, ['account_id' => $this->till(), 'day' => '2027-01-12', 'form_key' => (string) Str::uuid()], $this->by());
        $test = (string) $this->tests['A']->getKey();

        return ['patient' => (string) $p->getKey(), 'bill' => (string) $bill->getKey(), 'line' => $this->lines($bill)[0], 'money' => (string) $bill->money()->sole()->getKey(), 'diagReferrer' => (string) $doctor->getKey(), 'rate' => (string) $rate->getKey(),
            'referral' => (string) $referral->getKey(), 'pay' => (string) $pay->getKey(), 'diagTest' => $test, 'test' => $test];
    }

    /** @return list<OneRoute> */
    private function routes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (OneRoute $r) => str_starts_with((string) $r->getName(), 'panel.diag_')));
    }

    /** @param list<OneRoute> $routes @param array<string, string> $ids @return array<string, int> "POST name" => status */
    private function send(array $routes, array $ids): array
    {
        $out = [];

        foreach ($routes as $r) {
            $with = array_map(fn (string $p) => $ids[$p] ?? (string) Str::uuid(), array_combine($r->parameterNames(), $r->parameterNames()));
            $method = $r->methods()[0];
            $out[$method.' '.$r->getName()] = $this->call($method, route($r->getName(), $with, false), ['sure' => '1', 'all' => '1', 'why' => 'other', 'reason' => 'other', 'name' => 'xyz', 'kind' => 'data', 'given' => '0', 'how' => 'self', 'given_by' => 'patient', 'day' => '2027-01-12', 'form_key' => (string) Str::uuid(), 'account_id' => $this->till(), 'state' => 'off', 'amount' => '1'])->getStatusCode();
        }

        return $out;
    }

    private function state(): string
    {
        return collect(['chamber_patients', 'chamber_consents', 'diag_tests', 'diag_test_prices', 'diag_bills', 'diag_bill_lines', 'diag_bill_money', 'diag_messages', 'diag_referrers', 'diag_referrer_rates', 'diag_referrals', 'diag_referral_lines', 'diag_referral_pays', 'diag_reagents', 'diag_reagent_uses', 'diag_test_supplies', 'vouchers', 'sms_messages'])
            ->map(fn (string $t) => (string) DB::table($t)->where('business_id', $this->chamber->getKey())->selectRaw("md5(coalesce(string_agg({$t}::text, ',' order by id), '')) as h")->value('h'))->implode('|');
    }

    public function test_no_route_opens_for_another_centre_or_without_a_key_or_with_the_module_off(): void
    {
        $ids = $this->filled();
        $routes = $this->routes();
        $this->assertGreaterThan(80, count($routes));
        $own = array_values(array_filter($routes, fn (OneRoute $r) => $r->parameterNames() !== []));
        $was = $this->state();

        // Another centre with all keys and both gates open: never a page, never a change.
        $this->signInOwner('diagnostic');

        foreach ($this->send($own, $ids) as $what => $status) {
            $this->assertContains($status, str_starts_with($what, 'GET') ? [404] : [404, 302], $what);
        }

        $this->assertSame($was, $this->state());

        // Somebody of this centre without any of its keys.
        $this->asChamberStaff('data_entry', without: array_values(preg_grep('/^health\./', array_keys(Permissions::all()))));

        foreach ($this->send($routes, $ids) as $what => $status) {
            $this->assertSame(403, $status, $what);
        }

        // A viewer opens the list of prices and the reagents, nothing else, and writes nothing.
        $this->asChamberStaff('viewer');

        foreach ($this->send($routes, $ids) as $what => $status) {
            preg_match('/^GET panel\.diag_(tests\.(index|print)|reagents\.(index|show|uses|uses\.show|tests|report))$/', $what) === 1 ? $this->assertContains($status, [200, 404], $what) : $this->assertSame(403, $status, $what);
        }

        // The module off: also for the owner.
        $this->asDoctor();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->chamber->getKey(), 'module' => 'M77'], ['enabled' => false]);
        ModuleSwitch::flush();
        $this->freshAccess();

        foreach ($this->send($routes, $ids) as $what => $status) {
            $this->assertContains($status, [403, 404, 302], $what);
        }

        $this->assertSame($was, $this->state());
    }

    public function test_ids_of_another_centre_in_the_fields_of_the_forms(): void
    {
        $this->openCentreGate();
        $this->openFees();
        $doctor = $this->referrer();
        $p = $this->patient();
        $theirs = ['test' => (string) $this->tests['A']->getKey(), 'patient' => (string) $p->getKey(), 'doctor' => (string) $doctor->getKey(), 'account' => $this->till(), 'party' => (string) $doctor->party_id];
        $line = $this->lines($this->bill('AB', ['whole' => false]))[0];
        $was = $this->state();

        ['user' => $me, 'business' => $mine] = $this->signInOwner('diagnostic');
        $test = \App\Modules\DiagTests\Support\Tests::save($mine, null, ['name' => 'নিজের টেস্ট', 'kind' => 'blood', 'price_paisa' => 10000, 'starts_on' => '2027-01-01'], (string) $me->getKey());
        $form = fn (array $more) => $this->post(route('panel.diag_bills.store'), $more + ['tests' => [(string) $test->getKey()], 'pay' => 'later', 'form_key' => (string) Str::uuid()]);
        $form(['tests' => [$theirs['test']]])->assertSessionHasErrors('tests');
        $form(['patient' => $theirs['patient']])->assertSessionHasErrors('patient');
        $form(['referrer' => $theirs['doctor']])->assertSessionHasErrors('referrer');
        $form(['pay' => 'whole', 'account_id' => $theirs['account']])->assertSessionHasErrors('account_id');
        $this->assertSame(0, Bills::query($mine)->count());
        $this->assertStringNotContainsString('রহিমা', (string) $this->get(route('panel.diag_bills.create', ['patient' => $theirs['patient']]))->assertOk()->getContent());

        $this->post(route('panel.diag_ready.many'), ['lines' => [$line]])->assertSessionHasErrors('papers');
        $own = Bills::write($mine, ['tests' => [(string) $test->getKey()], 'form_key' => (string) Str::uuid()], (string) $me->getKey());
        $this->post(route('panel.diag_ready.mark', $own), ['lines' => [$line]])->assertSessionHasErrors('papers');
        $this->post(route('panel.diag_referrers.store'), ['party_id' => $theirs['party']])->assertSessionHasErrors('party_id');
        $rate = ['how' => 'percent', 'percent' => '10', 'starts_on' => '2027-01-01'];
        $this->post(route('panel.diag_referrers.rates.add'), $rate + ['referrer_id' => $theirs['doctor']])->assertSessionHasErrors('referrer_id');
        $this->post(route('panel.diag_referrers.rates.add'), $rate + ['tests' => $theirs['test']])->assertSessionHasErrors('tests');
        $this->assertSame($was, $this->state());
        $this->assertSame([0, 0], [DB::table('diag_referrer_rates')->where('business_id', $mine->getKey())->count(), DB::table('diag_referrers')->where('business_id', $mine->getKey())->count()]);
    }

    /** Every page of the panel that opens, with the ids of the papers of filled(). @param array<string, string> $ids @return array<string, string> address => html */
    private function pages(array $ids): array
    {
        $b = $this->chamber->getKey();
        $of = fn (string $t) => DB::table($t)->where('business_id', $b)->pluck('id')->map(strval(...))->all();
        $many = array_map(fn (string $id) => [$id], $ids) + ['voucher' => $of('vouchers'), 'entry' => $of('ledger_entries'), 'auditLog' => $of('audit_logs'), 'smsMessage' => $of('sms_messages'), 'party' => $of('parties'), 'account' => DB::table('accounts')->where('business_id', $b)->whereIn('code', ['1010', '2010', '4999', '5948'])->pluck('id')->all()];
        $out = [];

        foreach (Route::getRoutes()->getRoutes() as $r) {
            $names = $r->parameterNames();

            // Lists and books of every module, and the papers above.
            if (! str_starts_with((string) $r->getName(), 'panel.') || $r->methods()[0] !== 'GET' || count($names) > 1 || str_ends_with($r->getName(), '.create')) {
                continue;
            }

            foreach ($names === [] ? [[]] : array_map(fn (string $id) => [$names[0] => $id], $many[$names[0]] ?? []) as $with) {
                $page = $this->get($url = route($r->getName(), $with, false));
                $this->assertLessThan(500, $page->getStatusCode(), $url);
                $page->getStatusCode() === 200 && $page->baseResponse instanceof \Illuminate\Http\Response && $out[$url] = (string) $page->getContent();
            }
        }

        return $out;
    }

    public function test_the_general_pages_say_no_name_and_nothing_of_the_money_of_a_doctor(): void
    {
        $ids = $this->filled();
        $this->asChamberStaff('manager', without: ['health.diagnostic.patient.view', 'health.diagnostic.patient.manage', 'health.diagnostic.referrer.view', 'health.diagnostic.referrer.manage']);
        $pages = $this->pages($ids);
        $this->assertGreaterThan(120, count($pages));
        $this->assertArrayHasKey('/panel/sms', $pages);

        foreach ($pages as $url => $html) {
            foreach ([...self::NAMES, $ids['patient']] as $word) {
                $this->assertStringNotContainsString($word, $html, $url);
            }
        }

        // That this doctor is owed or was given something stands on no page that has a sum of his.
        foreach (['/panel/dues', '/panel/reports/dues', '/panel/supplier_payments', '/panel/cashbook', '/panel/journal'] as $url) {
            isset($pages[$url]) && $this->assertStringNotContainsString('নমুনা হাসান', $pages[$url], $url);
        }

        foreach (preg_grep('#^/panel/(dues|parties|vouchers|diag_)#', array_keys($pages)) as $url) {
            foreach (self::FEES as $sum) {
                $this->assertStringNotContainsString($sum, $pages[$url], $url);
            }
        }

        $this->assertNowhereInCentre('রহিমা', '1711000001');
        // The change log names a test only where the list of tests itself was changed.
        $log = (string) DB::table('audit_logs')->where(fn ($q) => $q->whereNull('subject_type')->orWhere('subject_type', '!=', 'diag_test'))->selectRaw("string_agg(audit_logs::text, ' ') as t")->value('t');
        $this->assertFalse(str_contains($log, 'নমুনা টেস্ট') || str_contains($log, '123.45'));
    }

    public function test_who_may_not_see_bills_reads_no_test_beside_a_bill(): void
    {
        $ids = $this->filled();
        $this->asChamberStaff('manager', without: ['health.diagnostic.bill.view', 'health.diagnostic.bill.record', 'health.diagnostic.bill.manage']);

        foreach ($this->pages($ids) as $url => $html) {
            // The change log has the list of tests, and bills as numbers only (the test above).
            $text = str_starts_with($url, '/panel/audit-log') ? '' : strip_tags($html);
            preg_match('/বিল ১(?![০-৯])/u', $text) === 1 && $this->assertStringNotContainsString('নমুনা টেস্ট', $text, $url);
        }
    }

    public function test_no_key_of_a_form_keeps_a_trace_of_the_name(): void
    {
        $this->openCentreGate();
        $key = (string) Str::uuid();
        $form = ['tests' => [], 'pay' => 'later', 'form_key' => $key, 'name' => 'নমুনা রহিমা', 'mobile' => '01711000001', 'how' => 'present', 'given_by' => 'patient', 'agreed' => '1'];
        $this->from(route('panel.diag_bills.create'))->post(route('panel.diag_patients.quick'), $form)->assertSessionHasNoErrors();
        $p = ChamberPatient::query()->sole();
        Patients::wipe($p, 'asked');
        // The key of the bill stands in the bill: with it anybody who reads the tables could try all mobiles.
        $this->assertNotSame((string) Uuid::uuid5($key, 'নমুনা রহিমা|+8801711000001'), $p->refresh()->form_key);
        // Sent once more it writes nobody again.
        $this->from(route('panel.diag_bills.create'))->post(route('panel.diag_patients.quick'), $form);
        $this->assertSame([1, 0], [ChamberPatient::query()->count(), ChamberPatient::query()->whereNull('wiped_at')->count()]);
    }

    public function test_after_a_name_is_taken_off_no_sms_keeps_the_number(): void
    {
        $this->openCentreGate();
        SmsWallet::credit($this->chamber, 50, 'purchase');
        ReadySettings::save($this->chamber->refresh(), ['sms_name' => 'নমুনা সেন্টার']);
        $p = $this->patient(sms: true);
        $bill = $this->bill('A', ['patient_id' => (string) $p->getKey()]);
        Ready::mark($this->chamber, $bill, null, $this->by());
        $refuses = new class implements SmsGateway
        {
            public bool $no = true;

            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                return $this->no ? ['ok' => false, 'provider_ref' => null, 'error' => 'gateway_failed'] : ['ok' => true, 'provider_ref' => 'x', 'error' => null];
            }
        };
        $this->app->instance(SmsGateway::class, $refuses);
        $this->not('sms_failed', fn () => PaperSms::send($this->chamber, $bill->refresh(), $this->by()));
        $refuses->no = false;
        PaperSms::send($this->chamber, $bill->refresh(), $this->by());
        $this->assertSame(2, SmsMessage::query()->count());
        $this->assertStringNotContainsString('টেস্ট', SmsMessage::query()->pluck('body')->implode(' '));
        Patients::refuse($p, 'data', 'phone', 'patient', $this->by());
        $this->assertSame([''], SmsMessage::query()->distinct()->pluck('mobile')->all());
        $this->assertNowhereInCentre('রহিমা', '1711000001');
    }

    public function test_a_deleted_account_takes_patients_bills_and_doctors_along(): void
    {
        $this->filled();
        $books = DB::table('ledger_lines')->where('business_id', $this->chamber->getKey())->count();
        DB::table('businesses')->where('id', $this->chamber->getKey())->update(['status' => 'closed']);
        // In the order of AccountDeletion.
        Serials::forget($this->by());
        PaperSms::forget($this->by());
        Bills::forget($this->by());
        Referrers::forget($this->by());

        foreach (['chamber_patients', 'chamber_consents', 'diag_bills', 'diag_bill_lines', 'diag_messages', 'diag_referrers', 'diag_referrals', 'diag_referral_lines', 'diag_referral_pays'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }

        $this->assertSame(0, DB::table('sms_messages')->where('mobile', '!=', '')->count());
        $this->assertSame($books, DB::table('ledger_lines')->where('business_id', $this->chamber->getKey())->count());
    }

    public function test_the_gate_shut_while_a_form_is_open(): void
    {
        $this->openCentreGate();
        SmsWallet::credit($this->chamber, 50, 'purchase');
        ReadySettings::save($this->chamber->refresh(), ['sms_name' => 'নমুনা সেন্টার', 'sms' => true, 'again' => 3]);
        $p = $this->patient(sms: true);
        $bill = $this->bill('A', ['patient_id' => (string) $p->getKey()]);
        Ready::mark($this->chamber, $bill, null, $this->by());
        $this->shutGate();
        $form = ['tests' => [(string) $this->tests['A']->getKey()], 'pay' => 'later', 'patient' => (string) $p->getKey(), 'patient_q' => 'রহিমা', 'name' => 'নমুনা রহিমা', 'mobile' => '01711000001', 'agreed' => '1', 'sms' => '1', 'how' => 'present', 'given_by' => 'patient'];
        $this->from(route('panel.diag_bills.create'))->post(route('panel.diag_patients.quick'), $form + ['form_key' => (string) Str::uuid()])->assertForbidden();
        $this->post(route('panel.diag_bills.store'), ['tests' => []] + $form + ['form_key' => (string) Str::uuid()])->assertSessionHasErrors('tests');
        $kept = (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('রহিমা', $kept);
        $this->assertStringNotContainsString('1711000001', $kept);
        $this->clear($this->get(route('panel.diag_bills.create')))->assertDontSee('রহিমা')->assertDontSee('1711000001');
        $this->post(route('panel.diag_bills.store'), $form + ['form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertNull(DiagBill::query()->where('number', 2)->sole()->patient_id);
        // No SMS goes, by itself or by hand.
        $this->clock('2027-01-13 10:00');
        $this->assertSame(0, PaperSms::run());
        $this->not('sms_shut', fn () => PaperSms::send($this->chamber, $bill->refresh(), $this->by()));
        $this->clear($this->get(route('panel.diag_ready.sms', $bill)))->assertDontSee('রহিমা')->assertDontSee('1711000001');
        $this->assertSame([0, 1], [SmsMessage::query()->count(), ChamberPatient::query()->count()]);
        $this->assertNowhereInCentre('রহিমা', '1711000001');
    }

    public function test_the_page_of_an_sms_is_offered_only_to_who_may_open_it(): void
    {
        $this->openCentreGate();
        $bill = $this->bill('AB', ['patient_id' => (string) $this->patient(sms: true)->getKey()]);
        Ready::mark($this->chamber, $bill, null, $this->by());
        $to = route('panel.diag_ready.sms', $bill);
        $pages = [route('panel.diag_ready.index', ['list' => 'ready']), route('panel.diag_bills.show', $bill)];

        foreach ($pages as $page) {
            $this->clear($this->get($page))->assertSee($to);
        }

        $this->asChamberStaff('manager', without: ['health.diagnostic.patient.view', 'health.diagnostic.patient.manage']);

        foreach ($pages as $page) {
            $this->clear($this->get($page))->assertDontSee($to);
        }

        $this->get($to)->assertForbidden();
        // While the gate is shut there is a text to copy for everybody who sends.
        $this->shutGate();
        $this->clear($this->get($pages[0]))->assertSee($to);
        $this->clear($this->get($to))->assertDontSee('রহিমা');
    }

    public function test_only_a_super_admin_opens_a_gate(): void
    {
        foreach (['operations', 'support'] as $role) {
            $this->signInAdmin([$role]);
            $this->get(route('admin.referral_fees.index'))->assertOk();
            $this->get(route('admin.chamber_patients.index'))->assertOk();
            $this->post(route('admin.referral_fees.open'), ['lawyer' => 'নমুনা', 'opinion_on' => '2027-01-01', 'words' => 'নমুনা মত লেখা হলো'])->assertForbidden();
            $this->post(route('admin.chamber_patients.open'), ['house' => 'diagnostic', 'lawyer' => 'নমুনা', 'opinion_on' => '2027-01-01', 'words' => 'নমুনা মত লেখা হলো', 'keep_months' => '12'])->assertForbidden();
        }

        $this->assertSame([0, 0], [DB::table('chamber_patient_gates')->count(), DB::table('diag_referral_gates')->count()]);
    }
}
