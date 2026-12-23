<?php

namespace App\Modules\SalonReminders\Tests;

use App\Models\AuditLog;
use App\Modules\SalonReminders\Models\SalonReminder;
use App\Modules\SalonReminders\Models\SalonReminderRule as Rule;
use App\Modules\SalonReminders\Support\DueList;
use App\Modules\SalonReminders\Support\ReminderRules;
use App\Modules\SalonReminders\Support\Reminders;
use App\Modules\SalonReminders\Support\ReminderSettings;
use App\Modules\SalonReminders\Support\ReminderSms;
use App\Modules\SalonReminders\Support\ReminderWords;
use App\Support\Access\CurrentBusiness;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M42.06 The list of the day, the rules with their words, the SMS switch, and who may open what. Added by hand (batch 26). */
class ReminderPagesTest extends TestCase
{
    use RefreshDatabase;
    use ReminderSetup;

    private function inEnglish(string $url): string
    {
        $this->salonOwner->forceFill(['locale' => 'en'])->save();
        $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/\b(salon_reminders|salon_customers|salon_services)\.[a-z_]+/', (string) preg_replace('/(href|action|src|for|id|name)="[^"]*"/', '', $html));
        $this->salonOwner->forceFill(['locale' => 'bn'])->save();
        $this->withSession(['locale' => 'bn']);

