<?php

namespace App\Modules\Labour\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\JournalLine;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Hr\Models\Employee;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use App\Modules\Labour\Support\WageDues;
use App\Modules\Labour\Support\WageMoney;
use App\Modules\Labour\Support\WagePosting;
use App\Modules\Parties\Models\Party;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M07.03 Advances of workers: given, taken off wages, come back, set off,
 * the extra of a payment, and all of it taken back again from either page
 * (SRS AC-M07.03-01 to -09). The books balance each time. Added by hand (batch 50).
 */
class WageAdvanceTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00', 'Asia/Dhaka'));
        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        ['business' => $this->business, 'user' => $this->owner] = $this->signInOwner('farm');
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M07'], ['enabled' => true]);
    }

    public function test_an_advance_is_no_cost_and_carries_no_crop(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '১,০০০', '2026-12-19', ['notes' => 'ছেলের চিকিৎসার জন্য'])->assertSessionHasNoErrors()->assertRedirect(route('panel.workers.show', $kalam));

        $voucher = Voucher::query()->sole();
        $this->assertSame(['wage_advance', 100000, 'WA'], [$voucher->voucher_type, (int) $voucher->total_paisa, substr($voucher->number, 0, 2)]);
        $this->assertSame([100000, -100000, 0], [$this->net('1110', $kalam), $this->net('1010'), $this->net('5140')]);
        $this->assertSame(0, JournalLine::withoutGlobalScope('business')->whereNotNull('operation_id')->count());
        $this->assertSame('wage_advance.v1', $voucher->journalEntry->posting_rule);
        // The need of a family is on the voucher only, and the sum in no change log.
        $this->assertStringNotContainsString('চিকিৎসা', $voucher->journalEntry->description);
        $this->assertSame(0, DB::table('audit_logs')->where('summary', 'like', '%১,০০০%')->count());
        $this->balanced();

        $this->get(route('panel.wage_advances.index'))->assertOk()->assertSee('কালাম')->assertSee('অগ্রিম ৳১,০০০.০০');
        $this->get(route('panel.workers.show', $kalam))->assertOk()->assertSee('এখন অগ্রিম আছে ৳১,০০০.০০')->assertSee(route('panel.wage_advances.show', $voucher));
        $this->get(route('panel.wage_advances.show', $voucher))->assertOk()->assertSee('ছেলের চিকিৎসার জন্য');
        $this->get(route('panel.vouchers.show', $voucher))->assertOk()->assertSee('কালাম-এর পাতা');
    }

    public function test_the_same_form_sent_twice_gives_once(): void
    {
        $kalam = $this->worker('কালাম');
        $key = (string) Str::uuid();
        $this->give($kalam, '1000', '2026-12-19', ['key' => $key])->assertSessionHasNoErrors();
        $this->give($kalam, '1000', '2026-12-19', ['key' => $key])->assertSessionHasNoErrors();
        $this->assertSame([1, 100000], [Voucher::query()->count(), $this->net('1110', $kalam)]);
    }

    public function test_wages_paid_with_a_deduction_and_taken_back_from_both_pages(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '1000', '2026-12-19');
        $this->work($kalam, '2026-12-22');
        $this->work($kalam, '2026-12-23');

        $this->get(route('panel.wage_payments.create', ['worker' => $kalam->party_id]))->assertOk()->assertSee('অগ্রিম ৳১,০০০.০০ আছে')->assertSee('value="১০০০.০০"', false)->assertSee('value="২০০.০০"', false);
        $this->pay($kalam, '২০০', ['deduct_advance' => '১০০০'])->assertSessionHasNoErrors();

        $payment = WagePayment::query()->sole();
        $this->assertSame([20000, 100000, 120000], [(int) $payment->amount_paisa, (int) $payment->deduct_paisa, (int) $payment->voucher->total_paisa]);
        $this->assertSame('wage_payment.v2', $payment->voucher->journalEntry->posting_rule);
        $this->assertSame([0, 0, -120000, 120000], [$this->net('2020', $kalam), $this->net('1110', $kalam), $this->net('1010'), $this->net('5140')]);
        $this->balanced();
        $this->get(route('panel.wage_payments.index'))->assertOk()->assertSee('৳১,২০০.০০')->assertSee('এর মধ্যে অগ্রিম থেকে ৳১,০০০.০০');
        $this->get(route('panel.wage_payments.show', $payment))->assertOk()->assertSee('অগ্রিম থেকে কাটা ৳১,০০০.০০')->assertSee($payment->voucher->number);

        // The advance is used: it stays until the payment is taken back, from its own page and from the page of vouchers.
        $advance = Voucher::query()->where('voucher_type', 'wage_advance')->sole();
        $this->post(route('panel.wage_advances.reverse', $advance), ['reason' => 'ভুল লোকের নামে লেখা হয়েছিল'])->assertSessionHas('error', __('wage_advances.errors.reverse_used'));
        $this->post(route('panel.vouchers.reverse', $advance), ['reason' => 'ভুল লোকের নামে লেখা হয়েছিল']);
        $this->assertTrue($advance->fresh()->isPosted());

        // The general page of a voucher takes the payment back, and its row follows.
        $this->post(route('panel.vouchers.reverse', $payment->voucher), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->assertTrue($payment->fresh()->isReversed());
        $this->assertSame('ভুল করে লেখা হয়েছিল', $payment->fresh()->reverse_reason);
        $this->assertSame([-120000, 100000, -100000], [$this->net('2020', $kalam), $this->net('1110', $kalam), $this->net('1010')]);
        $this->balanced();

        // Again, and back from the page of the payment.
        $this->pay($kalam, '200', ['deduct_advance' => '1000'])->assertSessionHasNoErrors();
        $second = WagePayment::query()->posted()->sole();
        $this->post(route('panel.wage_payments.reverse', $second), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHas('success', __('wage_payments.reversed_off'));
        $this->assertTrue($second->fresh()->isReversed());
        $this->post(route('panel.wage_payments.reverse', $second), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHas('error');

        // Now the advance can go too, and nothing is left but the work.
        $this->post(route('panel.wage_advances.reverse', $advance), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('panel.wage_advances.reverse', $advance), ['reason' => 'ভুল লোকের নামে লেখা হয়েছিল'])->assertSessionHas('success');
        $this->assertSame([-120000, 0, 0, 120000], [$this->net('2020', $kalam), $this->net('1110', $kalam), $this->net('1010'), $this->net('5140')]);
        $this->balanced();
        $this->get(route('panel.workers.show', $kalam))->assertOk()->assertSee('মজুরি থেকে কাটা')->assertSee('বাতিল');
    }

    public function test_too_much_is_not_taken_off(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '1000', '2026-12-19');
        $this->work($kalam, '2026-12-22', '2000');

        // More than the advance, more than the wages with the money, and on a day it was not given yet.
        $this->pay($kalam, '0', ['deduct_advance' => '1500'])->assertSessionHasErrors('deduct_advance');
        $this->pay($kalam, '1500', ['deduct_advance' => '1000'])->assertSessionHasErrors('amount');
        $this->pay($kalam, '0', ['deduct_advance' => '1000', 'paid_on' => '2026-12-18'])->assertSessionHasErrors('paid_on');
        $this->pay($kalam, '0')->assertSessionHasErrors('amount');
        $this->assertSame([0, 1], [WagePayment::query()->count(), Voucher::query()->count()]);

        // All of it off the advance, no money: no account is asked.
        $this->pay($kalam, '০', ['deduct_advance' => '৬০০.৫০', 'account_id' => ''])->assertSessionHasNoErrors();
        $this->assertSame([-139950, 39950, -100000], [$this->net('2020', $kalam), $this->net('1110', $kalam), $this->net('1010')]);
        $this->get(route('panel.wage_payments.show', WagePayment::query()->sole()))->assertOk();
        $this->balanced();
    }

    public function test_more_than_is_owed_becomes_an_advance_after_a_yes(): void
    {
        $jalil = $this->worker('জলিল');
        $this->work($jalil, '2026-12-22');

        $this->pay($jalil, '1000')->assertSessionHasErrors(['amount' => 'জলিল-এর বাকি মজুরি ৳৬০০.০০। বাড়তি ৳৪০০.০০ অগ্রিম হিসেবে দেবেন?']);
        $ask = session('wage_ask');
        $this->assertSame(['extra_ok' => $jalil->party_id.':40000'], $ask);
        $this->get(route('panel.wage_payments.create', ['worker' => $jalil->party_id]))->assertSee('হ্যাঁ, বাড়তিটা অগ্রিম')->assertSee('value="'.$ask['extra_ok'].'"', false);
        $this->assertSame(0, Voucher::query()->count());

        // A yes to 400 is no yes to 500.
        $this->pay($jalil, '1100', $ask)->assertSessionHasErrors('amount');
        $key = (string) Str::uuid();
        $this->pay($jalil, '1000', $ask + ['key' => $key])->assertSessionHasNoErrors();
        $this->pay($jalil, '1000', $ask + ['key' => $key])->assertSessionHasNoErrors();

        $this->assertSame([60000, 40000], [(int) Voucher::query()->where('voucher_type', 'wage_payment')->sole()->total_paisa, (int) Voucher::query()->where('voucher_type', 'wage_advance')->sole()->total_paisa]);
        $this->assertSame([0, 40000, -100000], [$this->net('2020', $jalil), $this->net('1110', $jalil), $this->net('1010')]);
        $this->balanced();

        // Nothing owed at all: the whole of it is an advance.
        $this->pay($jalil, '100')->assertSessionHasErrors('amount');
        $this->pay($jalil, '100', session('wage_ask'))->assertSessionHasNoErrors();
        $this->assertSame([50000, 1], [$this->net('1110', $jalil), WagePayment::query()->count()]);
        $this->balanced();
    }

    public function test_money_of_an_advance_comes_back(): void
    {
        $jalil = $this->worker('জলিল');
        $this->give($jalil, '400', '2026-12-20');

        $this->backs($jalil, '500')->assertSessionHasErrors(['amount' => 'জলিল-এর অগ্রিম ৳৪০০.০০; এর বেশি ফেরত লেখা যাবে না']);
        $this->backs($jalil, '100', '2026-12-19')->assertSessionHasErrors('day');
        $this->backs($jalil, '৪০০')->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$this->net('1110', $jalil), $this->net('1010')]);

        // The advance is used by the return; the return is taken back first.
        [$given, $back] = [Voucher::query()->where('voucher_type', 'wage_advance')->sole(), Voucher::query()->where('voucher_type', 'advance_return')->sole()];
        $this->post(route('panel.wage_advances.reverse', $given), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHas('error');
        $this->post(route('panel.wage_advances.reverse', $back), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHas('success');
        $this->assertSame([40000, -40000], [$this->net('1110', $jalil), $this->net('1010')]);
        $this->balanced();
    }

    public function test_the_two_are_set_off_without_money(): void
    {
        $kalam = $this->worker('কালাম');
        $this->get(route('panel.wage_advances.settle', $kalam))->assertRedirect(route('panel.wage_advances.index'));
        $this->give($kalam, '1000', '2026-12-19');
        $this->work($kalam, '2026-12-22');

        $this->get(route('panel.wage_advances.settle', $kalam))->assertOk()->assertSee('৳৬০০.০০ কাটা যাবে');
        $send = fn (int $seen, string $key) => $this->from(route('panel.wage_advances.settle', $kalam))->post(route('panel.wage_advances.settle.store', $kalam), ['seen' => $seen, 'key' => $key]);
        $send(50000, (string) Str::uuid())->assertSessionHasErrors('amount');
        $send(60000, $key = (string) Str::uuid())->assertSessionHasNoErrors();
        $send(60000, $key)->assertSessionHasNoErrors();
        $this->assertSame([0, 40000, -100000, 1], [$this->net('2020', $kalam), $this->net('1110', $kalam), $this->net('1010'), WagePayment::query()->count()]);
        $this->balanced();
    }

    public function test_a_big_advance_and_wages_still_owed_are_said_first(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '60000', '2026-12-19')->assertSessionHasErrors(['amount' => 'এটি কালাম-এর প্রায় ১০০ দিনের মজুরির সমান। ঠিক আছে?']);
        $this->give($kalam, '60000', '2026-12-19', session('wage_ask'))->assertSessionHasNoErrors();
        $this->give($kalam, '18000', '2026-12-19')->assertSessionHasNoErrors();
        // No daily wage, no such question.
        $amena = $this->worker('আমেনা', '');
        $this->give($amena, '60000', '2026-12-19')->assertSessionHasNoErrors();

        $this->work($amena, '2026-12-22', '500');
        $this->give($amena, '100', '2026-12-23')->assertSessionHasErrors('amount');
        $this->give($amena, '100', '2026-12-23', session('wage_ask'))->assertSessionHasNoErrors();
        // Opened from his page the form says it itself, and once is enough.
        $this->get(route('panel.wage_advances.create', ['worker' => $amena->party_id]))->assertOk()->assertSee('৳৫০০.০০ মজুরি বাকি আছে')->assertSee('name="owed_seen" value="'.$amena->party_id.':50000"', false);
        $this->work($kalam, '2026-12-22');
        $this->give($kalam, '60000', '2026-12-23')->assertSessionHasErrors('amount');
        $this->assertSame(['owed_seen', 'large_seen'], array_keys(session('wage_ask')));
        $this->give($kalam, '60000', '2026-12-23', session('wage_ask'))->assertSessionHasNoErrors();
        $this->balanced();
    }

    public function test_the_list_with_the_oldest_unpaid_day_print_and_csv(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 10:00', 'Asia/Dhaka'));
        [$kalam, $amena, $jalil] = [$this->worker('কালাম', '600', '+8801911000402'), $this->worker('আমেনা', '250'), $this->worker('জলিল')];
        $this->give($kalam, '1000', '2026-10-01');
        $this->work($kalam, '2026-12-22');
        $this->work($kalam, '2026-12-23');
        $this->work($amena, '2026-12-08', '300');
        $this->work($amena, '2026-12-09', '250');
        $this->pay($amena, '300', ['paid_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->give($jalil, '400', '2026-12-24');
        // A bill that was taken back is not the oldest one.
        $wrong = $this->work($kalam, '2026-12-01');
        DB::transaction(fn () => WagePosting::cancel($wrong, 'ভুল করে লেখা হয়েছিল'));

        $rows = WageDues::rows((string) $this->business->id, '2026-12-01', '2026-12-24');
        $this->assertSame([
            ['আমেনা', 25000, 0, 25000, '2026-12-09', 15, null, 55000, 30000, 0, 0],
            ['কালাম', 120000, 100000, 20000, '2026-12-22', 2, '2026-10-01', 120000, 0, 0, 0],
            ['জলিল', 0, 40000, -40000, null, null, '2026-12-24', 0, 0, 40000, 0],
        ], $rows->map(fn (array $r) => [$r['worker']->name(), $r['owed'], $r['advance'], $r['net'], $r['oldest'], $r['oldest_days'], $r['since'], $r['billed'], $r['paid'], $r['given'], $r['back']])->all());

        $page = $this->get(route('panel.wage_advances.index'))->assertOk()->assertSeeInOrder(['৳১,৪৫০.০০', '৳১,৪০০.০০', 'আমেনা', 'অনেক দিন: সবচেয়ে পুরোনো বাকি', 'কালাম', '৮৪ দিন ধরে শোধ হয়নি', 'জলিল']);
        $this->assertStringNotContainsString('1911000402', $page->getContent());
        $this->get(route('panel.wage_advances.index', ['state' => 'advance', 'q' => 'জলি']))->assertOk()->assertSee('জলিল')->assertDontSee('আমেনা');
        $this->get(route('panel.wage_advances.index', ['state' => ['x'], 'q' => ['y'], 'from' => ['z']]))->assertOk();
        $this->get(route('panel.wage_advances.paper'))->assertOk()->assertSee('কালাম')->assertDontSee('1911000402')->assertDontSee('০১৯১১');
        $csv = $this->get(route('panel.wage_advances.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('কালাম,1200.00,2026-12-22,1000.00,2026-10-01,200.00', $csv);
        $this->assertStringNotContainsString('11000402', $csv);

        // The worker list and the register show the net of each (FR-M07.03-14).
        $this->get(route('panel.workers.index'))->assertOk()->assertSee('বাকি ৳২০০.০০')->assertSee('৳৪৫০.০০');
        $this->get(route('panel.wage_register.index'))->assertOk()->assertSee('বাকি ৳২০০.০০');
    }

    public function test_a_worker_with_an_advance_stays_on_the_list(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '1000', '2026-12-19');
        $this->post(route('panel.workers.archive', $kalam))->assertSessionHas('error');
        $this->work($kalam, '2026-12-22', '1000');
        // Nothing between them, and still two open sums.
        $this->post(route('panel.workers.archive', $kalam))->assertSessionHas('error');
        $this->assertFalse($kalam->fresh()->isArchived());
        $this->pay($kalam, '0', ['deduct_advance' => '1000'])->assertSessionHasNoErrors();
        $this->post(route('panel.workers.archive', $kalam))->assertSessionHas('success');
        $this->give($kalam, '10', '2026-12-25')->assertSessionHasErrors('party_id');
    }

    public function test_an_older_payment_stays_as_it_was(): void
    {
        $jalil = $this->worker('জলিল');
        $this->work($jalil, '2026-12-22');
        $old = new WagePayment;
        $old->forceFill(['business_id' => $this->business->id, 'party_id' => $jalil->party_id, 'paid_on' => '2026-12-23', 'amount_paisa' => 60000, 'account_id' => $this->account('1010')]);
        WagePosting::pay($old);
        $this->assertSame([0, 0], [Voucher::query()->count(), $this->net('2020', $jalil)]);
        $this->get(route('panel.wage_payments.show', $old))->assertOk();
        $this->post(route('panel.wage_payments.reverse', $old), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHas('success');
        $this->assertSame([-60000, 0], [$this->net('2020', $jalil), $this->net('1010')]);
        $this->balanced();
    }

    public function test_the_voucher_itself_refuses_what_is_no_wage(): void
    {
        [$kalam, $other] = [$this->worker('কালাম'), $this->worker('জলিল')];
        $line = fn (string $code, array $more = []) => ['line_kind' => 'payment', 'account_id' => $this->account($code), 'amount_paisa' => 100] + $more;
        $try = function (string $type, array $lines, array $header = []) use ($kalam): string {
            try {
                Vouchers::create($this->business, $type, $header + ['voucher_date' => '2026-12-20', 'party_id' => $kalam->party_id], $lines);
            } catch (VoucherException $e) {
                return $e->codeKey;
            }

            return 'done';
        };

        foreach ([['wage_payment', [$line('5140')]], ['wage_payment', [$line('1010'), $line('1020')]], ['wage_payment', [$line('1010'), $line('1110', ['party_id' => $other->party_id])]], ['wage_payment', [$line('1010')], ['party_id' => null]], ['wage_advance', [$line('1110')]]] as $case) {
            $this->assertNotSame('done', $try(...$case));
        }

        $this->assertSame(0, Voucher::query()->count());
    }

    /** One advance is never in two books: an employee (M79) has his with his salary. */
    public function test_an_employee_has_his_advances_with_the_salary(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '700', '2026-12-19')->assertSessionHasNoErrors();
        $this->work($kalam, '2026-12-22');
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M79'], ['enabled' => true]);
        $employee = new Employee;
        $employee->forceFill(['business_id' => $this->business->id, 'party_id' => $kalam->party_id, 'number' => 'E-0001', 'joined_on' => '2026-12-22', 'state' => 'working'])->save();

        $this->assertSame([0, 70000], [WageMoney::outOf($kalam), Advances::loose($employee)]);
        $this->give($kalam, '100', '2026-12-24')->assertSessionHasErrors('party_id');
        $this->backs($kalam, '100')->assertSessionHasErrors('party_id');
        $this->pay($kalam, '100', ['deduct_advance' => '100'])->assertSessionHasErrors('deduct_advance');
        // More than the wages is refused as before, not offered as an advance.
        $this->pay($kalam, '700')->assertSessionHasErrors(['amount' => __('wage_payments.more_than_owed', ['name' => 'কালাম', 'owed' => '৳৬০০.০০'])]);
        $this->assertNull(session('wage_ask'));
        $this->get(route('panel.wage_advances.index'))->assertOk()->assertDontSee('৳৭০০');
        $this->get(route('panel.workers.show', $kalam))->assertOk()->assertDontSee('৳৭০০')->assertDontSee(route('panel.wage_advances.create'));

        // Taken over by the salaries: the paper here cannot go away under it.
        Advances::adopt($employee->load('business'), 70000, 10000, '2027-01', null, (string) $this->owner->id);
        $this->post(route('panel.wage_advances.reverse', Voucher::query()->sole()), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHas('error');
        $this->assertSame(70000, $this->net('1110', $kalam));
    }

    public function test_the_changes_of_the_tables_go_back_with_rows_in_place(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '1000', '2026-12-19');
        $this->work($kalam, '2026-12-22');
        $this->pay($kalam, '0', ['deduct_advance' => '600'])->assertSessionHasNoErrors();
        $role = DB::table('roles')->where('business_id', $this->business->id)->where('key', 'data_entry')->value('id');
        $keys = fn () => DB::table('role_permissions')->where('role_id', $role)->where('permission', 'like', 'agri.labor.advance.%')->pluck('permission')->all();

        $keep = require app_path('Modules/Labour/Database/Migrations/2027_01_24_103000_let_wage_payments_take_off_an_advance.php');
        $give = require app_path('Modules/Labour/Database/Migrations/2027_01_24_103100_give_the_keys_of_worker_advances.php');
        $give->down();
        $keep->down();
        $this->assertSame([[], 60000], [$keys(), (int) DB::table('labour_wage_payments')->value('amount_paisa')]);
        $keep->up();
        $give->up();
        $give->up();
        $this->assertSame(['agri.labor.advance.create'], $keys());
    }

    public function test_who_may_do_what(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '1000', '2026-12-19');
        $this->work($kalam, '2026-12-22');
        $voucher = Voucher::query()->sole();
        $reason = ['reason' => 'ভুল করে লেখা হয়েছিল'];

        $this->actAs('data_entry');
        $this->get(route('panel.wage_advances.index'))->assertOk()->assertSee(route('panel.wage_advances.create'))->assertDontSee(route('panel.wage_advances.csv'));
        $this->give($kalam, '10', '2026-12-25', ['owed_seen' => $kalam->party_id.':60000'])->assertSessionHasNoErrors();
        $this->post(route('panel.wage_advances.reverse', $voucher), $reason)->assertForbidden();
        $this->get(route('panel.wage_advances.csv'))->assertForbidden();

        $this->actAs('viewer');
        $this->get(route('panel.wage_advances.index'))->assertOk()->assertDontSee(route('panel.wage_advances.create'));
        $this->get(route('panel.wage_advances.show', $voucher))->assertOk()->assertDontSee(route('panel.wage_advances.reverse', $voucher));
        $this->get(route('panel.wage_advances.create'))->assertForbidden();
        $this->post(route('panel.wage_advances.store'), [])->assertForbidden();
        $this->get(route('panel.wage_advances.settle', $kalam))->assertForbidden();

        // Another farm sees none of it.
        $this->signInOwner('farm');
        $this->get(route('panel.wage_advances.show', $voucher))->assertNotFound();
        $this->get(route('panel.wage_advances.settle', $kalam))->assertNotFound();
        $this->post(route('panel.wage_advances.store'), ['party_id' => $kalam->party_id, 'amount' => '10', 'day' => '2026-12-25'])->assertSessionHasErrors('party_id');
    }

    public function test_the_pages_in_english_have_all_their_words(): void
    {
        $kalam = $this->worker('Kalam');
        $this->give($kalam, '1000', '2026-09-19');
        $this->work($kalam, '2026-12-02');
        $this->pay($kalam, '100', ['deduct_advance' => '100']);
        $this->owner->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');

        foreach ([route('panel.wage_advances.index'), route('panel.wage_advances.create', ['worker' => $kalam->party_id]), route('panel.wage_advances.back', ['worker' => $kalam->party_id]), route('panel.wage_advances.settle', $kalam), route('panel.wage_advances.show', Voucher::query()->where('voucher_type', 'wage_advance')->sole()),
            route('panel.wage_payments.create', ['worker' => $kalam->party_id]), route('panel.wage_payments.show', WagePayment::query()->sole()), route('panel.wage_payments.index'), route('panel.workers.show', $kalam), route('panel.workers.index'), route('panel.wage_advances.paper')] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(wage_advances|wage_payments|workers|attendance|vouchers|ui)\.[a-z_]+/', preg_replace('/(href|src|action|id|name|for|aria-[a-z]+)="[^"]*"/', '', $html), $url);
        }
    }

    // ------------------------------------------------------------------ helpers

    private function actAs(string $role): void
    {
        $this->signInStaff($this->business, $role);
    }

    /** A contractor (M45) reads the same payments: what came off the advance is not shown as nothing. */
    public function test_a_set_off_payment_reads_right_on_the_contractors_page_too(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '1000', '2026-12-19');
        $this->work($kalam, '2026-12-22');
        WageMoney::settle($kalam, 60000, '2026-12-25', (string) Str::uuid());
        $this->partsOn($this->business, 'M45');

        $this->get(route('panel.con_labour.worker', $kalam))->assertOk()->assertSee('এর মধ্যে অগ্রিম থেকে ৳৬০০.০০');
        $this->assertStringNotContainsString(' · </span>', (string) preg_replace('~\s+~u', ' ', (string) $this->get(route('panel.wage_payments.index'))->assertOk()->getContent()));
    }

    private function worker(string $name, string $rate = '600', ?string $mobile = null): Worker
    {
        $party = Party::query()->create(['name' => $name, 'mobile' => $mobile, 'village' => 'কলমা']);
        $party->roles()->create(['role_key' => 'worker']);
        $worker = new Worker;
        $worker->forceFill(['business_id' => $this->business->id, 'party_id' => $party->id, 'daily_rate_paisa' => $rate === '' ? null : (int) $rate * 100])->save();

        return $worker->setRelation('party', $party);
    }

    private function work(Worker $worker, string $day, string $wage = '600'): Attendance
    {
        $row = new Attendance;
        $row->forceFill(['business_id' => $this->business->id, 'party_id' => $worker->party_id, 'worked_on' => $day, 'pay_basis' => 'contract', 'day_portion' => 'full', 'headcount' => 1, 'qty' => 1, 'amount_paisa' => (int) $wage * 100, 'created_by' => $this->owner->id]);

        return DB::transaction(fn () => WagePosting::create($row));
    }

    private function give(Worker $worker, string $amount, string $day, array $more = [])
    {
        return $this->from(route('panel.wage_advances.create'))->post(route('panel.wage_advances.store'), $more + ['party_id' => $worker->party_id, 'amount' => $amount, 'day' => $day, 'account_id' => $this->account('1010'), 'key' => (string) Str::uuid()]);
    }

    private function backs(Worker $worker, string $amount, string $day = '2026-12-25')
    {
        return $this->from(route('panel.wage_advances.back'))->post(route('panel.wage_advances.back.store'), ['party_id' => $worker->party_id, 'amount' => $amount, 'day' => $day, 'account_id' => $this->account('1010'), 'key' => (string) Str::uuid()]);
    }

    private function pay(Worker $worker, string $amount, array $more = [])
    {
        return $this->from(route('panel.wage_payments.create'))->post(route('panel.wage_payments.store'), $more + ['party_id' => $worker->party_id, 'amount' => $amount, 'paid_on' => Carbon::now('Asia/Dhaka')->toDateString(), 'account_id' => $this->account('1010'), 'key' => (string) Str::uuid()]);
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    private function net(string $code, ?Worker $worker = null): int
    {
        return (int) JournalLine::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('account_id', $this->account($code))->when($worker, fn ($q) => $q->where('party_id', $worker->party_id))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }

    /** Every entry has as much on the one side as on the other. */
    private function balanced(): void
    {
        $this->assertSame(0, DB::table('ledger_lines')->groupBy('entry_id')->havingRaw('sum(debit) <> sum(credit)')->select('entry_id')->get()->count());
    }
}
