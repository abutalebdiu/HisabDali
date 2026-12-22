<?php

namespace App\Modules\Payroll\Tests;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Support\PayRuns;
use App\Modules\Receivables\Support\DuesBook;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsGateway;
use App\Modules\Sms\Support\SmsWallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M79.07 Payslips: for the office, for the employee alone, on paper and by SMS; and who else can learn what somebody earns. Added by hand (batch 19). */
class PayslipTest extends TestCase
{
    use PayrollTestSetup, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_an_employee_sees_only_his_own_slips(): void
    {
        [$owner, $business, $karim] = $this->ready();
        [$salma, $login] = $this->employeeWithLogin($business);
        $this->asMember($owner, $business);
        $this->pay($salma, ['basic_paisa' => 1234500]);
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $hers = PayLine::query()->where('employee_id', $salma->id)->sole();
        $his = PayLine::query()->where('employee_id', $karim->id)->sole();

        // Nothing before it is approved.
        $this->asMember($login, $business);
        $this->get(route('panel.my_payslips.index'))->assertOk()->assertSee('এখনো কোনো স্লিপ নেই');
        $this->get(route('panel.my_payslips.show', $hers))->assertNotFound();
        $this->asMember($owner, $business);
        $this->approved($business, $run);
        $notice = Notification::query()->where('user_id', $login->id)->where('type', 'payroll.slip')->where('channel', 'in_app')->sole();
        $this->assertDoesNotMatchRegularExpression('/১২,৩৪৫|12,?345/', $notice->title.$notice->body);
        $this->assertSame(route('panel.my_payslips.show', $hers, absolute: false), $notice->url);

        $this->asMember($login, $business);
        $this->get(route('panel.my_payslips.index'))->assertOk()->assertSee('৳১২,৩৪৫.০০')->assertDontSee('৳১৫,০০০.০০');
        $this->get(route('panel.my_payslips.show', $hers))->assertOk()->assertSee('মূল বেতন')->assertSee('৳১২,৩৪৫.০০');
        $this->get(route('panel.my_payslips.print', [$hers, 'lang' => 'en']))->assertOk()->assertSee('Basic pay')->assertSee('৳12,345.00');
        $this->get(route('panel.my_payslips.show', $his))->assertNotFound();
        $this->get(route('panel.my_payslips.print', $his))->assertNotFound();
        $this->get(route('panel.payroll.slip', [$run, $his]))->assertForbidden();
        $this->get(route('panel.payroll.show', $run))->assertForbidden();

        // Taken back, the slip is gone; somebody without an employee behind the login has no page.
        PayRuns::reverse($run->fresh(), 'হাজিরা ভুল লেখা হয়েছিল', (string) $owner->id);
        $this->get(route('panel.my_payslips.show', $hers))->assertNotFound();
        $this->signInStaff($business, 'manager');
        $this->get(route('panel.my_payslips.index'))->assertNotFound();
    }

    public function test_slips_on_paper_in_both_languages_and_two_on_a_sheet(): void
    {
        [$owner, $business] = $this->ready();
        $rahim = $this->employee($business, 'রহিম');
        $this->pay($rahim, ['allowances' => [['key' => 'house', 'name' => null, 'way' => 'percent', 'value' => 5000], ['key' => 'x', 'name' => 'টিফিন', 'way' => 'taka', 'value' => 30000]]]);
        $run = PayRuns::draft($business, self::MONTH, (string) $owner->id);
        $this->get(route('panel.payroll.slips', $run))->assertNotFound();
        $this->approved($business, $run);
        $page = $this->get(route('panel.payroll.slips', $run))->assertOk()->assertSee('বেতনের স্লিপ')->assertSee('করিম মিয়া')->assertSee('রহিম')->assertSee('টিফিন')->assertSee('বাড়িভাড়া')->assertSee('কর্মচারীর সই')->getContent();
        $this->assertSame([2, 2], [substr_count($page, 'class="page a4"'), substr_count($page, 'class="slip"')]);
        $page = $this->get(route('panel.payroll.slips', [$run, 'paper' => 'half', 'lang' => 'en']))->assertOk()->assertSee('House rent')->assertSee('Salary 11-2026')->assertSee('৳22,800.00')->getContent();
        $this->assertSame([1, 2], [substr_count($page, 'class="page half"'), substr_count($page, 'class="slip"')]);
        $this->noRawWords($page);
        $line = $run->lines()->where('employee_id', $rahim->id)->sole();
        $this->get(route('panel.payroll.slip', [$run, $line]))->assertOk()->assertSee('৳২২,৮০০.০০')->assertDontSee('করিম মিয়া');
    }