        return $html;
    }

    public function test_the_list_with_a_call_button_the_text_and_the_marks(): void
    {
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertSee(__('salon_reminders.list.no_rules'))->assertSee(route('panel.salon_reminders.rules'));
        $this->rule(Rule::DAY_BEFORE);
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertSee(__('salon_reminders.list.none'));
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');

        $key = DueList::of($this->salon)->sole()->key;
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertSee('tel:+8801711223344', false)->assertSee('sms:+8801711223344?body=', false)
            ->assertSee('সালমা আক্তার, কাল বিকাল ৪:৩০-এ')->assertDontSee(__('salon_reminders.list.by_itself'))->assertSee($key, false);
        $this->inEnglish(route('panel.salon_reminders.index'));

        $this->post(route('panel.salon_reminders.mark'), ['key' => $key, 'state' => 'sent'])->assertSessionHas('error');
        $this->post(route('panel.salon_reminders.mark'), ['key' => 'x', 'state' => 'told'])->assertSessionHas('error');
        $this->post(route('panel.salon_reminders.mark'), ['key' => $key, 'state' => 'told'])->assertSessionHas('success');
        $this->post(route('panel.salon_reminders.mark'), ['key' => $key, 'state' => 'told'])->assertSessionHas('error');
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertSee(__('salon_reminders.list.done_title'))->assertDontSee('tel:', false);
        $this->delete(route('panel.salon_reminders.undo', SalonReminder::query()->sole()))->assertSessionHas('success');
        $this->assertCount(1, $this->due());

        $this->smsOn();
        $this->agrees($this->salma);
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertSee(__('salon_reminders.list.by_itself'));
    }

    public function test_the_rules_are_switched_and_changed(): void
    {
        $page = $this->get(route('panel.salon_reminders.rules'))->assertOk();

        foreach (['আসার আগের দিন', 'আসার ৩ ঘণ্টা আগে', 'প্যাকেজ শেষ হওয়ার ৭ দিন আগে থেকে', 'মেম্বারশিপ কার্ড শেষ হওয়ার ৭ দিন আগে থেকে', '৬০ দিন না এলে'] as $words) {
            $page->assertSee($words);
        }

        $this->post(route('panel.salon_reminders.rules.turn', 'day_before'), ['on' => '1'])->assertSessionHas('success');
        $this->assertTrue(ReminderRules::find($this->salon, 'day_before')->is_on);
        $this->post(route('panel.salon_reminders.rules.turn', 'day_before'), ['on' => '0']);
        $this->assertSame([false, 1], [Rule::query()->sole()->is_on, Rule::query()->count()]);
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->whereIn('event', ['service.salon.reminder.rule_on', 'service.salon.reminder.rule_off'])->count());

        $this->put(route('panel.salon_reminders.rules.update', 'no_visit'), ['n' => '৪৫', 'is_on' => '1', 'text_bn' => '{name}, কেমন আছেন? {business}', 'text_en' => ''])->assertSessionHasNoErrors();
        $rule = ReminderRules::find($this->salon, 'no_visit');
        $this->assertSame([45, true, false, '{name}, কেমন আছেন? {business}', null], [$rule->n, $rule->is_on, $rule->by_sms, $rule->text_bn, $rule->text_en]);
        $this->put(route('panel.salon_reminders.rules.update', 'no_visit'), ['n' => '5'])->assertSessionHasErrors('n');
        $this->put(route('panel.salon_reminders.rules.update', 'no_visit'), ['n' => '45', 'text_bn' => '{phone} {name}'])->assertSessionHasErrors('text_bn');
        $this->put(route('panel.salon_reminders.rules.update', 'no_visit'), ['n' => '45', 'text_bn' => str_repeat('অনেক লম্বা কথা ', 20)])->assertSessionHasErrors('text_bn');
        // The words of the software are not kept as the salon's own.
        $this->put(route('panel.salon_reminders.rules.update', 'no_visit'), ['n' => '45', 'text_bn' => ReminderWords::start('no_visit', 'bn')])->assertSessionHasNoErrors();
        $this->assertNull(ReminderRules::find($this->salon, 'no_visit')->text_bn);
        $this->get(route('panel.salon_reminders.rules.edit', 'nothing'))->assertNotFound();
        $this->delete(route('panel.salon_reminders.rules.destroy', 'no_visit'))->assertNotFound();
    }

    public function test_after_a_service_one_rule_for_each(): void
    {
        $this->get(route('panel.salon_reminders.rules.create'))->assertOk()->assertSee('চুল কাটা')->assertSee(__('salon_reminders.any_service'));
        $this->post(route('panel.salon_reminders.rules.store'), ['n' => '৩০', 'service_id' => $this->haircut->getKey(), 'is_on' => '1', 'by_sms' => '1'])->assertRedirect(route('panel.salon_reminders.rules'));
        $this->post(route('panel.salon_reminders.rules.store'), ['n' => '20', 'service_id' => $this->haircut->getKey()])->assertSessionHasErrors('service_id');
        $this->post(route('panel.salon_reminders.rules.store'), ['n' => '20', 'service_id' => (string) Str::uuid()])->assertSessionHasErrors('service_id');
        $this->post(route('panel.salon_reminders.rules.store'), ['n' => '20', 'service_id' => ''])->assertSessionHasNoErrors();
        $this->post(route('panel.salon_reminders.rules.store'), ['n' => '25', 'service_id' => ''])->assertSessionHasErrors('service_id');
        $this->get(route('panel.salon_reminders.rules'))->assertOk()->assertSee('চুল কাটা: ৩০ দিন পর')->assertSee('যেকোনো সেবা: ২০ দিন পর');

        $rule = Rule::query()->whereNotNull('service_id')->sole();
        $this->get(route('panel.salon_reminders.rules.edit', $rule->ref()))->assertOk();
        $this->delete(route('panel.salon_reminders.rules.destroy', $rule->ref()))->assertRedirect();
        $this->assertSame(1, Rule::query()->count());
    }

    public function test_the_sms_switch_with_what_a_month_can_cost(): void
    {
        $this->assertSame(['sms' => 0, 'sms_day' => 30, 'sms_month' => 500], ReminderSettings::of($this->salon));
        $this->rule(Rule::DAY_BEFORE);
        $parts = ReminderSms::cost($this->salon)['parts'];
        $this->assertSame(2, $parts);
        $this->get(route('panel.salon_reminders.rules'))->assertOk()->assertSee('সর্বোচ্চ ৫০০ টা মেসেজ, মানে সর্বোচ্চ ১০০০ টা SMS');

        $this->put(route('panel.salon_reminders.sms'), ['sms' => '1', 'sms_day' => '১০', 'sms_month' => '২০০'])->assertSessionHas('success');
        $this->assertSame(['sms' => 1, 'sms_day' => 10, 'sms_month' => 200], ReminderSettings::of($this->salon->fresh()));
        $this->put(route('panel.salon_reminders.sms'), ['sms' => '1', 'sms_day' => '0', 'sms_month' => '99999'])->assertSessionHasErrors(['sms_day', 'sms_month']);
        $this->put(route('panel.salon_reminders.sms'), ['sms_day' => '10', 'sms_month' => '200'])->assertSessionHas('success');
        $this->assertSame(0, ReminderSettings::of($this->salon->fresh())['sms']);
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('event', 'service.salon.reminder.settings')->count());
    }

    public function test_every_page_in_english(): void
    {
        $this->rule(Rule::DAY_BEFORE);
        $rule = $this->rule(Rule::AFTER_SERVICE, 30, ['service_id' => $this->haircut->getKey()]);
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
        $this->tell();

        foreach (['index', 'rules', 'report', 'rules.create'] as $name) {
            $this->inEnglish(route('panel.salon_reminders.'.$name));
        }

        foreach ([...Rule::SINGLE, $rule->ref()] as $ref) {
            $html = $this->inEnglish(route('panel.salon_reminders.rules.edit', $ref));
            $this->assertStringContainsString('Example:', $html);
        }

        // The default words of every kind fit into the parts an SMS may have, in both languages.
        foreach ([...Rule::KINDS, SalonReminder::MOVED] as $kind) {
            foreach (['bn', 'en'] as $locale) {
                $this->assertSame([], ReminderWords::unknown($kind, ReminderWords::start($kind, $locale)));
                $this->assertLessThanOrEqual(2, ReminderWords::mostParts($this->salon, ReminderWords::start($kind, $locale), $locale), $kind.$locale);
            }
        }
    }

    public function test_who_may_open_what(): void
    {
        $this->rule(Rule::DAY_BEFORE);
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
        $key = DueList::of($this->salon)->sole()->key;
        // At the desk one works through the list, but sets no rules and no SMS.
        $this->asSalonStaff('data_entry');
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertDontSee(route('panel.salon_reminders.rules'));
        $this->get(route('panel.salon_reminders.rules'))->assertForbidden();
        $this->put(route('panel.salon_reminders.sms'), ['sms' => '1', 'sms_day' => '10', 'sms_month' => '20'])->assertForbidden();
        $this->post(route('panel.salon_reminders.mark'), ['key' => $key, 'state' => 'told'])->assertSessionHas('success');
        $row = SalonReminder::query()->sole();
        $this->asSalonStaff('viewer');
        $this->get(route('panel.salon_reminders.index'))->assertForbidden();
        $this->delete(route('panel.salon_reminders.undo', $row))->assertForbidden();

        ['business' => $other] = $this->signInOwner('salon');
        $this->withSession([CurrentBusiness::SESSION_KEY => $other->getKey()]);
        $rule = ReminderRules::save($this->salon, ReminderRules::fresh($this->salon, Rule::AFTER_SERVICE), ['n' => 30, 'is_on' => true, 'by_sms' => true, 'text_bn' => null, 'text_en' => null, 'service_id' => null], null);
        $this->get(route('panel.salon_reminders.rules.edit', $rule->getKey()))->assertNotFound();
        $this->delete(route('panel.salon_reminders.undo', $row))->assertNotFound();
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertDontSee('সালমা');
    }

    public function test_a_long_list_asks_the_database_the_same_and_shows_the_first(): void
    {
        config(['hisabdali.salon_reminders.list_max' => 3]);
        $this->rule(Rule::NO_VISIT, 30);
        $this->billOn('2026-11-20', $this->salma, $this->haircut);
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            DueList::of($this->salon);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $one = $count();

        foreach (range(1, 5) as $i) {
            $this->billOn('2026-11-1'.$i, $this->salonCustomer('গ্রাহক '.$i, '+880171122330'.$i), $this->haircut);
        }

        $this->assertSame($one, $count());
        $this->assertCount(6, $this->due());
        $this->get(route('panel.salon_reminders.index'))->assertOk()->assertSee('আরও ৩ জন আছেন');
    }

    public function test_the_jobs_are_planned_and_a_closed_account_reminds_nobody(): void
    {
        $names = collect(app(Schedule::class)->events())->map(fn ($e) => $e->description)->all();
        $this->assertContains('salon-reminders', $names);
        $this->assertContains('salon-reminders-purge', $names);

        $this->rule(Rule::DAY_BEFORE);
        $this->booking('2026-12-23', '16:30', made: '2026-12-20 10:00');
        $this->tell();
        Reminders::forget((string) $this->salonOwner->getKey());
        $this->assertSame([0, false], [SalonReminder::query()->count(), Rule::query()->sole()->is_on]);
    }
}
