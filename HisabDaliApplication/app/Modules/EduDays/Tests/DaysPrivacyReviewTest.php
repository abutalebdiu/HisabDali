<?php

namespace App\Modules\EduDays\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduDays\Models\EduPresence;
use App\Modules\EduDays\Models\EduSession;
use App\Modules\EduDays\Support\AbsentSms;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.03 to M74.05, M75.03 Review of privacy, walls and permissions: every route from outside, ids of others inside a form, no copy of an attendance after the consent is taken back. Names are invented. Added by hand (batch 44). */
class DaysPrivacyReviewTest extends TestCase
{
    use DaySetup;
    use RefreshDatabase;

    /** Sends every route of these pages. @param array<string, string> $ids @return array<string, int> "POST name" => status */
    private function send(string $prefix, array $ids = []): array
    {
        $out = [];

        foreach (Route::getRoutes()->getRoutes() as $r) {
            if (preg_match('/^'.$prefix.'/', (string) $r->getName()) === 1) {
                $with = array_map(fn (string $p) => $ids[$p] ?? (string) Str::uuid(), array_combine($r->parameterNames(), $r->parameterNames()));
                $out[$r->methods()[0].' '.$r->getName()] = $this->call($r->methods()[0], route($r->getName(), $with, false), ['sure' => '1', 'yes' => '1', 'reason' => 'test words', 'why' => 'test words'] + $ids)->getStatusCode();
            }
        }

        $this->assertNotSame([], $out);

        return $out;
    }

    private function said(): string
    {
        $all = '';

        foreach (['audit_logs', 'notifications', 'vouchers', 'voucher_lines', 'journal_entries', 'journal_lines', 'edu_sessions', 'edu_presences', 'edu_messages', 'sms_messages', 'schedules', 'operations'] as $t) {
            $all .= DB::getSchemaBuilder()->hasTable($t) ? (string) DB::table($t)->selectRaw("coalesce(string_agg(to_jsonb({$t})::text, ' '), '') as t")->value('t') : '';
        }

        return $all;
    }

