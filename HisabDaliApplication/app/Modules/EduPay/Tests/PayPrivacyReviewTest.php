<?php

namespace App\Modules\EduPay\Tests;

use App\Models\Account;
use App\Models\AuditLog;
use App\Modules\EduPay\Models\EduPayRate;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\Home\Tests\Ids;
use App\Modules\Parties\Models\Party;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.04, M74.05 Review of privacy: what a teacher earns is read, or worked out, by nobody without the key; ids of another centre inside a form. Names and sums are invented. Added by hand (batch 44). */
class PayPrivacyReviewTest extends TestCase
{
    use PaySetup;
    use RefreshDatabase;

    public function test_no_page_tells_or_lets_work_out_the_pay_of_a_teacher(): void
    {
        [$a, $t] = [$this->batch('SSC গণিত'), $this->teacher('আসিফ নমুনা')];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->rate($t, 1234);
        $this->held($a, '2027-01-02');
        $slip = $this->write($t);
        $pay = $this->give($t, 700);
        $log = Ids::without(AuditLog::query()->withoutGlobalScopes()->get()->toJson(JSON_UNESCAPED_UNICODE).DB::table('notifications')->get()->toJson());

        foreach (['123400', '1234', '70000'] as $sum) {
            $this->assertStringNotContainsString($sum, $log);
        }

        $all = [url('/panel'), route('panel.coaching_profit.index'), route('panel.coaching_profit.index', ['share' => 'hours']), route('panel.coaching_profit.index', ['export' => 'pdf']), route('panel.coaching_costs.index'), route('panel.coaching_costs.index', ['export' => 'pdf']), route('panel.coaching_batches.show', $a), route('panel.coaching_batches.index'), route('panel.coaching_teachers.index'),
            route('panel.coaching_days.index', ['day' => '2027-01-02']), route('panel.coaching_report.index'), route('panel.parties.show', $t->party_id), route('panel.parties.index')];
        $owner = (string) $this->get(route('panel.coaching_profit.index'))->assertOk()->getContent();
        $this->assertStringContainsString('১,২৩৪', $owner);
        // The profit and loss of the whole books has a key of its own: who holds it sees the sum of all pay there.
        $this->asEduStaff('manager', without: ['education.coaching.pay.view', 'education.coaching.pay.manage', 'core.ledger.profit.view', 'core.report.money.view']);

        foreach ($all as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();

            foreach (['১,২৩৪', '1,234', '৫৩৪', '1234.00'] as $sum) {
                $this->assertStringNotContainsString($sum, $html, $url);
            }
        }

        // The books show the sum as every wage there, but never whose it is.
        foreach ([route('panel.journal.index'), ...array_map(fn (string $code) => route('panel.accounts.show', Account::query()->where('code', $code)->sole()), ['5140', '2020', '1010']), route('panel.cashbook.index'), route('panel.vouchers.index')] as $url) {
            $response = $this->get($url);
            $this->assertStringNotContainsString('আসিফ', $response->isOk() ? strip_tags((string) preg_replace('#<(select|datalist|script)\b.*?</\1>#s', '', (string) $response->getContent())) : '', $url);
        }

        foreach ([$slip->voucher_id, $pay->voucher_id] as $voucher) {
            $this->assertContains($this->get(route('panel.vouchers.show', $voucher))->getStatusCode(), [403, 404]);
        }

        // Nor a person of the generic pages who may see payables.
        foreach (['panel.reports.account_statement', 'panel.suppliers.show'] as $name) {
            if (Route::has($name)) {
                $response = $this->get(route($name, $name === 'panel.suppliers.show' ? [$t->party_id] : ['party' => $t->party_id]));
                $this->assertStringNotContainsString('১,২৩৪', $response->isOk() ? (string) $response->getContent() : '', $name);
            }
        }
    }

    public function test_ids_of_another_centre_and_no_worker(): void
    {
        [$a, $t] = [$this->batch(), $this->teacher()];
        $rate = $this->rate($t, 500);
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->held($a, '2027-01-02');
        $slip = $this->write($t);
        $pay = $this->give($t, 100);
        $this->assertNotContains('worker', Party::offeredRoles($this->coaching));
        $this->assertSame(0, DB::table('party_roles')->where('role_key', 'worker')->count());
        $this->signInOwner('coaching');

        foreach ([route('panel.coaching_pay.teacher', $t), route('panel.coaching_pay.slip', $slip), route('panel.coaching_pay.payment', $pay), route('panel.coaching_pay.rates.edit', $rate)] as $url) {
            $this->get($url)->assertNotFound();
        }

        $form = ['teacher_id' => (string) $t->getKey(), 'group_id' => '', 'kind' => 'lesson', 'amount' => '900', 'starts_on' => '2027-01-01'];
        $this->post(route('panel.coaching_pay.rates.store'), $form)->assertSessionHasErrors();
        $this->put(route('panel.coaching_pay.rates.update', $rate), $form)->assertNotFound();
        $this->delete(route('panel.coaching_pay.rates.destroy', $rate))->assertNotFound();
        $this->post(route('panel.coaching_pay.month.store'), ['month' => '2027-01', 'day' => '2027-01-12', 'form_key' => (string) Str::uuid(), 'rows' => [(string) $t->getKey() => ['on' => '1', 'seen' => '0']]])->assertSessionHasErrors();
        $this->post(route('panel.coaching_pay.give.store'), ['pay' => [(string) $t->getKey() => ['on' => '1', 'amount' => '10']], 'account_id' => $this->cash, 'day' => Reckon::today(), 'form_key' => (string) Str::uuid()])->assertSessionHasErrors();
        $this->assertSame([1, 50000], [EduPayRate::query()->withoutGlobalScopes()->count(), (int) $rate->refresh()->amount_paisa]);
        $this->assertNull($slip->refresh()->undone_at);
    }
}
