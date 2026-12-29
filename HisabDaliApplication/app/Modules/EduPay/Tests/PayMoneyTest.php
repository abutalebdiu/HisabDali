<?php

namespace App\Modules\EduPay\Tests;

use App\Models\AuditLog;
use App\Modules\EduPay\Models\EduPayPayment;
use App\Modules\EduPay\Support\Pays;
use App\Modules\EduPay\Support\Rates;
use App\Modules\EduPay\Support\Slips;
use App\Modules\Home\Tests\Ids;
use App\Modules\Hr\Support\Employees;
use App\Modules\Parties\Models\Party;
use App\Modules\Payroll\Support\Structures;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.04 Money given to teachers, taken back, HR and what stays private. Added by hand (batch 44). */
class PayMoneyTest extends TestCase
{
    use PaySetup;
    use RefreshDatabase;

    public function test_money_in_parts_never_more_than_owed_and_back_in_the_right_order(): void
    {
        [$a, $t] = [$this->batch(), $this->teacher()];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->rate($t, 1000);
        $this->held($a, '2027-01-02');
        $this->assertSame('more_than_owed', $this->no(fn () => $this->give($t, 1)));
        $slip = $this->write($t);
        $key = (string) Str::uuid();
        $first = $this->give($t, 600, $key);
        $this->assertSame([(string) $first->id, 1], [(string) $this->give($t, 600, $key)->id, EduPayPayment::query()->count()]);
        $this->assertStringStartsWith('CS', (string) $first->voucher->number);
        $this->assertSame([-400, 49400, 40000], [$this->books('2020', (string) $t->party_id), $this->books('1010'), Pays::owedTo($t)]);
        $this->assertSame('more_than_owed', $this->no(fn () => $this->give($t, 401)));

        // The slip goes back only after its money, from its own page and from the page of vouchers.
        $this->assertSame('edu_paid_first', $this->no(fn () => Slips::undo($slip, 'ভুল লেখা হয়েছে', $this->eduUserId())));
        $this->assertSame('edu_paid_first', $this->no(fn () => Vouchers::reverse($slip->voucher->refresh(), 'ভুল লেখা হয়েছে', $this->eduUserId())));
        $this->assertTrue($slip->refresh()->stands());
        Vouchers::reverse($first->voucher->refresh(), 'ভুল লেখা হয়েছে', $this->eduUserId());
        $this->assertSame([false, 100000], [$first->refresh()->load('voucher')->stands(), Pays::owedTo($t)]);
        $this->assertSame('undone', $this->no(fn () => Pays::undo($first, 'আবার চাপা হয়েছে', $this->eduUserId())));
        Vouchers::reverse($slip->voucher->refresh(), 'ভুল লেখা হয়েছে', $this->eduUserId());
        $this->assertSame([false, 0, 0, 100000], [$slip->refresh()->stands(), Pays::owedTo($t), $this->books('5140'), $this->look($t)['sum']]);
    }

    public function test_a_teacher_with_a_salary_in_hr_is_not_reckoned_here_but_what_is_owed_is_given(): void
    {
        [$a, $t, $two] = [$this->batch(), $this->teacher(), $this->teacher('Teacher Two')];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->lesson($a, ['sun'], more: ['teacher' => (string) $two->party_id]);
        $this->rate($t, 500);
        $this->rate($two, 500);
        $this->held($a, '2027-01-02');
        $this->write($t);
        $this->held($a, '2027-01-04');
        $this->held($a, '2027-01-03');
        $this->hrOn();
        // On the list of staff alone changes nothing; a salary does.
        $employee = Employees::ofParty($this->coaching, $t->party, 'monthly', $this->eduUserId());
        $this->assertSame([50000, false], [$this->look($t)['sum'], $this->look($t)['hr']]);
        Structures::add($employee->load('business'), '2027-01-01', ['kind' => 'monthly', 'basic_paisa' => 1000000, 'allowances' => [], 'pieces' => [], 'over_way' => 'none', 'over_times' => 0, 'over_paisa' => 0, 'commission_from' => 'hand', 'commission_bp' => 0, 'absence_by' => 'none'], null, $this->eduUserId());
        $this->assertSame([0, true, false], [$this->look($t)['sum'], $this->look($t)['hr'], $this->look($two)['hr']]);
        $this->assertSame('in_hr', $this->no(fn () => $this->write($t, ['more' => 1000, 'more_why' => 'other'])));
        $this->assertSame(50000, $this->write($two)->total_paisa);
        $this->give($t, 500);
        $this->assertSame(0, Pays::owedTo($t));
    }

    public function test_no_sum_in_the_change_log_and_nobody_becomes_a_worker(): void
    {
        [$a, $t] = [$this->batch(), $this->teacher()];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->rate($t, 7731);
        $this->held($a, '2027-01-02');
        $slip = $this->write($t);
        Pays::undo($this->give($t, 7731), 'ভুল লেখা হয়েছে', $this->eduUserId());
        Slips::undo($slip, 'ভুল লেখা হয়েছে', $this->eduUserId());
        $log = Ids::without(AuditLog::query()->withoutGlobalScopes()->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('education.coaching.pay.written', $log);
        $this->assertStringContainsString('education.coaching.pay.given', $log);
        $this->assertStringNotContainsString('7731', $log);
        $this->assertSame(0, DB::table('party_roles')->where('party_id', $t->party_id)->count());
        $this->assertNotContains('worker', Party::offeredRoles($this->coaching));
        $memos = DB::table('ledger_entries')->where('business_id', $this->coaching->getKey())->pluck('description')->implode(' ');
        $this->assertStringNotContainsString('Teacher One', $memos);
    }

    public function test_words_go_when_the_owner_is_deleted_and_the_books_stay(): void
    {
        [$a, $t] = [$this->batch(), $this->teacher()];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $rate = Rates::save($this->coaching, null, ['teacher_id' => (string) $t->id, 'kind' => 'lesson', 'amount_paisa' => 50000, 'starts_on' => '2027-01-01', 'note' => 'কথা হয়েছে'], $this->eduUserId());
        $this->held($a, '2027-01-02');
        $this->write($t);
        $payment = Pays::give($this->coaching, [(string) $t->id => 10000], ['account_id' => $this->cash, 'day' => '2027-01-12', 'key' => (string) Str::uuid(), 'reference' => 'TX9'], $this->eduUserId())->sole();
        Rates::forget($this->eduUserId());
        $this->assertSame(['কথা হয়েছে', 'TX9'], [$rate->refresh()->note, $payment->refresh()->reference], 'a business that is not closed keeps them');
        DB::table('businesses')->where('id', $this->coaching->getKey())->update(['status' => 'closed']);
        Rates::forget($this->eduUserId());
        $this->assertSame([null, null, 10000], [$rate->refresh()->note, $payment->refresh()->reference, $payment->amount_paisa]);
    }
}
