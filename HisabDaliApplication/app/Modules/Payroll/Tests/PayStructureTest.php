<?php

namespace App\Modules\Payroll\Tests;

use App\Models\AuditLog;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayStructure;
use App\Modules\Payroll\Support\Structures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M79.04 Pay from a day on: the form, history, the same for others, and who may see it. Added by hand (batch 19). */
class PayStructureTest extends TestCase
{
    use PayrollTestSetup, RefreshDatabase;

    /** @return array<string, mixed> */
    private function filled(array $more = []): array
    {
        return array_replace(['starts_on' => '2026-01-01', 'kind' => 'monthly', 'basic' => '১৫,০০০.৫০', 'allow' => ['house' => ['way' => 'percent', 'value' => '৫০'], 'medical' => ['way' => 'taka', 'value' => '১২০০'], 'nobody' => ['way' => 'taka', 'value' => '5']],
            'over_way' => 'times', 'over_times' => '২', 'absence_by' => '', 'note' => 'শুরুর বেতন'], $more);
    }

    public function test_pay_is_written_in_bangla_digits_and_kept_in_paisa(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        $this->get(route('panel.salaries.index'))->assertOk()->assertSee('বেতন ঠিক করা নেই');
        $this->get(route('panel.salaries.create', $karim))->assertOk()->assertSee('বাড়িভাড়া')->assertSee('শুরুর মান');
        $this->post(route('panel.salaries.store', $karim), $this->filled())->assertSessionHasNoErrors()->assertRedirect(route('panel.salaries.show', $karim));
        $row = PayStructure::query()->sole();
        $this->assertSame([1500050, 'times', 200, 0, null, '2026-01-01'], [$row->basic_paisa, $row->over_way, $row->over_times, $row->over_paisa, $row->absence_by, $row->starts_on->toDateString()]);
        $this->assertEquals([['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => 5000], ['key' => 'medical', 'name' => null, 'way' => 'taka', 'value' => 120000]], $row->allowances);
        $this->get(route('panel.salaries.show', $karim))->assertOk()->assertSee('৳১৫,০০০.৫০')->assertSee('৳১,২০০.০০');
        $this->get(route('panel.salaries.index'))->assertOk()->assertSee('৳২৩,৭০০.৭৫');

        // The log says who changed whose pay, and never how much.
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.salary.structure_added')->sole();
        $this->assertStringContainsString('করিম', (string) $log->summary);
        $this->assertStringNotContainsString('1500050', json_encode([$log->summary, $log->changes, $log->meta]));
        $this->assertContains('basic_paisa', $log->meta['parts']);
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'hr.salary.viewed')->where('subject_id', $karim->id)->count());
    }

    public function test_wrong_pay_is_refused(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [, $business] = $this->owner();
        $karim = $this->employee($business);

        foreach ([[['basic' => ''], 'basic'], [['basic' => '0'], 'basic'], [['basic' => '10000001'], 'basic'], [['kind' => 'monthy'], 'kind'], [['allow' => ['house' => ['way' => 'percent', 'value' => '101']]], 'allow.house.value'], [['over_times' => '6'], 'over_times'],
            [['kind' => 'piece', 'basic' => ''], 'piece'], [['kind' => 'commission', 'basic' => '', 'commission_from' => 'sales'], 'commission_percent'], [['starts_on' => '2028-01-01'], 'starts_on'], [['over_way' => 'fixed'], 'over_taka']] as [$more, $field]) {
            $this->post(route('panel.salaries.store', $karim), $this->filled($more))->assertSessionHasErrors($field);
        }

        $this->assertSame(0, PayStructure::query()->count());
    }

    public function test_piece_rates_and_own_allowances_come_from_the_list_of_names(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [, $business] = $this->owner();
        $karim = $this->employee($business, 'করিম', ['pay_kind' => 'piece']);
        $shirt = PayItem::create(['kind' => 'piece', 'name' => 'শার্ট সেলাই', 'unit' => 'টি', 'active' => true]);
        $tiffin = PayItem::create(['kind' => 'allowance', 'name' => 'টিফিন', 'active' => true]);
        $this->get(route('panel.salaries.create', $karim))->assertOk()->assertSee('শার্ট সেলাই')->assertSee('টিফিন');
        $this->post(route('panel.salaries.store', $karim), $this->filled(['kind' => 'piece', 'basic' => '', 'allow' => [(string) $tiffin->id => ['way' => 'taka', 'value' => '৩০০']], 'piece' => [(string) $shirt->id => '৪৫.৫০'], 'over_way' => 'none']))->assertSessionHasNoErrors();
        $row = PayStructure::query()->sole();
        $this->assertEquals([['id' => (string) $shirt->id, 'name' => 'শার্ট সেলাই', 'unit' => 'টি', 'rate_paisa' => 4550]], $row->pieces);
        $this->assertSame('টিফিন', $row->allowances[0]['name']);
        // A name that is used stays.
        $this->delete(route('panel.pay_items.destroy', $shirt))->assertSessionHas('error');
        $this->delete(route('panel.pay_items.destroy', $tiffin))->assertSessionHas('error');
        $this->assertSame(2, PayItem::query()->count());
    }

    public function test_new_pay_keeps_the_old_and_a_mistake_is_taken_back(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        $first = $this->pay($karim);
        $this->post(route('panel.salaries.store', $karim), $this->filled(['starts_on' => '2026-01-01']))->assertSessionHasErrors('starts_on');
        $this->post(route('panel.salaries.store', $karim), $this->filled(['starts_on' => '2026-12-01', 'kind' => 'daily', 'basic' => '৭০০']))->assertSessionHasNoErrors();
        $this->assertSame([1500000, 70000], [Structures::on($karim, '2026-11-30')->basic_paisa, Structures::on($karim, '2026-12-01')->basic_paisa]);
        // The employee's page follows.
        $this->assertSame('daily', $karim->fresh()->pay_kind);
        $second = Structures::on($karim, '2026-12-01');
        $this->post(route('panel.salaries.take_back', $second), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.salaries.take_back', $second), ['reason' => 'ভুল লেখা'])->assertSessionHasNoErrors();
        $this->assertTrue($first->is(Structures::on($karim, '2026-12-05')));
        $this->assertSame([2, 'monthly'], [PayStructure::query()->count(), $karim->fresh()->pay_kind]);
        $this->post(route('panel.salaries.take_back', $second), ['reason' => 'আবার'])->assertSessionHasErrors('reason');
        $this->get(route('panel.salaries.show', $karim))->assertOk()->assertSee('ফেরত নেওয়া: ভুল লেখা');
        // The same day is free again.
        $this->post(route('panel.salaries.store', $karim), $this->filled(['starts_on' => '2026-12-01']))->assertSessionHasNoErrors();
    }

    public function test_the_same_pay_for_others(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [, $business] = $this->owner();
        $karim = $this->employee($business);
        $rahim = $this->employee($business, 'রহিম');
        $salma = $this->employee($business, 'সালমা', ['joined_on' => '2026-12-03']);
        $jamal = $this->employee($business, 'জামাল');
        $row = $this->pay($karim, ['over_way' => 'fixed', 'over_paisa' => 9000]);
        $this->pay($jamal, ['basic_paisa' => 900000], '2026-12-01');
        $this->get(route('panel.salaries.copy', $row))->assertOk()->assertSee('রহিম')->assertSee('সালমা');
        $this->post(route('panel.salaries.copy.store', $row), ['starts_on' => '2026-12-01'])->assertSessionHasErrors('employees');
        $this->post(route('panel.salaries.copy.store', $row), ['starts_on' => '2026-12-01', 'employees' => [(string) $rahim->id, (string) $salma->id, (string) $jamal->id]])->assertSessionHasNoErrors()->assertSessionHas('success')->assertSessionHas('error');
        $this->assertSame([1500000, 9000], [Structures::on($rahim, '2026-12-01')->basic_paisa, Structures::on($rahim, '2026-12-01')->over_paisa]);
        // From the day she joined; who has pay from that day keeps it.
        $this->assertSame('2026-12-03', Structures::on($salma, '2026-12-05')->starts_on->toDateString());
        $this->assertSame(900000, Structures::on($jamal, '2026-12-05')->basic_paisa);
    }

    public function test_only_who_may_see_salaries_sees_them(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [$owner, $business] = $this->owner();
        $karim = $this->employee($business);
        $row = $this->pay($karim);
        $all = [route('panel.salaries.index'), route('panel.salaries.show', $karim), route('panel.payroll.index'), route('panel.pay_bonuses.index'), route('panel.pay_items.index')];

        foreach (['manager', 'data_entry', 'viewer'] as $role) {
            $this->signInStaff($business, $role);

            foreach ($all as $url) {
                $this->get($url)->assertForbidden();
            }

            $this->post(route('panel.salaries.store', $karim), $this->filled())->assertForbidden();
        }

        // To see is not to change.
        $this->helperWith($business, ['hr.salary.view']);
        $this->get(route('panel.salaries.show', $karim))->assertOk()->assertDontSee('ফেরত নিন');
        $this->get(route('panel.salaries.create', $karim))->assertForbidden();
        $this->post(route('panel.salaries.take_back', $row), ['reason' => 'আমার ইচ্ছা'])->assertForbidden();
        $this->get(route('panel.payroll_settings.edit'))->assertForbidden();

        // Another business finds nobody.
        [, $other] = $this->owner();
        $this->get(route('panel.salaries.show', $karim))->assertNotFound();
        $this->post(route('panel.salaries.store', $karim), $this->filled())->assertNotFound();
        $this->post(route('panel.salaries.take_back', $row), ['reason' => 'অন্যের'])->assertNotFound();
        $this->hrOn($other, false);
        $this->get(route('panel.salaries.index'))->assertRedirect(route('panel.home'));
    }

    public function test_nobody_but_the_owner_writes_his_own_pay(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [$owner, $business] = $this->owner();
        $clerk = $this->helperWith($business, ['hr.salary.view', 'hr.salary.manage']);
        $me = $this->employee($business, 'হিসাবরক্ষক', ['membership_id' => \App\Support\Access\CurrentBusiness::membership()->getKey()]);
        $this->post(route('panel.salaries.store', $me), $this->filled())->assertSessionHasErrors('starts_on');
        $this->assertSame(0, PayStructure::query()->count());
        $this->november($me);
        $this->closeNovember($business);
        $this->post(route('panel.payroll.store'), ['month' => self::MONTH])->assertSessionHasNoErrors();
        $line = \App\Modules\Payroll\Models\PayLine::query()->sole();
        $this->post(route('panel.payroll.change', [$line->pay_run_id, $line]), ['kind' => 'plus', 'amount' => '5000', 'reason' => 'নিজের জন্য'])->assertSessionHasErrors('run');
        $this->asMember($owner, $business);
        $this->post(route('panel.salaries.store', $me), $this->filled())->assertSessionHasNoErrors();
        $this->post(route('panel.payroll.change', [$line->pay_run_id, $line]), ['kind' => 'plus', 'amount' => '5000', 'reason' => 'যাতায়াত'])->assertSessionHasNoErrors();
        $this->assertNotNull($clerk);
    }

    public function test_the_rules_of_the_business(): void
    {
        [, $business] = $this->owner();
        $this->get(route('panel.payroll_settings.edit'))->assertOk()->assertSee('আইনের পরামর্শ নয়');
        $form = ['absence_by' => 'thirty', 'cut_from' => 'basic', 'not_marked' => 'absent', 'cut_half' => '1', 'late_days' => '৩', 'day_hours' => '৯', 'month_hours' => '২৩৪', 'over_times' => '১.৫', 'fine_max_percent' => '৫', 'minimum_taka' => '৮০০০', 'bonus_min_months' => '৬', 'festival_max_percent' => '১০০', 'pay_within_days' => '১০'];
        $this->put(route('panel.payroll_settings.update'), $form)->assertSessionHasNoErrors();
        $now = \App\Modules\Payroll\Support\PayrollSettings::of($business->fresh());
        $this->assertSame(['thirty', 'basic', 'absent', 1, 3, 9, 234, 150, 5, 8000, 6, 0], [$now['absence_by'], $now['cut_from'], $now['not_marked'], $now['cut_half'], $now['late_days'], $now['day_hours'], $now['month_hours'], $now['over_times'], $now['fine_max_percent'], $now['minimum_taka'], $now['bonus_min_months'], $now['two_people']]);
        $this->put(route('panel.payroll_settings.update'), ['day_hours' => '40'] + $form)->assertSessionHasErrors('day_hours');
    }
}
