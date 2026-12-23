<?php

namespace App\Modules\CropAlerts\Tests;

use App\Models\AuditLog;
use App\Models\Membership;
use App\Modules\CropAlerts\Models\CropAlert;
use App\Modules\CropAlerts\Models\CropAlertPerson;
use App\Modules\CropAlerts\Models\CropAlertSms;
use App\Modules\CropAlerts\Support\Alerts;
use App\Modules\CropAlerts\Support\AlertSettings;
use App\Modules\CropCycles\Database\Seeders\CropTaskTemplateSeeder;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M28.02 The pages: alerts with their buttons, the next 14 days, the settings and who gets SMS. Added by hand (batch 25). */
class AlertPagesTest extends TestCase
{
    use CropAlertTestSetup, RefreshDatabase;

    private const SET = ['notice' => '1', 'sudden' => '1', 'hour' => '19', 'ahead' => '2', 'late_days' => '৪', 'kinds' => ['danger', 'task'], 'sms_kinds' => ['danger'], 'sms_day' => '1', 'sms_month' => '১০'];

    private function party(string $name = 'করিম', ?string $mobile = '+8801711000001', ?string $business = null): string
    {
        $party = new Party;
        $party->forceFill(['business_id' => $business ?? $this->business->getKey(), 'name' => $name, 'mobile' => $mobile])->save();

        return 'p:'.$party->getKey();
    }

