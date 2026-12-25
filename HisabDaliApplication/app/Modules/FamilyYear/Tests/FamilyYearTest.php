<?php

namespace App\Modules\FamilyYear\Tests;

use App\Models\Voucher;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\Levels;
use App\Modules\Family\Tests\FamilySetup;
use App\Modules\FamilyYear\Models\FamilyYearPlan;
use App\Modules\FamilyYear\Support\YearAlerts;
use App\Modules\FamilyYear\Support\YearPlans;
use App\Modules\FamilyYear\Support\YearSheet;
use App\Modules\Ledger\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M53.03 The budget of a year of a family (instead of the generated CRUD test: the lines are one encrypted form). Today is 24 December 2026. Added by hand (batch 33). */
class FamilyYearTest extends TestCase
{
    use FamilySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFamily();
        $this->as(null);
    }

    /** @param list<array<string, mixed>> $rows */
    private function form(array $rows, string $starts = '2026-01', array $more = []): array
    {
        return $more + ['starts' => $starts, 'words' => 'আমাদের-গোপন-কথা', 'form_key' => (string) Str::uuid(), 'rows' => $rows];
    }

    private function row(string $code, string $sum, string $for = 'common', array $months = [], ?string $words = null): array
    {
        return ['head' => $this->homeAccount($code), 'sum' => $sum, 'for' => $for, 'months' => $months, 'words' => $words];
    }

    private function plan(array $rows, string $starts = '2026-01'): FamilyYearPlan
    {
        $this->post(route('panel.family_year.store'), $this->form($rows, $starts))->assertSessionHasNoErrors()->assertRedirect();

        return YearPlans::query($this->home)->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    /** @return array<string, array<string, mixed>> heading code|member => row of the sheet */
    private function sheet(FamilyYearPlan $plan): array
    {
        $codes = DB::table('accounts')->where('business_id', $this->home->id)->pluck('code', 'id');

        return collect(YearSheet::of($this->home, $plan)['rows'])->keyBy(fn (array $r) => $codes[$r['account_id']].'|'.$r['member_id'])->all();
    }

    public function test_a_plan_is_written_with_bangla_digits_and_read_beside_the_ledger(): void
    {
        $this->familyCost('5190', 5000_00, $this->child, day: '2026-01-10');
        $this->familyCost('5190', 700_00, null, day: '2026-02-10');
        $this->familyCost('5170', 9000_00, null, day: '2026-03-10');
        $this->familyCost('5130', 1234_00, null, day: '2026-03-11');
        // Another year does not count.
        $this->familyCost('5170', 4000_00, null, day: '2025-12-31');
        $plan = $this->plan([$this->row('5190', '২০,০০০', (string) $this->child->id, [1, 6], 'ভর্তি'), $this->row('5170', '10000'), $this->row('5250', '', 'common')]);

        $rows = $this->sheet($plan);
        $this->assertCount(2, $rows);
        $school = $rows['5190|'.$this->child->id];
        $this->assertSame([20000_00, 5000_00, 15000_00, 25, 'ok'], [$school['limit'], $school['used'], $school['left'], $school['percent'], $school['state']]);
        $this->assertSame(['2026-01', '2026-06'], $school['months']);
        $this->assertNull($school['next']);
        $doctor = $rows['5170|'];
        $this->assertSame([9000_00, 90, 'first', 1000_00], [$doctor['used'], $doctor['percent'], $doctor['state'], $doctor['monthly']]);

        $all = YearSheet::of($this->home, $plan);
        $this->assertSame([30000_00, 14000_00, 700_00 + 1234_00], [$all['limit'], $all['used'], $all['other']]);
        $this->assertSame(['planned' => 9000_00, 'other' => 1234_00], $all['months']['2026-03']);
        // What needs a look stands first.
        $this->assertSame($doctor['id'], $all['rows'][0]['id']);

        $this->get(route('panel.family_year.index'))->assertOk()->assertSee('২০২৬ সাল')->assertSee(Money::show(9000_00))->assertSee('ঝুমঝুমি')->assertSee('ভর্তি')->assertSee('আমাদের-গোপন-কথা');
    }

    public function test_how_much_a_month_until_the_time_comes(): void
    {
        $plan = $this->plan([$this->row('5250', '6000', months: [6]), $this->row('5190', '12000')], '2027-01');
        $rows = $this->sheet($plan);
        $this->assertSame(['2027-06', 1000_00], [$rows['5250|']['next'], $rows['5250|']['monthly']]);
        $this->assertSame([null, 1000_00], [$rows['5190|']['next'], $rows['5190|']['monthly']]);
        $this->get(route('panel.family_year.index', ['plan' => $plan->id]))->assertOk()->assertSee('জুন পর্যন্ত মাসে '.Money::show(1000_00));
    }

    public function test_what_is_written_is_encrypted_and_not_in_the_log_or_the_notices(): void
    {
        $this->familyCost('5170', 9100_00, null, day: '2026-03-10');
        $plan = $this->plan([$this->row('5170', '9876.54', words: 'লাইনের-গোপন')]);
        YearAlerts::check($this->home, $plan);
        $this->assertGreaterThan(0, DB::table('notifications')->where('type', 'family.year')->count());

        foreach (['family_year_plans', 'family_year_alerts', 'audit_logs', 'notifications'] as $table) {
            $all = (string) json_encode(DB::table($table)->get(), JSON_UNESCAPED_UNICODE);
            foreach (['গোপন', '987654', '9876.54', '৯,৮৭৬', '910000', 'চিকিৎসা'] as $secret) {
                $this->assertStringNotContainsString($secret, $all, $table);
            }
        }
    }

    public function test_the_same_heading_twice_two_plans_for_one_month_and_an_empty_plan_are_refused(): void
    {
        $this->post(route('panel.family_year.store'), $this->form([$this->row('5170', '100'), $this->row('5170', '200')]))->assertSessionHasErrors('rows.1.head');
        $this->post(route('panel.family_year.store'), $this->form([$this->row('5170', '')]))->assertSessionHasErrors('rows');
        $this->post(route('panel.family_year.store'), $this->form([['head' => (string) Str::uuid()] + $this->row('5170', '10')]))->assertSessionHasErrors('rows.0.head');
        $this->post(route('panel.family_year.store'), $this->form([$this->row('5170', '10', (string) Str::uuid())]))->assertSessionHasErrors('rows.0.for');
        $this->post(route('panel.family_year.store'), $this->form([$this->row('5170', 'abc')]))->assertSessionHasErrors('rows.0.sum');
        $this->assertSame(0, YearPlans::query($this->home)->count());

        // The same heading for two people is fine.
        $this->plan([$this->row('5170', '100'), $this->row('5170', '200', (string) $this->child->id)]);
        $this->post(route('panel.family_year.store'), $this->form([$this->row('5170', '100')], '2026-07'))->assertSessionHasErrors('starts');
        $this->plan([$this->row('5170', '100')], '2027-01');
        $this->assertSame(2, YearPlans::query($this->home)->count());
    }

    public function test_a_form_sent_twice_makes_one_plan(): void
    {
        $form = $this->form([$this->row('5170', '100')]);
        $this->post(route('panel.family_year.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.family_year.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(1, YearPlans::query($this->home)->count());
    }

    public function test_changing_keeps_a_line_and_deleting_leaves_the_costs(): void
    {
        $plan = $this->plan([$this->row('5170', '100'), $this->row('5250', '200')]);
        $id = $plan->lines()[0]['id'];
        $this->get(route('panel.family_year.edit', $plan))->assertOk()->assertSee($id);
        $this->put(route('panel.family_year.update', $plan), $this->form([['id' => $id] + $this->row('5170', '৩০০'), $this->row('5250', '')], '2026-07'))->assertSessionHasNoErrors();
        $plan->refresh();
        $this->assertSame([$id, 300_00], [$plan->lines()[0]['id'], $plan->lines()[0]['paisa']]);
        $this->assertCount(1, $plan->lines());
        $this->assertSame('2026-07-01', $plan->starts_on->toDateString());

        $cost = $this->familyCost('5170', 50_00, null);
        $this->delete(route('panel.family_year.destroy', $plan))->assertRedirect();
        $this->assertSame(0, DB::table('family_year_plans')->count());
        $this->assertTrue($cost->refresh()->isPosted());
    }

    public function test_the_proposal_comes_from_the_last_twelve_full_months(): void
    {
        foreach (range(1, 11) as $m) {
            $this->familyCost('5130', 1000_00, null, day: sprintf('2026-%02d-05', $m));
        }
        $this->familyCost('5190', 4810_00, $this->child, day: '2026-01-15');
        // This month is not full yet, and an older one is too old.
        $this->familyCost('5130', 9999_00, null, day: '2026-12-02');
        $this->familyCost('5130', 7777_00, null, day: '2025-11-02');

        $made = YearPlans::fromCosts($this->home, '2027-01-01');
        $this->assertSame(['2025-12-01', '2026-11-30', 11], [$made['from'], $made['until'], $made['months']]);
        $codes = DB::table('accounts')->where('business_id', $this->home->id)->pluck('code', 'id');
        $this->assertSame([['5190', (string) $this->child->id, 4900_00, [1]], ['5170', null, null, []], ['5250', null, null, []], ['5130', null, 11000_00, []]], array_map(fn (array $l) => [$codes[$l['account_id']], $l['member_id'], $l['paisa'], $l['months']], $made['lines']));

        $this->get(route('panel.family_year.create', ['starts' => '2027-01', 'way' => 'costs']))->assertOk()->assertSee('২০২৭ সাল')->assertSee('১১০০০');
        $this->plan([$this->row('5250', '777', months: [4], words: 'ঈদের-কথা')], '2027-01');
        $this->get(route('panel.family_year.create', ['starts' => '2028-01', 'way' => 'plan']))->assertOk()->assertSee('ঈদের-কথা')->assertSee('৭৭৭');
        $this->assertSame(1, YearPlans::query($this->home)->count());
    }

    /** @return list<string> */
    private function told(): array
    {
        return DB::table('notifications')->where('type', 'family.year')->where('channel', 'in_app')->where('user_id', $this->homeUserId)->orderBy('created_at')->pluck('body')->all();
    }

    public function test_a_warning_comes_once_at_eighty_and_once_at_a_hundred_percent(): void
    {
        $this->plan([$this->row('5170', '1000')]);
        $this->post(route('panel.family_costs.store'), $this->costForm(['sum' => '700', 'head' => $this->homeAccount('5170')]))->assertSessionHasNoErrors();
        $this->assertSame([], $this->told());
        $this->assertStringNotContainsString('বছরের বাজেট', session('success'));

        // Right after writing it is said on the page, with the sum; the notice has none.
        $this->post(route('panel.family_costs.store'), $this->costForm(['sum' => '120', 'head' => $this->homeAccount('5170')]))->assertSessionHasNoErrors();
        $this->assertStringContainsString('বছরের বাজেট: “চিকিৎসা” খাতের ৮২% শেষ, বাকি '.Money::show(180_00), session('success'));
        $this->assertSame(['একটা খাতের বছরের বাজেট প্রায় শেষ, দেখুন।'], $this->told());

        $this->post(route('panel.family_costs.store'), $this->costForm(['sum' => '10', 'head' => $this->homeAccount('5170')]));
        $this->assertCount(1, $this->told());
        // The form of the own book, too.
        $this->post(route('panel.home_money.store'), ['kind' => 'expense', 'amount' => '৫০০', 'heading' => $this->homeAccount('5170'), 'account_id' => $this->homeAccount('1010'), 'day' => 'today', 'family_for' => 'common', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertStringContainsString('বেশি হয়েছে', json_encode(session('home_written')['budget'], JSON_UNESCAPED_UNICODE));
        $this->assertCount(2, $this->told());
        YearAlerts::run();
        $this->assertCount(2, $this->told());
        $this->assertSame(2, DB::table('family_year_alerts')->count());
    }

    public function test_a_bigger_sum_lets_a_warning_come_again_and_an_old_year_warns_nobody(): void
    {
        $this->familyCost('5170', 900_00, null);
        $plan = $this->plan([$this->row('5170', '1000')]);
        YearAlerts::run();
        $this->assertSame(1, DB::table('family_year_alerts')->count());
        $line = $plan->lines()[0]['id'];
        $this->put(route('panel.family_year.update', $plan), $this->form([['id' => $line] + $this->row('5170', '2000')]))->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('family_year_alerts')->count());
        $this->familyCost('5170', 800_00, null);
        $this->homeClock('2027-01-02 10:00');
        $this->assertSame(0, YearAlerts::check($this->home, $plan->refresh()));
    }

    public function test_who_may(): void
    {
        $plan = $this->plan([$this->row('5170', '100')]);
        $this->as(Levels::FULL);
        $this->get(route('panel.family_year.edit', $plan))->assertOk();
        $this->as(Levels::LOOK);
        $this->get(route('panel.family_year.index'))->assertOk()->assertDontSee(route('panel.family_year.create'));
        $this->get(route('panel.family_year.export', $plan))->assertOk();
        $this->get(route('panel.family_year.create'))->assertForbidden();
        $this->put(route('panel.family_year.update', $plan), [])->assertForbidden();
        $this->delete(route('panel.family_year.destroy', $plan))->assertForbidden();

        foreach ([Levels::OWN, Levels::OWN_SHARED] as $level) {
            $this->as($level);
            foreach ([route('panel.family_year.index'), route('panel.family_year.create'), route('panel.family_year.edit', $plan), route('panel.family_year.print', $plan), route('panel.family_year.export', $plan)] as $url) {
                $this->get($url)->assertForbidden();
            }
        }

        // Another family does not find it.
        ['user' => $other, 'business' => $theirs] = $this->signInOwner('family');
        $this->openBusinessAs($other, $theirs);
        $this->get(route('panel.family_year.edit', $plan))->assertNotFound();
        $this->get(route('panel.family_year.print', $plan))->assertNotFound();
    }

    public function test_paper_excel_english_and_the_way_from_the_monthly_budget(): void
    {
        $this->familyCost('5170', 900_00, null);
        $plan = $this->plan([$this->row('5170', '1000', months: [4])]);
        $this->get(route('panel.family_year.print', $plan))->assertOk()->assertSee('চিকিৎসা')->assertSee(Money::show(900_00))->assertSee('এপ্রিল');
        $this->get(route('panel.family_year.export', $plan))->assertOk();
        $this->get(route('panel.budgets.index'))->assertOk()->assertSee(route('panel.family_year.index'));
        $this->withSession(['locale' => 'en']);

        foreach (['panel.family_year.index', 'panel.family_year.create'] as $page) {
            $text = strip_tags((string) $this->get(route($page))->assertOk()->getContent());
            $this->assertDoesNotMatchRegularExpression('/family(_year)?\.[a-z_]+/', $text);
        }
        $this->get(route('panel.family_year.index'))->assertSee('Year 2026')->assertSee('Medical care');
        $this->assertTrue(Family::on($this->home));
        $this->assertSame(1, Voucher::query()->withoutGlobalScope('business')->where('business_id', $this->home->id)->count());
    }

    /** The paper must not say that money is left when the line is over. */
    public function test_the_paper_says_when_a_line_is_over(): void
    {
        $plan = $this->plan([$this->row('5190', '1000')]);
        $this->familyCost('5190', 1500_00, null);
        $this->get(route('panel.family_year.print', $plan))->assertOk()->assertSee(Money::signed(-500_00));
    }
}
