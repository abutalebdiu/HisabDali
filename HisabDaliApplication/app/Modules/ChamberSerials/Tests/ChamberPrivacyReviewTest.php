<?php

namespace App\Modules\ChamberSerials\Tests;

use App\Models\BusinessModule;
use App\Modules\ChamberFees\Support\VisitFees;
use App\Modules\ChamberPatients\Models\ChamberConsent;
use App\Modules\ChamberPatients\Models\ChamberPatient;
use App\Modules\ChamberPatients\Support\PatientConsents;
use App\Modules\ChamberPatients\Support\Patients;
use App\Modules\ChamberPatients\Tests\PatientSetup;
use App\Modules\ChamberSerials\Models\ChamberMessage;
use App\Modules\ChamberSerials\Support\Serials;
use App\Modules\ChamberSerials\Support\SerialSms;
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
use Tests\TestCase;

/** M76 Review of privacy, walls and permissions of a chamber: every route from outside, no copy of a number after a name is taken off, the gate shut, opened and shut again. Names and mobiles are invented. Added by hand (batch 44). */
class ChamberPrivacyReviewTest extends TestCase
{
    use PatientSetup;
    use RefreshDatabase;

    private const NAMES = ['নমুনা রহিমা', '1711000001'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    /** @return list<OneRoute> */
    private function routes(string $prefix): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (OneRoute $r) => preg_match('/^'.$prefix.'/', (string) $r->getName()) === 1));
    }

    /** Sends every route, with these ids where one stands in the address. @param array<string, string> $ids @return array<string, int> "POST name" => status */
    private function send(array $routes, array $ids): array
    {
        $out = [];

        foreach ($routes as $r) {
            $with = array_map(fn (string $p) => $ids[$p] ?? (string) Str::uuid(), array_combine($r->parameterNames(), $r->parameterNames()));
            $method = $r->methods()[0];
            $out[$method.' '.$r->getName()] = $this->call($method, route($r->getName(), $with, false), ['sure' => '1', 'to' => 'done', 'why' => 'other', 'reason' => 'other', 'name' => 'x', 'kind' => 'data', 'given' => '0', 'how' => 'phone', 'given_by' => 'patient', 'day' => '2027-01-14', 'seen' => ''])->getStatusCode();
        }

        return $out;
    }

    private function state(): string
    {
        return collect(['chamber_patients', 'chamber_consents', 'chamber_serials', 'chamber_fees', 'chamber_fee_rates', 'chamber_messages', 'schedules', 'sms_messages'])
            ->map(fn (string $t) => (string) DB::table($t)->where('business_id', $this->chamber->getKey())->selectRaw("md5(coalesce(string_agg({$t}::text, ',' order by id), '')) as h")->value('h'))->implode('|');
    }

    /** @return array<string, string> ids of this chamber by the names in the addresses */
    private function filled(): array
    {
        $this->openGate();
        $sitting = $this->hours();
        $rate = $this->rate();
        $patient = $this->patient(sms: true);
        $serial = $this->give(['patient' => (string) $patient->getKey()]);
        Serials::step($serial, 'done', $this->by());
        $fee = $this->took($serial->refresh());

        return ['patient' => (string) $patient->getKey(), 'serial' => (string) $serial->getKey(), 'sitting' => (string) $sitting->getKey(), 'fee' => (string) $fee->getKey(), 'chamberFeeRate' => (string) $rate->getKey()];
    }

    public function test_no_route_opens_for_another_chamber_or_without_a_key_or_with_the_module_off(): void
    {
        $ids = $this->filled();
        $routes = $this->routes('panel\.chamber_(patients|serials|hours|fees|fee_rates|income)\.');
        $this->assertGreaterThan(40, count($routes));
        $own = array_values(array_filter($routes, fn (OneRoute $r) => $r->parameterNames() !== []));
        $was = $this->state();

        // Another chamber with all keys: never a page, never a change.
        $this->signInOwner('doctor');

        foreach ($this->send($own, $ids) as $what => $status) {
            $this->assertContains($status, str_starts_with($what, 'GET') ? [404, 302] : [404, 403, 302], $what);
        }

        $this->assertSame($was, $this->state());

        // Somebody of this chamber without any of its keys, and a viewer.
        foreach (['data_entry', 'viewer'] as $role) {
            $this->asChamberStaff($role, without: $role === 'viewer' ? [] : array_values(preg_grep('/^health\./', array_keys(Permissions::all()))));

            foreach ($this->send($routes, $ids) as $what => $status) {
                $this->assertSame(403, $status, $role.' '.$what);
            }
        }

        // The module off: also for the owner.
        $this->asDoctor();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->chamber->getKey(), 'module' => 'M76'], ['enabled' => false]);
        ModuleSwitch::flush();
        $this->freshAccess();

        foreach ($this->send($routes, $ids) as $what => $status) {
            $this->assertContains($status, [403, 404, 302], $what);
        }

        $this->assertSame($was, $this->state());
    }

    public function test_templates_of_roles(): void
    {
        $all = Permissions::templates();
        // Batch 45: a viewer sees prices, reagents, animals and vaccines (M77, M78), but no bill, no name, no money of a doctor, no income.
        $this->assertSame([], array_values(preg_grep('/^(health\.(chamber|diagnostic\.(bill|patient|referrer|income|ready|message)|vet\.(report|fee|message))|education\.tutor|education\.coaching\.(presence|pay|cost|profit|student|fee))/', $all['viewer'])));
        $this->assertSame([], array_values(preg_grep('/^(health\.chamber\.(income|pay|hours|fee\.manage)|education\.coaching\.(pay|cost|profit)|education\.tutor\.(report|fee\.manage|message))/', $all['data_entry'])));
    }

    public function test_after_a_name_is_taken_off_no_sms_keeps_the_number(): void
    {
        $this->openGate();
        $this->switchSms(['sms_given' => true, 'sms_near' => true]);
        $p = $this->patient(sms: true);
        // An empty wallet by itself: nothing is even tried.
        $serial = $this->give(['patient' => (string) $p->getKey(), 'by_phone' => true]);
        $this->assertSame(0, SmsMessage::query()->count());
        $this->assertGreaterThan(0, DB::table('notifications')->where('type', 'chamber.sms_empty')->count());

        // One that failed, then one that went: both carried the number.
        SmsWallet::credit($this->chamber, 50, 'purchase');
        $refuses = new class implements SmsGateway
        {
            public bool $no = true;

            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                return $this->no ? ['ok' => false, 'provider_ref' => null, 'error' => 'gateway_failed'] : ['ok' => true, 'provider_ref' => 'x', 'error' => null];
            }
        };
        $this->app->instance(SmsGateway::class, $refuses);

        try {
            SerialSms::send($this->chamber, $serial, $this->by());
            $this->fail('It went.');
        } catch (\App\Modules\ChamberPatients\Support\ChamberException $e) {
            $this->assertSame('sms_failed', $e->reason);
        }

        $refuses->no = false;
        SerialSms::send($this->chamber, $serial, $this->by());
        $this->assertSame([2, 1], [SmsMessage::query()->count(), ChamberMessage::query()->count()]);
        Patients::refuse($p, 'data', 'phone', 'patient', $this->by());
        $this->assertSame([''], SmsMessage::query()->distinct()->pluck('mobile')->all());
        $this->assertStringNotContainsString('1711000001', (string) DB::table('sms_messages')->selectRaw("string_agg(sms_messages::text, ' ') as t")->value('t'));
        $this->assertNowhere(...self::NAMES);
    }

    public function test_a_closed_chamber_of_a_deleted_account_keeps_no_number_in_the_sms(): void
    {
        $this->openGate();
        SmsWallet::credit($this->chamber, 50, 'purchase');
        $this->switchSms(['sms_given' => true]);
        $this->give(['patient' => (string) $this->patient(sms: true)->getKey()]);
        $this->assertSame(1, SmsMessage::query()->where('mobile', '+8801711000001')->count());
        DB::table('businesses')->where('id', $this->chamber->getKey())->update(['status' => 'closed']);
        Serials::forget($this->by());
        $this->assertSame([1, 0, 0], [DB::table('sms_messages')->count(), DB::table('sms_messages')->where('mobile', '!=', '')->count(), DB::table('chamber_messages')->count()]);
    }

    public function test_a_yes_to_one_thing_is_no_yes_to_another(): void
    {
        $this->openGate();
        $p = $this->patient();
        $this->post(route('panel.chamber_patients.consent', $p), ['kind' => 'data', 'given' => '1', 'how' => 'phone', 'given_by' => 'patient'])->assertSessionHasErrors('kind');
        $this->assertSame(['data'], ChamberConsent::query()->pluck('kind')->all());
        $this->assertFalse(PatientConsents::sms($this->chamber, [(string) $p->getKey()])[(string) $p->getKey()]);

        // Without the tick nothing is agreed, whatever else the form says.
        $this->post(route('panel.chamber_serials.store'), ['day' => '2027-01-12', 'kind' => 'new', 'came' => 'here', 'name' => 'নমুনা করিম', 'mobile' => '01711000002', 'how' => 'present', 'given_by' => 'patient', 'sms' => '1'])->assertSessionHasErrors('how');
        $this->assertSame([1, 0], [ChamberPatient::query()->count(), DB::table('chamber_serials')->count()]);
    }

    public function test_the_same_form_once_more_brings_back_no_name_and_no_yes(): void
    {
        $this->openGate();
        $form = ['day' => '2027-01-12', 'kind' => 'new', 'came' => 'here', 'name' => 'নমুনা রহিমা', 'mobile' => '01711000001', 'agreed' => '1', 'sms' => '1', 'how' => 'present', 'given_by' => 'patient', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.chamber_serials.store'), $form)->assertSessionHasNoErrors();
        $p = ChamberPatient::query()->sole();
        Patients::refuse($p, 'sms', 'phone', 'patient', $this->by());
        $this->post(route('panel.chamber_serials.store'), $form)->assertSessionHasNoErrors();
        $this->assertFalse(PatientConsents::sms($this->chamber, [(string) $p->getKey()])[(string) $p->getKey()]);
        Patients::refuse($p, 'data', 'phone', 'patient', $this->by());
        $this->post(route('panel.chamber_serials.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame([1, 0, 1], [ChamberPatient::query()->count(), ChamberPatient::query()->whereNull('wiped_at')->count(), DB::table('chamber_serials')->count()]);

        // The form of the list too.
        $add = ['form_key' => (string) Str::uuid()] + $form;
        $this->post(route('panel.chamber_patients.store'), $add)->assertSessionHasNoErrors();
        $this->post(route('panel.chamber_patients.wipe_all'), ['sure' => '1']);
        $this->post(route('panel.chamber_patients.store'), $add);
        $this->assertSame(0, ChamberPatient::query()->whereNull('wiped_at')->count());
        $this->assertNowhere(...self::NAMES);
    }

    public function test_shut_opened_and_shut_again(): void
    {
        $form = ['day' => '2027-01-12', 'kind' => 'new', 'came' => 'here', 'name' => 'নমুনা রহিমা', 'mobile' => '01711000001', 'agreed' => '1', 'sms' => '1', 'how' => 'present', 'given_by' => 'patient'];
        $this->post(route('panel.chamber_serials.store'), $form)->assertSessionHasErrors('name');
        $this->assertNowhere(...self::NAMES);
        $this->openGate();
        SmsWallet::credit($this->chamber, 50, 'purchase');
        $this->switchSms(['sms_given' => true, 'sms_near' => true, 'sms_before' => true]);
        $p = $this->patient(sms: true);
        $this->shutGate();
        $first = $this->give(['by_phone' => true]);
        $serial = null;

        foreach ([fn () => $serial = $this->give(['patient' => (string) $p->getKey()]), fn () => Patients::agree($p, 'phone', 'patient', $this->by()), fn () => Patients::change($p, ['name' => 'নমুনা সালমা']), fn () => $this->patient('নমুনা করিম', '01711000002')] as $do) {
            $this->not('shut', $do);
        }

        // Booked while it was open, then shut: no number goes, near or the evening before.
        DB::table('chamber_serials')->insert(['patient_id' => (string) $p->getKey(), 'day' => '2027-01-13', 'number' => 1, 'id' => (string) Str::uuid(), 'form_key' => null] + (array) DB::table('chamber_serials')->where('id', $first->getKey())->first());
        DB::table('chamber_serials')->where('id', $first->getKey())->update(['patient_id' => (string) $p->getKey()]);
        $this->clock('2027-01-12 18:30');
        $this->assertSame(0, SerialSms::run());
        Serials::step($this->give(), 'in', $this->by());
        $this->assertSame(0, SmsMessage::query()->count());

        foreach ([route('panel.chamber_patients.index'), route('panel.chamber_patients.show', $p), route('panel.chamber_patients.paper', ['patient' => (string) $p->getKey()]), route('panel.chamber_serials.index', ['patient' => (string) $p->getKey()]), route('panel.chamber_serials.show', $first), route('panel.chamber_serials.book'), route('panel.chamber_serials.coming'), route('panel.chamber_serials.screen'), route('panel.chamber_serials.print'), url('/panel'), route('panel.sms.index')] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('রহিমা', $html, $url);
            $this->assertStringNotContainsString('1711000001', $html, $url);
        }
    }

    public function test_a_refused_form_lies_sealed_in_the_session(): void
    {
        $this->openGate();
        $form = ['day' => '2027-01-12', 'kind' => 'new', 'came' => 'here', 'name' => 'নমুনা রহিমা', 'mobile' => '01711000001', 'how' => 'present', 'given_by' => 'patient'];
        $p = $this->patient('নমুনা সালমা', '01711000009');

        foreach ([[route('panel.chamber_serials.store'), $form], [route('panel.chamber_serials.store'), ['kind' => ''] + $form], [route('panel.chamber_patients.store'), $form], [route('panel.chamber_patients.search'), ['q' => str_repeat('নমুনা রহিমা 01711000001 ', 6)]]] as [$to, $data]) {
            $this->post($to, $data)->assertSessionHasErrors();
            $kept = (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE);

            foreach (self::NAMES as $name) {
                $this->assertStringNotContainsString($name, $kept, $to);
            }
        }

        $this->put(route('panel.chamber_patients.update', $p), ['name' => '', 'mobile' => '01711000001'])->assertSessionHasErrors('name');
        $this->assertStringNotContainsString('1711000001', (string) json_encode(session()->all()));

        // An SMS put right by hand in the common list says no number in the change log.
        SmsWallet::credit($this->chamber, 50, 'purchase');
        $this->switchSms(['sms_given' => true]);
        $this->give(['patient' => (string) $this->patient(sms: true)->getKey()]);
        $this->post(route('panel.sms.status', SmsMessage::query()->sole()), ['status' => 'failed', 'error' => 'not reached'])->assertSessionHasNoErrors();
        $this->assertNowhere(...self::NAMES);
    }

    public function test_who_lacks_the_key_reads_no_name_and_no_earlier_visit(): void
    {
        $this->openGate();
        $this->rate();
        $p = $this->patient(sms: true);
        $before = $this->give(['day' => '2027-01-04', 'sure' => true, 'patient' => (string) $p->getKey()]);
        Serials::step($before, 'done', $this->by());
        $serial = $this->give(['patient' => (string) $p->getKey()]);
        $take = route('panel.chamber_fees.take', ['serial' => (string) $serial->getKey()]);
        $this->get($take)->assertOk()->assertSee('০৪-০১-২০২৭');
        $this->asChamberStaff('manager', without: ['health.chamber.patient.view', 'health.chamber.patient.manage']);
        $this->get($take)->assertOk()->assertDontSee('০৪-০১-২০২৭');
        $this->post(route('panel.chamber_serials.store'), ['day' => '2027-01-12', 'kind' => 'old', 'came' => 'here', 'patient' => (string) $p->getKey(), 'sure' => '1'])->assertSessionHasErrors('patient');
        $receipt = VisitFees::take($this->chamber, $serial, ['kind' => 'new', 'paisa' => 80000, 'less' => 30000, 'why' => 'poor', 'day' => '2027-01-12', 'account_id' => $this->till(), 'form_key' => (string) Str::uuid()], $this->by(), true);

        foreach ([route('panel.chamber_serials.index'), route('panel.chamber_serials.show', $serial), route('panel.chamber_serials.print'), route('panel.chamber_serials.screen'), route('panel.chamber_fees.index'), route('panel.chamber_fees.receipt', $receipt), route('panel.chamber_fees.receipt.print', $receipt), route('panel.chamber_income.index'), url('/panel'), route('panel.vouchers.show', $receipt->voucher_id), route('panel.schedules.index')] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('রহিমা', $html, $url);
            $this->assertStringNotContainsString('1711000001', $html, $url);
            $this->assertStringNotContainsString((string) $p->getKey(), $html, $url);
        }

        // Who gets it cheaper because he is poor is not told in the change log.
        $this->assertNowhere('poor', 'অসচ্ছল', ...self::NAMES);
    }
}
