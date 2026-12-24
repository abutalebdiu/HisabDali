<?php

namespace App\Modules\FreeTeam\Tests;

use App\Models\BusinessModule;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPayment;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Models\FreeTeamRun;
use App\Modules\FreeTeam\Models\FreeTeamWork;
use App\Modules\FreeTeam\Support\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.04 The pages: from a name to the slip, permissions, the own page, English, another business. Added by hand (batch 29). */
class TeamPagesTest extends TestCase
{
    use RefreshDatabase;
    use TeamSetup;

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['form_key' => (string) Str::uuid(), 'project_id' => (string) $this->website->getKey(), 'day' => '2026-12-22'];
    }

    public function test_from_a_name_to_the_slip_in_bangla_digits(): void
    {
        $this->get(route('panel.free_team.index'))->assertOk()->assertSee('তানিয়া')->assertSee('রনি ডিজাইন')->assertDontSee('1711223344');
        $this->post(route('panel.free_team.person.store'), ['name' => 'মিতু', 'mobile' => '০১৭১১৪৪৫৫৭৭', 'kind' => 'member', 'hour' => '৩৫০.৫'])->assertSessionHasErrors('same');
        $this->post(route('panel.free_team.person.store'), ['name' => 'মিতু', 'mobile' => '০১৮১১৪৪৫৫৭৭', 'kind' => 'member', 'hour' => '৩৫০.৫', 'percent' => '১২.৫'])->assertSessionHasNoErrors();
        $mitu = FreeTeamPerson::query()->latest('created_at')->orderByDesc('id')->first();
        $this->assertSame([350_50, 1250, 'মিতু'], [$mitu->hour_paisa, $mitu->percent_bp, $mitu->name()]);
        $this->put(route('panel.free_team.person.update', $mitu), ['name' => 'মিতু আক্তার', 'mobile' => '01811445577', 'kind' => 'member', 'hour' => '400'])->assertSessionHasNoErrors();
        $this->assertSame([400_00, null], [$mitu->refresh()->hour_paisa, $mitu->percent_bp]);

        $this->post(route('panel.free_team.work.store', $mitu), $this->form(['basis' => 'piece', 'what' => 'হোম পেজ', 'total' => '৬,০০০', 'day' => '2026-12-10']))->assertSessionHasNoErrors();
        $work = FreeTeamWork::query()->sole();
        $this->get(route('panel.free_team.earn', [$mitu, 'project' => $this->website->getKey()]))->assertOk()->assertSee('হোম পেজ')->assertSee('৬০০০.০০');
        $pay = $this->form(['basis' => 'piece', 'work_id' => (string) $work->getKey(), 'amount' => '৬৫০০']);
        $this->followingRedirects()->from(route('panel.free_team.earn', $mitu))->post(route('panel.free_team.earn.store', $mitu), $pay)->assertOk()->assertSee('name="yes"', false)->assertSee('৬৫০০');
        $this->post(route('panel.free_team.earn.store', $mitu), ['yes' => 1, 'over' => 'বাড়তি পাতা', 'finished' => 1] + $pay)->assertSessionHasNoErrors();
        $this->assertSame([6500_00, 'done'], [FreeTeamEarning::query()->sole()->amount_paisa, $work->refresh()->state]);
        $this->get(route('panel.free_team.person', $mitu))->assertOk()->assertSee('৬,৫০০')->assertSee('বাড়তি পাতা');

        $id = (string) $mitu->getKey();
        $this->get(route('panel.free_team.pay'))->assertOk()->assertSee('মিতু আক্তার')->assertDontSee('রনি ডিজাইন');
        $sums = fn (string $sum) => ['form_key' => (string) Str::uuid(), 'account_id' => $this->freeBank, 'day' => '2026-12-23', 'reference' => 'BNK-৭', 'pay' => [$id => ['on' => 1, 'amount' => $sum]]];
        $this->post(route('panel.free_team.pay.store'), $sums('৬৫০১'))->assertSessionHasErrors('pay.'.$id);
        $this->post(route('panel.free_team.pay.store'), $sums('৫,০০০'))->assertSessionHasNoErrors();
        $run = FreeTeamRun::query()->sole();
        $payment = FreeTeamPayment::query()->sole();
        $this->assertSame(-5000_00, $this->freeAccountBalance($this->freeBank));
        $this->get(route('panel.free_team.payment', $run))->assertOk()->assertSee('মিতু আক্তার');
        $this->get(route('panel.free_team.payments'))->assertOk()->assertSee('৫,০০০');
        $this->get(route('panel.free_team.slip', $payment))->assertOk()->assertSee('নকশা আইটি')->assertSee('৫,০০০')->assertDontSee('1811445577');
        $this->get(route('panel.vouchers.show', $payment->voucher_id))->assertOk()->assertSee(route('panel.free_team.person', $mitu), false);
        $this->post(route('panel.free_team.earn.undo', FreeTeamEarning::query()->sole()), ['reason' => 'ভুল মানুষের নামে'])->assertSessionHasErrors('form');
        $this->post(route('panel.free_team.slip.undo', $payment), ['reason' => 'ভুল হিসাব থেকে'])->assertSessionHasNoErrors();
        $this->get(route('panel.free_team.slip', $payment))->assertOk()->assertSee('বাতিল');
        $this->assertSame(6500_00, Team::owedTo($mitu));
        $this->post(route('panel.free_team.person.away', $mitu), ['away' => 1])->assertSessionHasErrors('form');
    }

    public function test_hours_and_the_page_of_a_project(): void
    {
        $this->freeHours($this->support, 90, '2026-12-20', $this->freeMember, true);
        $this->get(route('panel.free_team.person', $this->tania))->assertOk()->assertSee('১ ঘণ্টা ৩০ মিনিট');
        $this->get(route('panel.free_team.earn', [$this->tania, 'project' => $this->support->getKey(), 'until' => '2026-12-19']))->assertOk()->assertDontSee('name="basis" value="hours"', false);
        $this->get(route('panel.free_team.earn', [$this->tania, 'project' => $this->support->getKey()]))->assertOk()->assertSee('name="basis" value="hours"', false)->assertSee('৪০০.০০');
        $this->post(route('panel.free_team.earn.store', $this->tania), $this->form(['project_id' => (string) $this->support->getKey(), 'basis' => 'hours', 'hour' => '৪০০']))->assertSessionHasNoErrors();
        $this->post(route('panel.free_team.earn.store', $this->tania), $this->form(['project_id' => (string) $this->support->getKey(), 'basis' => 'hours', 'hour' => '৪০০']))->assertSessionHasErrors('day');
        $this->agreed($this->roni, $this->support);
        $html = view('free_team::partials.project', ['project' => $this->support])->render();
        $this->assertStringContainsString('৬০০', $html);
        $this->assertStringContainsString('রনি ডিজাইন', $html);
    }

    public function test_who_may_do_what_and_the_own_page(): void
    {
        $this->earned($this->tania, $this->website, ['amount' => 1234_00]);
        $this->earned($this->roni, $this->website, ['amount' => 777_00]);
        $this->asFreeStaff();
        foreach (['index', 'pay', 'payments', 'report'] as $page) {
            $this->get(route('panel.free_team.'.$page))->assertForbidden();
        }
        $this->get(route('panel.free_team.person', $this->tania))->assertForbidden();
        $this->post(route('panel.free_team.pay.store'), [])->assertForbidden();
        $this->post(route('panel.free_team.earn.store', $this->tania), [])->assertForbidden();
        // The own figures, nobody else's.
        $this->get(route('panel.free_team.mine'))->assertOk()->assertSee('১,২৩৪')->assertDontSee('৭৭৭')->assertDontSee('রনি ডিজাইন');

        $this->asNewFreeStaff('viewer');
        $this->get(route('panel.free_team.mine'))->assertNotFound();
        $this->post(route('panel.free_team.person.store'), ['name' => 'x'])->assertForbidden();
        $this->asNewFreeStaff('manager');
        $this->get(route('panel.free_team.index'))->assertOk()->assertSee('৭৭৭');
        $this->get(route('panel.free_team.mine'))->assertNotFound();
    }

    public function test_another_business_and_the_module_switched_off(): void
    {
        $earning = $this->earned($this->tania, $this->website, ['amount' => 1234_00]);
        $run = $this->paid([(string) $this->tania->getKey() => 10]);
        ['business' => $other] = $this->signInOwner('freelancer');
        BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M47'], ['enabled' => true]);
        $this->get(route('panel.free_team.index'))->assertOk()->assertDontSee('তানিয়া');
        $this->get(route('panel.free_team.person', $this->tania))->assertNotFound();
        $this->get(route('panel.free_team.payment', $run))->assertNotFound();
        $this->post(route('panel.free_team.earn.undo', $earning), ['reason' => 'not mine at all'])->assertNotFound();
        $this->get(route('panel.free_team.pay'))->assertOk();
        $this->get(route('panel.free_team.report'))->assertOk();

        $this->asFreeOwner();
        $this->freeModule('M47', false);
        $this->freshAccess();
        $this->assertNotSame(200, $this->get(route('panel.free_team.index'))->status());
    }

    public function test_an_employee_with_a_salary_is_pointed_to_the_pages_of_salaries(): void
    {
        $this->freeModule('M79');
        \App\Modules\Reports\Support\ModuleSwitch::flush();
        (new \App\Modules\Hr\Models\Employee)->forceFill(['business_id' => $this->agency->getKey(), 'party_id' => $this->tania->party_id, 'number' => 'E-1', 'joined_on' => '2026-01-01', 'pay_kind' => 'monthly'])->save();
        $this->earned($this->tania, $this->website, ['amount' => 100_00]);
        $this->get(route('panel.free_team.person', $this->tania))->assertOk()->assertSee(__('free_team.employee'));
        $this->get(route('panel.free_team.pay'))->assertOk()->assertSee(__('free_team.employee'));
        $this->get(route('panel.free_team.person', $this->roni))->assertOk()->assertDontSee(__('free_team.employee'));
    }

    public function test_every_page_in_english_and_the_exports(): void
    {
        $this->freeHours($this->website, 90, '2026-12-20', $this->freeMember, true);
        $this->agreed($this->tania, $this->website, ['basis' => 'percent', 'percent_bp' => 1000, 'what' => 'Lead']);
        $work = $this->agreed($this->tania, $this->website);
        $this->earned($this->tania, $this->website, ['amount' => 100_00], $work);
        $run = $this->paid([(string) $this->tania->getKey() => 50]);
        $this->withSession(['locale' => 'en']);

        foreach ([route('panel.free_team.index'), route('panel.free_team.person', $this->tania), route('panel.free_team.earn', [$this->tania, 'project' => $this->website->getKey()]), route('panel.free_team.pay'), route('panel.free_team.payments'), route('panel.free_team.payment', $run),
            route('panel.free_team.slip', $run->payments()->sole()), route('panel.free_team.report'), route('panel.free_team.report', ['by' => 'project']), route('panel.free_team.report', ['by' => 'month'])] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            str_contains($url, '/slips/') || $this->assertStringContainsString('<html lang="en"', $html);
            $this->assertDoesNotMatchRegularExpression('/\bfree_team\.[a-z_]+/', preg_replace('/(?:href|action|src)="[^"]*"|name="[^"]*"/', '', $html), $url);
        }

        foreach (['csv', 'xlsx'] as $format) {
            $this->get(route('panel.free_team.report', ['export' => $format]))->assertOk();
        }

        foreach (['bn', 'en'] as $lang) {
            $keys[$lang] = array_keys(\Illuminate\Support\Arr::dot(require app_path('Modules/FreeTeam/lang/'.$lang.'/free_team.php')));
        }

        $this->assertSame($keys['bn'], $keys['en']);
    }

    /** Batch 30: the books, the cash book, the list of dues and the costs tell nobody whose pay it is who may not see the team. */
    public function test_the_books_name_nobody_without_the_right_to_the_team(): void
    {
        $this->earned($this->tania, $this->website, ['amount' => 1234_00]);
        $this->earned($this->roni, $this->website, ['amount' => 777_00]);
        $this->paid([(string) $this->tania->getKey() => 500]);
        $role = \App\Models\Role::query()->where('business_id', $this->agency->getKey())->where('key', 'data_entry')->firstOrFail();
        array_map(fn (string $key) => $role->permissions()->firstOrCreate(['permission' => $key]), ['core.ledger.ledger.view', 'core.ledger.account.view', 'core.ledger.dues.view', 'core.report.expense.view', 'core.ledger.cashbook.view']);
        $account = fn (string $code) => (string) \App\Models\Account::query()->withoutGlobalScope('business')->where('business_id', $this->agency->getKey())->where('code', $code)->value('id');
        $days = ['from' => '2026-12-01', 'to' => '2026-12-23'];
        $entry = \App\Models\JournalEntry::query()->withoutGlobalScope('business')->where('voucher_id', FreeTeamPayment::query()->sole()->voucher_id)->sole();
        $pages = [route('panel.accounts.show', [$account('2020')] + $days), route('panel.accounts.show', [$account('2010')] + $days), route('panel.journal.show', $entry), route('panel.dues.index'),
            route('panel.reports.account_statement', ['account_id' => $account('2020'), 'period' => 'custom'] + $days), route('panel.reports.expense', ['group_by' => 'voucher', 'scope' => 'all', 'period' => 'custom'] + $days), route('panel.cashbook.index', ['date' => '2026-12-22'])];

        // Who may see the team reads the names.
        foreach (array_slice($pages, 0, 3) as $page) {
            $this->assertMatchesRegularExpression('/তানিয়া|রনি ডিজাইন/u', (string) $this->get($page)->assertOk()->getContent());
        }

        $this->asFreeStaff();
        foreach ($pages as $page) {
            // The list to pick a person from names everybody of M10, that is no secret.
            $this->assertDoesNotMatchRegularExpression('/তানিয়া|রনি ডিজাইন/u', (string) preg_replace('/<option.*?<\/option>/su', '', (string) $this->get($page)->assertOk()->getContent()));
        }
        $this->get($pages[0])->assertSee(__('payroll.hidden_person'))->assertSee('১,২৩৪');
        $this->get(end($pages))->assertSee(__('payroll.hidden_person'))->assertSee('৫০০');
        app()->setLocale('en');
        $this->get($pages[0])->assertOk()->assertDontSee('payroll.hidden');
    }
}
