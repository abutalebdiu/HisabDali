<?php

namespace App\Modules\EduTutor\Tests;

use App\Models\BusinessModule;
use App\Modules\Parties\Models\Party;
use App\Modules\EduMessages\Support\FeeDaySms;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Students;
use App\Modules\EduTutor\Support\FeeDayNotice;
use App\Modules\EduTutor\Support\Tuitions;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M75 Review of privacy, walls and permissions of a private tutor: no name of a child outside of his pages, every route from outside, refused forms, SMS with a yes only. Names are invented. Added by hand (batch 44). */
class TutorPrivacyReviewTest extends TestCase
{
    use RefreshDatabase;
    use TutorSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTutor();
    }

    /** @return list<OneRoute> */
    private function routes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (OneRoute $r) => preg_match('/^panel\.tutor_/', (string) $r->getName()) === 1));
    }

    /** @param list<OneRoute> $routes @param array<string, string> $ids @return array<string, int> */
    private function send(array $routes, array $ids): array
    {
        $out = [];

        foreach ($routes as $r) {
            $with = array_map(fn (string $p) => $ids[$p] ?? (string) Str::uuid(), array_combine($r->parameterNames(), $r->parameterNames()));
            $out[$r->methods()[0].' '.$r->getName()] = $this->call($r->methods()[0], route($r->getName(), $with, false), $this->form(['day' => '2027-01-12', 'month' => '2027-01', 'yes' => '1', 'sure' => '1', 'why' => 'other', 'reason' => 'other', 'last' => '2027-01-12', 'starts_on' => '2027-01-12', 'kind' => 'sms', 'given' => '1', 'how' => 'phone', 'group' => $ids['group'] ?? null]))->getStatusCode();
        }

        return $out;
    }

    private function state(): string
    {
        return collect(['edu_students', 'edu_consents', 'edu_enrolments', 'edu_batches', 'edu_charges', 'edu_receipts', 'edu_fee_heads', 'edu_fee_rates', 'edu_fee_terms', 'edu_sessions', 'edu_messages', 'schedules', 'parties'])
            ->map(fn (string $t) => (string) DB::table($t)->when(DB::getSchemaBuilder()->hasColumn($t, 'business_id'), fn ($q) => $q->where('business_id', $this->tutor->getKey()))->selectRaw("md5(coalesce(string_agg({$t}::text, ',' order by id), '')) as h")->value('h'))->implode('|');
    }

    public function test_no_route_opens_from_outside_without_a_key_or_with_the_module_off(): void
    {
        $place = $this->place();
        $student = $this->student();
        $charge = (string) DB::table('edu_charges')->value('id');
        $ids = ['tuition' => (string) $place->getKey(), 'student' => (string) $student->getKey(), 'party' => (string) $student->party_id, 'charge' => $charge, 'head' => (string) DB::table('edu_fee_heads')->value('id'), 'lesson' => (string) DB::table('schedules')->where('business_id', $this->tutor->getKey())->value('id'), 'group' => (string) $place->group_id];
        $routes = $this->routes();
        $this->assertGreaterThan(60, count($routes));
        $own = array_values(array_filter($routes, fn (OneRoute $r) => $r->parameterNames() !== []));
        $was = $this->state();
        $this->asHelper(['core.business.profile.view', 'core.report.dashboard.view', 'core.party.party.view']);

        foreach ($this->send($routes, $ids) as $what => $status) {
            $this->assertSame(403, $status, $what);
        }

        // Another tutor, and a coaching centre.
        foreach (['tutor', 'coaching'] as $type) {
            $this->signInOwner($type);

            foreach ($this->send($own, $ids) as $what => $status) {
                $this->assertContains($status, str_starts_with($what, 'GET') ? [404, 302] : [404, 403, 302], $type.' '.$what);
            }
        }

        $this->asOwner();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->tutor->getKey(), 'module' => 'M75'], ['enabled' => false]);
        ModuleSwitch::flush();
        $this->freshAccess();

        foreach ($this->send($routes, $ids) as $what => $status) {
            $this->assertContains($status, [302, 403, 404], $what);
        }

        $this->assertSame($was, $this->state());
    }

    public function test_the_name_of_a_place_says_no_name_of_a_child(): void
    {
        foreach (['রাফি', 'রাফির বাসা', 'রাফিদের বাসা, গণিত', 'গণিত (রাফি)', 'নমুনা রাফি'] as $name) {
            $this->post(route('panel.tutor_tuitions.store'), $this->form(['place' => $name]))->assertSessionHasErrors('place');
        }

        $this->post(route('panel.tutor_tuitions.store'), $this->form(['place' => "Rafi's home", 'name' => 'Nomuna Rafi']))->assertSessionHasErrors('place');
        // A part of the town that only begins like a title is no name.
        $this->post(route('panel.tutor_tuitions.store'), $this->form(['place' => 'মোহাম্মদপুর, সপ্তম', 'name' => 'মোহাম্মদ রাফি']))->assertSessionHasNoErrors();
        $this->assertSame(1, EduStudent::query()->count());
    }

    public function test_a_refused_form_lies_sealed_and_no_name_stands_outside(): void
    {
        $this->post(route('panel.tutor_tuitions.store'), $this->form(['fee' => '']))->assertSessionHasErrors('fee');
        $kept = (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('রাফি', $kept);
        $this->assertStringNotContainsString('1712002999', $kept);
        $this->get(route('panel.tutor_tuitions.create'))->assertOk()->assertSee('নমুনা রাফি');

        $this->post(route('panel.tutor_tuitions.store'), $this->form(['consent_sms' => '1']))->assertSessionHasNoErrors();
        SmsWallet::credit($this->tutor, 50, 'purchase');
        Tuitions::remind($place = Tuitions::query($this->tutor)->sole(), true);
        MessageSettings::save($this->tutor, 'tutor', ['dues' => true, 'remind' => true]);
        $this->clock('2027-02-05 10:10');
        \App\Modules\EduFees\Support\MonthRun::run();
        FeeDayNotice::run();
        FeeDaySms::run();
        $sms = SmsMessage::query()->sole();
        $this->assertStringNotContainsString('রাফি', $sms->body);
        $all = '';

        foreach (['audit_logs', 'notifications', 'vouchers', 'voucher_lines', 'sms_messages', 'edu_messages', 'edu_students', 'edu_batches', 'edu_groups', 'schedules', 'operations', 'edu_charges'] as $t) {
            $all .= DB::getSchemaBuilder()->hasTable($t) ? (string) DB::table($t)->selectRaw("coalesce(string_agg(to_jsonb({$t})::text, ' '), '') as t")->value('t') : '';
        }

        $this->assertStringNotContainsString('রাফি', $all);

        // Somebody who helps with the money only.
        $this->asHelper(['core.business.profile.view', 'core.report.dashboard.view', 'education.tutor.fee.view', 'education.tutor.fee.take', 'education.tutor.lesson.view', 'education.tutor.report.view', 'education.tutor.message.send', 'core.notification.sms.view']);
        $student = $this->student();

        foreach ([route('panel.tutor_fees.index'), route('panel.tutor_fees.dues'), route('panel.tutor_fees.ahead'), route('panel.tutor_fees.receipts'), route('panel.tutor_fees.student', $student), route('panel.tutor_fees.take', $student->party_id), route('panel.tutor_days.index'), route('panel.tutor_days.month', ['group' => $place->group_id]), route('panel.tutor_report.index'), route('panel.tutor_messages.index'), route('panel.sms.index'), url('/panel')] as $url) {
            $response = $this->get($url);
            $this->assertContains($response->getStatusCode(), [200, 403], $url);
            $this->assertStringNotContainsString('রাফি', (string) $response->getContent(), $url);
        }
    }

    public function test_without_a_yes_to_sms_nothing_goes_and_a_yes_taken_back_ends_all(): void
    {
        SmsWallet::credit($this->tutor, 50, 'purchase');
        $place = $this->place($this->person(sms: false) + ['due_day' => 12, 'pays' => 'ahead']);
        Tuitions::remind($place, true);
        MessageSettings::save($this->tutor, 'tutor', ['dues' => true, 'remind' => true]);
        $this->assertSame([0, 0], [FeeDaySms::run(), SmsMessage::query()->count()]);
        $student = $this->student();
        Students::refuse($student, 'data', 'phone', '2027-01-12', (string) $this->owner->getKey());
        $student->refresh();
        // What is owed keeps the name until it is settled; he is here no more and no SMS goes.
        $this->assertNotNull($student->left_on);
        $this->assertSame(0, FeeDaySms::run());
        $this->assertStringNotContainsString('রাফি', (string) DB::table('edu_students')->selectRaw("string_agg(edu_students::text, ' ') as t")->value('t'));
    }

    public function test_no_worker_and_no_empty_wallet_every_hour(): void
    {
        $this->assertNotContains('worker', Party::offeredRoles($this->tutor));
        $place = $this->place(['due_day' => 12, 'pays' => 'ahead']);
        Tuitions::remind($place, true);
        MessageSettings::save($this->tutor, 'tutor', ['dues' => true, 'remind' => true]);
        $this->assertSame([0, 0, 0], [FeeDaySms::run(), FeeDaySms::run(), SmsMessage::query()->count()]);
        SmsWallet::credit($this->tutor, 50, 'purchase');
        $this->assertSame([1, 0], [FeeDaySms::run(), FeeDaySms::run()]);
    }
}
