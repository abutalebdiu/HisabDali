<?php

namespace App\Modules\Payroll\Tests;

use App\Modules\Payroll\Models\PayBonus;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\Payroll\Support\Bonuses;
use App\Modules\Payroll\Support\PayRuns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M79.08 Bonuses: who gets what, with the salary or on their own. Added by hand (batch 19). */
class PayBonusTest extends TestCase
{
    use PayrollTestSetup, RefreshDatabase;

    /** @return array<string, mixed> */
    private function filled(array $more = []): array
    {
        return array_replace(['kind' => 'festival', 'name' => 'দুর্গাপূজা ২০২৬', 'day' => '2026-12-05', 'pay_with' => 'own', 'month' => '', 'way' => 'percent_basic', 'amount' => '১০০', 'who' => 'all', 'min_months' => '১২', 'shorter' => 'none'], $more);
    }

    private function add(array $more = []): PayBonus
    {
        $this->post(route('panel.pay_bonuses.store'), $this->filled($more))->assertSessionHasNoErrors();

        return PayBonus::query()->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    public function test_a_festival_bonus_by_length_of_service_with_its_own_sheet(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [, $business] = $this->owner();
        $old = $this->employee($business, 'পুরনো', ['joined_on' => '2025-12-06']);
        $new = $this->employee($business, 'নতুন', ['joined_on' => '2026-06-06']);
        $this->pay($old, ['allowances' => [['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => 5000]]], '2025-12-06');
        $this->pay($new, ['basic_paisa' => 1000000], '2026-06-06');

        $bonus = $this->add();
        $amounts = fn (PayBonus $b) => array_map(fn ($r) => $r['amount'], Bonuses::for($business, $b->fresh()));
        // From 6 December to 5 December is a year; six months are not.
        $this->assertSame([12, 6], [Bonuses::monthsOf($old, '2026-12-05'), Bonuses::monthsOf($new, '2026-12-05')]);
        $this->assertEquals([(string) $old->id => 1500000, (string) $new->id => 0], $amounts($bonus));
        $this->put(route('panel.pay_bonuses.update', $bonus), $this->filled(['shorter' => 'share', 'way' => 'percent_gross', 'amount' => '৫০']))->assertSessionHasNoErrors();
        $this->assertEquals([(string) $old->id => 1125000, (string) $new->id => 250000], $amounts($bonus));
        $this->get(route('panel.pay_bonuses.show', $bonus))->assertOk()->assertSee('৳১১,২৫০.০০')->assertSee('আংশিক বোনাস: চাকরি ৬ মাস');

        $this->post(route('panel.payroll.store_bonus', $bonus))->assertSessionHasNoErrors();
        $this->post(route('panel.payroll.store_bonus', $bonus))->assertSessionHasErrors('month');
        $run = PayRun::query()->sole();
        $this->assertSame(['bonus', 1375000], [$run->kind, $run->net_paisa]);
        $this->post(route('panel.pay_bonuses.cancel', $bonus))->assertSessionHasErrors('run');
        $this->approved($business, $run);
        $this->assertSame([1375000, -1125000, -250000, '2026-12-05'], [$this->book($business, '5140'), $this->book($business, '2020', $old), $this->book($business, '2020', $new), $run->fresh()->entry_date->toDateString()]);
        $this->get(route('panel.payroll.show', $run))->assertOk()->assertSee('দুর্গাপূজা ২০২৬');

        // Used, it does not change; taken back, it is open again.
        $this->put(route('panel.pay_bonuses.update', $bonus), $this->filled())->assertSessionHasErrors('run');
        PayRuns::reverse($run->fresh(), 'ভুল মানুষ বাছাই হয়েছিল', (string) $business->owner_id);
        $this->post(route('panel.pay_bonuses.cancel', $bonus))->assertSessionHasNoErrors();
        $this->post(route('panel.payroll.store_bonus', $bonus))->assertSessionHasErrors('month');
        $this->assertSame(0, $this->book($business, '2020'));
    }

    public function test_a_bonus_with_the_salary_for_chosen_people(): void
    {
        [$owner, $business, $karim] = $this->ready();
        $rahim = $this->employee($business, 'রহিম');
        $this->pay($rahim, ['basic_paisa' => 800000]);
        $this->post(route('panel.pay_bonuses.store'), $this->filled(['kind' => 'performance', 'who' => 'chosen']))->assertSessionHasErrors('employees');
        [, $other] = $this->owner();
        $stranger = $this->employee($other, 'অন্যের লোক');
        $this->asMember($owner, $business);
        $bonus = $this->add(['kind' => 'performance', 'name' => 'ভালো কাজ', 'day' => '2026-11-30', 'pay_with' => 'salary', 'way' => 'fixed', 'amount' => '২০০০', 'who' => 'chosen', 'employees' => [(string) $rahim->id, (string) $stranger->id], 'min_months' => '0']);
        $this->assertSame([[(string) $rahim->id], '2026-11'], [$bonus->employee_ids, $bonus->month]);
        $this->post(route('panel.payroll.store_bonus', $bonus))->assertSessionHasErrors('month');

        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $net = $run->lines()->pluck('net_paisa', 'employee_id');
        $this->assertSame([1500000, 1000000], [$net[$karim->id], $net[$rahim->id]]);
        $this->assertTrue($run->lines()->where('employee_id', $rahim->id)->sole()->warns('not_marked'));
        $this->approved($business, $run);
        $this->put(route('panel.pay_bonuses.update', $bonus), $this->filled())->assertSessionHasErrors('run');
        // Nothing more can go with a salary that is approved.
        $this->post(route('panel.pay_bonuses.store'), $this->filled(['day' => '2026-11-15', 'pay_with' => 'salary']))->assertSessionHasErrors('month');
    }

    public function test_a_bonus_for_attendance(): void
    {
        $this->clockAt('2026-12-05 10:00');
        [, $business] = $this->owner();
        $good = $this->employee($business, 'ভালো');
        $late = $this->employee($business, 'দেরি');
        $away = $this->employee($business, 'অনুপস্থিত');
        $newer = $this->employee($business, 'নতুন', ['joined_on' => '2026-11-02']);

        foreach ([$good, $late, $away, $newer] as $e) {
            $this->pay($e);
        }

        $this->november($good);
        $this->november($late, [2 => 'late', 3 => 'late']);
        $this->november($away, [2 => 'absent']);
        $this->november($newer);
        $bonus = $this->add(['kind' => 'attendance', 'name' => 'হাজিরা বোনাস', 'day' => '2026-11-10', 'month' => '2026-11', 'way' => 'fixed', 'amount' => '500', 'min_months' => '0', 'max_late' => '1']);
        $this->assertSame('2026-11-30', $bonus->day->toDateString());
        $this->get(route('panel.pay_bonuses.show', $bonus))->assertOk()->assertSee('আগে ওই মাসের হাজিরা বন্ধ করুন');
        $this->post(route('panel.payroll.store_bonus', $bonus))->assertSessionHasErrors('month');
        $this->closeNovember($business);
        $this->assertEquals([(string) $good->id => 50000, (string) $late->id => 0, (string) $away->id => 0, (string) $newer->id => 0], array_map(fn ($r) => $r['amount'], Bonuses::for($business, $bonus)));
        $run = PayRuns::draft($business, '', (string) $business->owner_id, $bonus);
        $this->approved($business, $run);
        $this->assertSame(50000, $this->book($business, '5140'));
        // The month it was counted from stays closed.
        $this->post(route('panel.hr_attendance.reopen'), ['month' => self::MONTH, 'reason' => 'ভুল আছে'])->assertSessionHasErrors('month');
    }

    public function test_more_than_the_rule_for_a_festival_is_said(): void
    {
        [, $business] = $this->ready();
        $bonus = $this->add(['amount' => '150', 'min_months' => '0']);
        $this->get(route('panel.pay_bonuses.show', $bonus))->assertOk()->assertSee('৳২২,৫০০.০০')->assertSee('বোনাস তার বেশি');
        $this->withSession(['locale' => 'en']);

        foreach (['index', 'show', 'edit'] as $page) {
            $this->noRawWords($this->get(route('panel.pay_bonuses.'.$page, $page === 'index' ? [] : [$bonus]))->assertOk()->getContent());
        }

        $this->owner();
        $this->get(route('panel.pay_bonuses.show', $bonus))->assertNotFound();
        $this->assertSame(1, PayBonus::withoutGlobalScope('business')->where('business_id', $business->id)->count());
    }
}