    public function test_no_route_opens_from_outside_without_a_key_or_with_the_module_off(): void
    {
        $batch = $this->batch();
        $this->lesson($batch);
        $one = $this->admit($batch->group, 'নমুনা এক', 1);
        $s = $this->writeDay($batch, '2027-01-11', ['presences' => [(string) $one->id => 'absent']]);
        $ids = ['session' => (string) $s->id, 'group' => (string) $batch->group_id, 'teacher' => (string) $this->teacher()->getKey(), 'batch' => (string) $batch->getKey()];
        $mine = 'panel\.coaching_(days|pay|costs|profit)\.';
        $was = fn () => md5((string) DB::table('edu_sessions')->selectRaw("string_agg(edu_sessions::text, ' ') as t")->value('t').DB::table('edu_presences')->selectRaw("string_agg(edu_presences::text, ' ') as t")->value('t').DB::table('vouchers')->count());
        $before = $was();

        foreach (['data_entry', 'viewer'] as $role) {
            $this->asEduStaff($role, without: $role === 'viewer' ? [] : array_values(preg_grep('/^education\./', array_keys(Permissions::all()))));

            foreach ($this->send($mine, $ids) as $what => $status) {
                // The voucher of the last one is looked for first, and there is none.
                $this->assertSame(str_ends_with($what, 'coaching_costs.undo') ? 404 : 403, $status, $role.' '.$what);
            }
        }

        // Another centre with all keys: neither a page of this one nor a change.
        $this->signInOwner('coaching');

        foreach (['panel.coaching_days.lesson' => ['group' => $ids['group'], 'day' => '2027-01-11', 'from' => '17:00'], 'panel.coaching_days.sheet' => ['group' => $ids['group']], 'panel.coaching_days.sheet.excel' => ['group' => $ids['group']], 'panel.coaching_days.sheet.print' => ['group' => $ids['group']], 'panel.coaching_days.tell' => ['session' => $ids['session']], 'panel.coaching_pay.teacher' => ['teacher' => $ids['teacher']]] as $name => $with) {
            $this->get(route($name, $with))->assertNotFound();
        }

        $this->post(route('panel.coaching_days.store'), $this->dayForm($batch, '2027-01-11', ['session' => (string) $s->id, 'presences' => [(string) $one->id => 'present']]))->assertNotFound();
        $this->post(route('panel.coaching_days.undo', $s))->assertNotFound();
        $this->post(route('panel.coaching_days.tell.send', $s), ['pick' => [(string) $one->id], 'yes' => '1'])->assertNotFound();

        // A tutor and a school: the pages of a centre are not theirs, and a batch of the centre is no place of the tutor.
        [, , $place] = $this->tutor();

        foreach ($this->send($mine, $ids) as $what => $status) {
            $this->assertContains($status, [302, 403, 404], $what);
        }

        $this->post(route('panel.tutor_days.store'), $this->dayForm($batch, '2027-01-11'))->assertNotFound();
        $this->post(route('panel.tutor_days.undo', $s))->assertNotFound();
        $this->get(route('panel.tutor_days.month', ['group' => $ids['group']]))->assertNotFound();
        $this->assertSame($before, $was());

        // The centre itself: a place of a tutor, and its own module switched off.
        $this->openHouse('coaching');
        $this->post(route('panel.coaching_days.store'), $this->dayForm($place, '2027-01-12'))->assertNotFound();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->coaching->getKey(), 'module' => 'M74'], ['enabled' => false]);
        ModuleSwitch::flush();
        $this->freshAccess();

        foreach ($this->send($mine, $ids) as $what => $status) {
            $this->assertContains($status, [302, 403, 404], $what);
        }

        $this->assertSame($before, $was());
    }

    public function test_ids_of_others_inside_a_form_change_nothing(): void
    {
        $batch = $this->batch();
        $this->lesson($batch);
        $one = $this->admit($batch->group, 'নমুনা এক', 1);
        $other = $this->admit($this->batch('Batch B')->group, 'নমুনা দুই', 1);
        $strange = $this->admit($this->group(house: 'school'), 'নমুনা তিন', 1);
        ['user' => $u, 'business' => $b] = $this->signInOwner('coaching');
        $far = Teachers::add($b, ['name' => 'Far Teacher'], (string) $u->getKey());
        $this->openHouse('coaching');
        $all = array_fill_keys([(string) $one->id, (string) $other->id, (string) $strange->id], 'absent');
        $this->post(route('panel.coaching_days.store'), $this->dayForm($batch, '2027-01-11', ['presences' => $all, 'teacher' => (string) $far->party_id]))->assertSessionHasErrors('teacher');
        $this->assertSame(0, EduSession::query()->withoutGlobalScopes()->count());
        $this->post(route('panel.coaching_days.store'), $this->dayForm($batch, '2027-01-11', ['presences' => $all]))->assertSessionHasNoErrors();
        $this->assertSame([(string) $one->id], EduPresence::query()->withoutGlobalScopes()->pluck('student_id')->map(strval(...))->all());
        $this->assertStringNotContainsString('নমুনা', AuditLog::query()->withoutGlobalScopes()->where('event', 'like', '%lesson%')->get()->toJson(JSON_UNESCAPED_UNICODE));
    }

    public function test_the_file_of_the_sheet_has_the_key_of_all_files_and_pages_without_the_key_have_no_name(): void
    {
        $batch = $this->batch();
        $this->lesson($batch);
        $one = $this->admit($batch->group, 'নমুনা এক', 1);
        $s = $this->writeDay($batch, '2027-01-11', ['presences' => [(string) $one->id => 'absent']]);
        $excel = route('panel.coaching_days.sheet.excel', ['group' => $batch->group_id]);
        $this->get($excel)->assertOk();
        $pages = [route('panel.coaching_days.index', ['day' => '2027-01-11']), route('panel.coaching_days.lesson', ['group' => $batch->group_id, 'day' => '2027-01-11', 'from' => '17:00']), route('panel.coaching_days.sheet', ['group' => $batch->group_id]), route('panel.coaching_days.sheet.print', ['group' => $batch->group_id])];
        $this->asEduStaff('manager', without: ['core.report.report.export', 'education.coaching.student.view', 'education.coaching.student.manage']);
        $this->get($excel)->assertForbidden();
        $this->get($pages[2])->assertOk()->assertDontSee('/sheet/excel');

        foreach ([...$pages, route('panel.coaching_days.tell', $s)] as $url) {
            $html = (string) $this->get($url)->getContent();
            $this->assertStringNotContainsString('নমুনা এক', $html, $url);
            $this->assertStringNotContainsString(substr((string) $one->party->mobile, 3), $html, $url);
        }
    }

    public function test_a_consent_taken_back_leaves_no_copy_of_the_attendance(): void
    {
        $batch = $this->batch();
        $this->lesson($batch);
        [$one, $two] = [$this->admit($batch->group, 'নমুনা এক', 1), $this->admit($batch->group, 'নমুনা দুই', 2)];
        $s = $this->writeDay($batch, '2027-01-11', ['presences' => [(string) $one->id => 'absent', (string) $two->id => 'absent']]);
        MessageSettings::save($this->coaching, 'coaching', ['absent' => true]);
        SmsWallet::credit($this->coaching, 50, 'purchase');
        AbsentSms::send($this->coaching->refresh(), $s, null, $this->eduUserId());
        $this->assertSame(2, SmsMessage::query()->where('body', '!=', '')->count());
        [$mobile, $party] = [(string) $one->party->mobile, (string) $one->party_id];
        Students::refuse($one, 'data', 'phone', '2027-01-12', $this->eduUserId());
        $this->assertSame([1, 1], [EduPresence::query()->count(), EduMessage::query()->where('kind', 'absent')->count()]);
        $this->assertSame([0, 0, 1], [SmsMessage::query()->where('mobile', $mobile)->count(), SmsMessage::query()->where('party_id', $party)->count(), SmsMessage::query()->where('body', '')->count()]);
        // That of the other child stays, and the list of SMS opens.
        $this->assertSame(1, SmsMessage::query()->where('mobile', $two->party->mobile)->where('body', '!=', '')->count());
        $this->get(route('panel.sms.index'))->assertOk();
        $this->get(route('panel.sms.show', SmsMessage::query()->where('body', '')->sole()))->assertOk();
        $this->assertStringNotContainsString('নমুনা এক', $this->said());
    }

    public function test_an_empty_wallet_writes_no_sms_every_five_minutes(): void
    {
        $batch = $this->batch();
        $this->lesson($batch, ['mon', 'tue'], '09:00', '10:00');
        $one = $this->admit($batch->group, 'নমুনা এক', 1);
        MessageSettings::save($this->coaching, 'coaching', ['absent' => true, 'absent_self' => true]);
        $this->writeDay($batch, '2027-01-12', ['from' => '09:00', 'presences' => [(string) $one->id => 'absent']]);
        $this->clock('2027-01-12 12:00');
        $this->assertSame([0, 0, 0], [AbsentSms::run(), AbsentSms::run(), SmsMessage::query()->count()]);
        $this->assertGreaterThan(0, DB::table('notifications')->where('type', 'coaching.sms_empty')->count());
        SmsWallet::credit($this->coaching, 50, 'purchase');
        $this->assertSame(1, AbsentSms::run());
    }
}