    /** Every page in English says what it means and shows no key and no Bangla of ours. */
    private function inEnglish(string $url): void
    {
        $this->user->forceFill(['locale' => 'en'])->save();
        $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/\b(crop_alerts|weather|schedules)\.[a-z_]+/', preg_replace('/(href|action|src|for|id|name)="[^"]*"/', '', $html));
        $this->user->forceFill(['locale' => 'bn'])->save();
        $this->withSession(['locale' => 'bn']);
    }

    public function test_the_list_with_its_buttons_and_the_way_to_the_task(): void
    {
        $this->seed(EntityTypeSeeder::class);
        $cycle = $this->cycle();
        $row = $this->work($cycle, 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        $this->weather(['2026-12-25' => self::STORM]);
        $this->get(route('panel.crop_alerts.index'))->assertOk()->assertSee('গত ৩০ দিনে কোনো সতর্কতা আসেনি।');
        Alerts::run();
        $this->get(route('panel.crop_alerts.index'))->assertOk()->assertSee('কাল: ইউরিয়া দিন (আলু, উত্তরের জমি)।')->assertSee('কাল ঝড় বা বজ্রসহ বৃষ্টি হতে পারে।')
            ->assertSee(route('panel.schedules.edit', $row->schedule_id))->assertSee('তারিখ বদলান')->assertSee(route('panel.crop_cycles.show', $cycle));
        $this->inEnglish(route('panel.crop_alerts.index'));
        $this->get(route('panel.schedules.edit', $row->schedule_id))->assertOk();

        [$danger, $task] = [CropAlert::query()->where('kind', 'danger')->sole(), CropAlert::query()->where('kind', 'task')->sole()];
        $this->post(route('panel.crop_alerts.mark', $danger), ['state' => 'seen'])->assertRedirect()->assertSessionHas('success');
        $this->post(route('panel.crop_alerts.mark', $danger), ['state' => 'new'])->assertSessionHas('error');
        $this->post(route('panel.crop_alerts.mark', $task), ['state' => 'done'])->assertRedirect(route('panel.activities.create', ['operation_id' => $cycle->getKey(), 'activity_type' => 'fertilizer', 'occurrence' => $row->getKey()]));
        $this->assertSame(['seen', 'done', (string) $this->user->getKey()], [$danger->fresh()->state, $task->fresh()->state, (string) $task->fresh()->state_by]);
        $this->get(route('panel.crop_alerts.index', ['show' => 'open']))->assertOk()->assertSee('বাকি কিছু নেই।');
        // Days later it reads as a date, and there is nothing to press.
        $this->clockAt('2026-12-30 09:00');
        $this->get(route('panel.crop_alerts.index'))->assertOk()->assertSee('শুক্রবার ২৫-১২ ঝড়')->assertDontSee(route('panel.crop_alerts.mark', $danger));
    }

    public function test_a_moved_task_needs_nothing_any_more(): void
    {
        $row = $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        Alerts::run();
        $row->forceFill(['due_on' => '2026-12-27'])->save();
        $this->get(route('panel.crop_alerts.index'))->assertOk()->assertSee('আর দরকার নেই');
        $this->get(route('panel.crop_alerts.index', ['show' => 'open']))->assertOk()->assertSee('বাকি কিছু নেই।');
    }

    public function test_somebody_elses_alert_and_people_without_the_right(): void
    {
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        $this->weather(['2026-12-25' => self::STORM]);
        Alerts::run();
        [$danger, $task] = [CropAlert::query()->where('kind', 'danger')->sole(), CropAlert::query()->where('kind', 'task')->sole()];

        $viewer = $this->signInStaff($this->business, 'viewer');
        $this->get(route('panel.crop_alerts.index'))->assertOk()->assertSee('ইউরিয়া দিন')->assertDontSee('name="state"', false);
        $this->post(route('panel.crop_alerts.mark', $danger), ['state' => 'seen'])->assertForbidden();
        $this->get(route('panel.crop_alerts.settings'))->assertForbidden();
        $this->put(route('panel.crop_alerts.settings.save'), self::SET)->assertForbidden();
        $this->post(route('panel.crop_alerts.people.store'), ['who' => $this->party(), 'agrees' => '1'])->assertForbidden();
        DB::table('role_permissions')->where('role_id', Membership::withoutGlobalScope('business')->where('user_id', $viewer->getKey())->value('role_id'))->where('permission', 'agri.crop_cycle.schedule.view')->delete();
        $this->freshAccess();
        $this->get(route('panel.crop_alerts.index'))->assertOk()->assertDontSee('ইউরিয়া দিন')->assertSee('ঝড় বা বজ্রসহ');
        $this->get(route('panel.crop_alerts.agenda'))->assertForbidden();

        $this->signInStaff($this->business, 'data_entry');
        $this->post(route('panel.crop_alerts.mark', $danger), ['state' => 'later'])->assertSessionHas('success');
        $this->get(route('panel.crop_alerts.settings'))->assertForbidden();

        $other = $this->signInOwner('farm')['business'];
        $this->weatherModule($other);
        $this->post(route('panel.crop_alerts.mark', $task), ['state' => 'seen'])->assertNotFound();
        $this->assertSame('new', DB::table('crop_alerts')->where('id', $task->getKey())->value('state'));
        $this->weatherModule($other, false);
        $this->assertNotSame(200, $this->get(route('panel.crop_alerts.index'))->getStatusCode());
    }

    public function test_the_next_days_with_the_weather_beside_the_work(): void
    {
        $cycle = $this->cycle();
        $this->work($cycle, 'আগাছা পরিষ্কার করুন', 'weeding', '2026-12-20', 'missed');
        $this->work($cycle, 'বালাইনাশক দেখুন', 'pesticide', '2026-12-25');
        $this->work($cycle, 'সেচ দিন', 'irrigation', '2027-01-05');
        $this->work($cycle, 'অনেক পরে', 'irrigation', '2027-01-20');
        $this->work($this->cycle('potato', ['status' => 'completed']), 'শেষ ফসলের কাজ', 'irrigation', '2026-12-25');
        $this->weather(['2026-12-25' => self::RAINY], CarbonImmutable::now());

        foreach ([[], ['print' => 1]] as $query) {
            $this->get(route('panel.crop_alerts.agenda', $query))->assertOk()->assertSeeInOrder(['সময় পেরিয়ে গেছে', 'আগাছা পরিষ্কার করুন', 'আজ', 'কাল', 'বালাইনাশক দেখুন', 'না করাই ভালো', 'মঙ্গলবার ০৫-০১', 'সেচ দিন'])
                ->assertSee('বৃষ্টির সম্ভাবনা ৭০%')->assertSee('২৪-১২-২০২৬ ১৮:১২')->assertDontSee('অনেক পরে')->assertDontSee('শেষ ফসলের কাজ');
            $this->inEnglish(route('panel.crop_alerts.agenda', $query));
        }

        $this->weather([], CarbonImmutable::now()->subHours(20), true);
        $this->get(route('panel.crop_alerts.agenda'))->assertOk()->assertSee('এটা আগেরটা');
    }

    public function test_the_next_days_without_weather_and_without_work(): void
    {
        $this->get(route('panel.crop_alerts.agenda'))->assertOk()->assertSee('এখন আবহাওয়ার খবর নেই')->assertSee('সামনের ১৪ দিনে কোনো কাজ লেখা নেই');
        $this->inEnglish(route('panel.crop_alerts.agenda'));
    }

    public function test_many_tasks_cost_no_more_queries(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('panel.crop_alerts.agenda'))->assertOk();
            $this->get(route('panel.crop_alerts.index'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->work($this->cycle(), 'এক', 'irrigation', '2026-12-25');
        Alerts::run();
        $one = $count();

        foreach (range(1, 6) as $i) {
            $this->work($this->cycle('mustard', [], $this->land('জমি '.Str::random(3))), 'কাজ '.$i, 'irrigation', '2026-12-25');
        }

        DB::table('crop_alert_rounds')->update(['day' => '2026-12-23']);
        Alerts::run();
        $this->assertSame(7, CropAlert::query()->count());
        $this->assertLessThanOrEqual($one + 1, $count());
    }

    public function test_the_settings_with_bangla_digits_and_what_sms_can_cost(): void
    {
        $this->get(route('panel.crop_alerts.settings'))->assertOk()->assertSee('প্রতি জনের জন্য মাসে সর্বোচ্চ ৬০ টি SMS')->assertSee('পরীক্ষার দোকান: কাল ঝড় হতে পারে, মাঠে থাকবেন না।');
        $this->inEnglish(route('panel.crop_alerts.settings'));
        $this->put(route('panel.crop_alerts.settings.save'), self::SET)->assertSessionHasNoErrors()->assertRedirect(route('panel.crop_alerts.settings'));
        $set = AlertSettings::of($this->business->fresh());
        $this->assertSame([19, 2, 4, ['danger', 'task'], 0, 1, 10], [$set['hour'], $set['ahead'], $set['late_days'], $set['kinds'], $set['sms'], $set['sms_day'], $set['sms_month']]);
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'agri.weather.alert.settings')->count());

        foreach ([['hour' => '3'], ['ahead' => '9'], ['late_days' => '0'], ['kinds' => []], ['kinds' => ['x']], ['sms_month' => '500'], ['sms' => '1'], ['sms_day' => '7']] as $wrong) {
            $this->put(route('panel.crop_alerts.settings.save'), array_replace(self::SET, $wrong))->assertSessionHasErrors();
        }

        $this->post(route('panel.crop_alerts.people.store'), ['who' => $this->party(), 'agrees' => '1'])->assertSessionHasNoErrors();
        $this->put(route('panel.crop_alerts.settings.save'), ['notice' => '0', 'sms' => '1'] + self::SET)->assertSessionHasErrors('sms');
        $this->put(route('panel.crop_alerts.settings.save'), ['sms' => '1'] + self::SET)->assertSessionHasNoErrors();
        $this->assertSame(1, AlertSettings::of($this->business->fresh())['sms']);
        $this->get(route('panel.crop_alerts.settings'))->assertOk()->assertSee('১ জনের জন্য মাসে সর্বোচ্চ ২০ টি SMS');
    }

    public function test_switching_sms_off_stops_what_waits(): void
    {
        $this->post(route('panel.crop_alerts.people.store'), ['who' => $this->party(), 'agrees' => '1'])->assertSessionHasNoErrors();
        $this->set(['sms' => 1, 'sms_kinds' => ['task']]);
        $this->work($this->cycle(), 'ইউরিয়া দিন', 'fertilizer', '2026-12-25');
        Alerts::run();
        $this->assertSame('waiting', CropAlertSms::query()->value('state'));
        $this->put(route('panel.crop_alerts.settings.save'), self::SET)->assertSessionHasNoErrors();
        $this->assertSame(['skipped', 'switched_off'], [CropAlertSms::query()->value('state'), CropAlertSms::query()->value('reason')]);
    }

    public function test_who_gets_sms_only_with_consent_and_never_a_number_on_the_page(): void
    {
        $go = fn (array $data) => $this->from(route('panel.crop_alerts.settings'))->post(route('panel.crop_alerts.people.store'), $data);
        $who = $this->party();
        $go(['who' => $who])->assertSessionHasErrors('agrees');
        $go(['agrees' => '1'])->assertSessionHasErrors('who');
        $go(['who' => $this->party('মোবাইল নেই', null), 'agrees' => '1'])->assertSessionHasErrors('who');
        $go(['who' => 'p:'.Str::uuid7(), 'agrees' => '1'])->assertSessionHasErrors('who');
        $go(['who' => $who, 'agrees' => '1'])->assertSessionHasNoErrors();
        $go(['who' => $who, 'agrees' => '1'])->assertSessionHasErrors('who');
        $member = Membership::withoutGlobalScope('business')->where('user_id', $this->user->getKey())->sole();
        filled($member->mobile) || $member->forceFill(['mobile' => '+8801711000009'])->save();
        $go(['who' => 'm:'.$member->getKey(), 'agrees' => '1'])->assertSessionHasNoErrors();

        foreach (['ক', 'খ', 'গ'] as $i => $name) {
            $go(['who' => $this->party($name.$name, '+880171100001'.$i), 'agrees' => '1'])->assertSessionHasNoErrors();
        }

        $go(['who' => $this->party('ছয় নম্বর', '+8801711000020'), 'agrees' => '1'])->assertSessionHasErrors('who');
        $html = $this->get(route('panel.crop_alerts.settings'))->assertOk()->assertSee('করিম')->assertSee('রাজি হয়েছেন')->getContent();
        $this->assertStringNotContainsString('1711000001', $html);
        $this->assertStringNotContainsString('1711000001', (string) json_encode(AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'agri.weather.alert.%')->get()));

        $person = CropAlertPerson::query()->whereNotNull('party_id')->orderBy('created_at')->first();
        $other = $this->signInOwner('farm')['business'];
        $this->weatherModule($other);
        $this->delete(route('panel.crop_alerts.people.destroy', $person))->assertNotFound();
        $go(['who' => $who, 'agrees' => '1'])->assertSessionHasErrors('who');
        $this->asOwner();
        $this->delete(route('panel.crop_alerts.people.destroy', $person))->assertRedirect();
        $this->assertSame(4, CropAlertPerson::query()->withoutGlobalScope('business')->count());
    }

    public function test_a_crop_without_a_list_leads_to_the_lists(): void
    {
        $this->seed(CropTaskTemplateSeeder::class);
        $cycle = $this->cycle('potato', ['starts_on' => '2026-12-10']);
        Alerts::run();
        $this->get(route('panel.crop_alerts.index'))->assertOk()->assertSee('কাজের তালিকা দিন')->assertSee(e(route('panel.crop_cycles.show', ['cycle' => $cycle, 'tab' => 'calendar'])), false);
        $this->work($cycle, 'সেচ দিন', 'irrigation', '2027-01-20');
        $this->get(route('panel.crop_alerts.index'))->assertOk()->assertSee('আর দরকার নেই');
    }
}