    public function test_sms_only_when_pressed_and_nobody_twice(): void
    {
        [$owner, $business] = $this->ready();
        $rahim = $this->employee($business, 'রহিম');
        $this->pay($rahim);
        $run = $this->approved($business);
        $this->assertSame(0, SmsMessage::query()->count());

        // Rahim has no mobile; the balance is empty.
        $this->get(route('panel.payroll.sms', $run))->assertOk()->assertSee('মোবাইল নেই বা SMS চান না: রহিম')->assertSee('SMS ব্যালেন্সে কুলায় না');
        $this->post(route('panel.payroll.sms.send', $run))->assertSessionHasErrors('sms');
        $this->assertSame(0, SmsMessage::query()->count());

        SmsWallet::credit($business, 50, 'grant', null, (string) $owner->id, 'পরীক্ষা');
        $this->get(route('panel.payroll.sms', $run))->assertOk()->assertSee('১ জন')->assertSee('হাতে পাবেন ৳১৫,০০০.০০');
        $this->assertSame(0, SmsMessage::query()->count());
        $this->post(route('panel.payroll.sms.send', $run))->assertSessionHas('success');
        $sms = SmsMessage::query()->sole();
        $this->assertSame(['payslip', '+8801711223344'], [$sms->purpose, $sms->mobile]);
        $this->assertStringContainsString('৳১৫,০০০.০০', $sms->body);
        $this->assertStringNotContainsString('মূল বেতন', $sms->body);
        $this->post(route('panel.payroll.sms.send', $run))->assertSessionHasErrors('sms');
        $this->assertSame(1, SmsMessage::query()->count());

        // Who reads the SMS log without the right to see salaries does not read the sum there.
        $this->get(route('panel.sms.index'))->assertOk()->assertSee('৳১৫,০০০.০০');
        $this->signInStaff($business, 'manager');
        $this->get(route('panel.sms.index'))->assertOk()->assertDontSee('৳১৫,০০০.০০')->assertSee('কর্মচারীর বেতন');
        $this->get(route('panel.sms.index', ['q' => '১৫,০০০']))->assertOk()->assertDontSee('+8801711223344');
        $this->get(route('panel.sms.show', $sms))->assertOk()->assertDontSee('৳১৫,০০০.০০');
    }

    public function test_an_sms_that_did_not_go_can_be_sent_again(): void
    {
        [$owner, $business] = $this->ready();
        $run = $this->approved($business);
        SmsWallet::credit($business, 50, 'grant', null, (string) $owner->id, 'পরীক্ষা');
        app()->bind(SmsGateway::class, fn () => new class implements SmsGateway
        {
            public function send(string $mobile, string $body, ?string $senderId = null): array
            {
                return ['ok' => false, 'provider_ref' => null, 'error' => 'down'];
            }
        });
        $this->post(route('panel.payroll.sms.send', $run))->assertSessionHas('error');
        $this->assertNull(PayLine::query()->sole()->sms_at);
        $this->assertSame([50, 'failed'], [SmsWallet::balance($business), SmsMessage::query()->sole()->status]);
        app()->offsetUnset(SmsGateway::class);
        $this->post(route('panel.payroll.sms.send', $run))->assertSessionHas('success');
        $this->assertNotNull(PayLine::query()->sole()->sms_at);
    }

    public function test_the_books_do_not_tell_whose_salary_it_is(): void
    {
        [$owner, $business, $karim] = $this->ready();
        $this->approved($business);
        $entry = JournalEntry::withoutGlobalScope('business')->sole();
        $wages = Account::query()->where('code', '5140')->sole();
        $owed = Account::query()->where('code', '2020')->sole();
        $pages = [route('panel.journal.show', $entry), route('panel.accounts.show', $wages), route('panel.accounts.show', $owed)];

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertSee('করিম মিয়া');
        }

        $dues = fn () => array_column(DuesBook::rows((string) $business->id, '2026-12-05'), 'party_name');
        $this->assertSame(['করিম মিয়া'], $dues());
        $manager = $this->signInStaff($business, 'manager');
        $this->openBusinessAs($manager, $business);

        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee('করিম মিয়া')->assertSee('কর্মচারীর বেতন');
        }

        $this->assertSame([], $dues());
        // The name stands in the list to choose a party from, as before; the figures have none, and asking for one person finds nothing.
        $table = fn (array $q) => preg_replace('/<select.*?<\/select>/su', '', (string) $this->get(route('panel.reports.expense', $q))->assertOk()->getContent());
        $this->assertStringNotContainsString('করিম মিয়া', $table(['group_by' => 'party']));
        $this->assertStringNotContainsString('১৫,০০০', $table(['group_by' => 'party', 'party_id' => (string) $karim->party_id]));
        $this->asMember($owner, $business);
        $this->assertSame(['করিম মিয়া'], $dues());
    }
}
