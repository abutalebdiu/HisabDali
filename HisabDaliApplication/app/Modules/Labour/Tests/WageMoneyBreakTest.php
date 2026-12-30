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
use App\Modules\Labour\Support\WageDues;
use App\Modules\Labour\Support\WageMoney;
use App\Modules\Labour\Support\WagePosting;
use App\Modules\Parties\Models\Party;
use App\Modules\StaffMoney\Support\Advances;
use App\Modules\Vouchers\Support\Vouchers;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M07.03 Money of workers when things happen in another order than planned. Added by hand (batch 50, review). */
class WageMoneyBreakTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private User $owner;

    private const WHY = ['reason' => 'ভুল করে লেখা হয়েছিল'];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-25 10:00', 'Asia/Dhaka'));
        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        ['business' => $this->business, 'user' => $this->owner] = $this->signInOwner('farm');
        BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M07'], ['enabled' => true]);
    }

    public function test_a_day_before_the_advance_is_said_on_the_pay_form(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '1000', '2026-12-19');
        $this->work($kalam, '2026-12-10');
        $this->followingRedirects()->pay($kalam, '0', ['deduct_advance' => '500', 'paid_on' => '2026-12-12'])->assertOk()->assertSee('১২-১২-২০২৬ তারিখে কালাম-এর কাছে অগ্রিম ছিল ৳০.০০');
    }

    public function test_a_worker_who_left_with_an_advance_out_can_still_bring_it_back(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '600', '2026-12-19');
        $this->work($kalam, '2026-12-22');
        $this->pay($kalam, '0', ['deduct_advance' => '600'])->assertSessionHasNoErrors();
        $this->post(route('panel.workers.archive', $kalam))->assertSessionHas('success');
        $this->post(route('panel.wage_payments.reverse', WagePayment::query()->sole()), self::WHY)->assertSessionHas('success');
        $this->get(route('panel.wage_advances.index', ['state' => 'left']))->assertOk()->assertSee('কালাম')->assertSee(e(route('panel.wage_advances.back', ['worker' => $kalam->party_id])), false);
        $this->get(route('panel.wage_advances.back', ['worker' => $kalam->party_id]))->assertOk()->assertSee('কালাম');
        $this->get(route('panel.wage_payments.create', ['worker' => $kalam->party_id]))->assertOk()->assertSee('কালাম');
    }

    public function test_every_order_of_taking_back_ends_at_nothing(): void
    {
        $kalam = $this->worker('কালাম');
        $row = $this->work($kalam, '2026-12-20');
        $this->give($kalam, '500', '2026-12-19', ['owed_seen' => $kalam->party_id.':60000'])->assertSessionHasNoErrors();
        $this->pay($kalam, '100', ['deduct_advance' => '500'])->assertSessionHasNoErrors();
        $this->pay($kalam, '300')->assertSessionHasErrors();
        $this->pay($kalam, '300', session('wage_ask'))->assertSessionHasNoErrors();
        $this->assertSame([0, 30000, -90000], [$this->net('2020', $kalam), $this->net('1110', $kalam), $this->net('1010')]);

        // The work was a mistake after it was paid.
        DB::transaction(fn () => WagePosting::cancel($row, 'ভুল করে লেখা হয়েছিল'));
        $this->assertSame([60000, 30000, 0], [$this->net('2020', $kalam), $this->net('1110', $kalam), $this->net('5140')]);
        $r = WageDues::rows((string) $this->business->id, '2026-12-01', '2026-12-25')->sole();
        $this->assertSame([0, 90000, -90000], [$r['owed'], $r['advance'], $r['net']]);
        $this->get(route('panel.workers.show', $kalam))->assertOk();
        $this->get(route('panel.wage_advances.index'))->assertOk();
        $this->get(route('panel.wage_payments.create', ['worker' => $kalam->party_id]))->assertOk();

        [$old, $new] = Voucher::query()->where('voucher_type', 'wage_advance')->orderBy('voucher_date')->get()->all();
        $this->post(route('panel.vouchers.reverse', $old), self::WHY)->assertSessionHasErrors('reason');
        $this->post(route('panel.vouchers.reverse', $new), self::WHY)->assertSessionHasNoErrors();
        $this->post(route('panel.vouchers.reverse', $old), self::WHY);
        $this->assertTrue($old->fresh()->isPosted());
        $this->post(route('panel.vouchers.reverse', Voucher::query()->where('voucher_type', 'wage_payment')->sole()), self::WHY)->assertSessionHasNoErrors();
        $this->post(route('panel.vouchers.reverse', $old), self::WHY)->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0, 0], [$this->net('2020', $kalam), $this->net('1110', $kalam), $this->net('1010'), $this->net('5140')]);
        $this->assertSame(0, WageDues::rows((string) $this->business->id, '2026-12-01', '2026-12-25')->count());
        $this->post(route('panel.workers.archive', $kalam))->assertSessionHas('success');
    }

    public function test_closed_days_and_big_sums(): void
    {
        $kalam = $this->worker('কালাম', '');
        $this->work($kalam, '2026-12-10');
        $this->business->forceFill(['lock_date' => '2026-12-15'])->save();
        $this->pay($kalam, '700', ['paid_on' => '2026-12-12'])->assertSessionHasErrors('amount');
        $this->pay($kalam, '700', session('wage_ask') + ['paid_on' => '2026-12-12'])->assertSessionHas('error');
        $this->give($kalam, '10', '2026-12-12', ['owed_seen' => $kalam->party_id.':60000'])->assertSessionHas('error');
        $this->assertSame([0, 0], [Voucher::query()->count(), WagePayment::query()->count()]);
        $this->give($kalam, '10', '2026-12-26')->assertSessionHasErrors('day');

        $this->give($kalam, '৯৯৯,৯৯৯,৯৯৯,৯৯৯.৯৯', '2026-12-20', ['owed_seen' => $kalam->party_id.':60000'])->assertSessionHasNoErrors();
        $this->assertSame(99999999999999, $this->net('1110', $kalam));
        $this->give($kalam, '0.01', '2026-12-20', ['owed_seen' => $kalam->party_id.':60000'])->assertSessionHasNoErrors();
        $this->backs($kalam, '999999999999.99')->assertSessionHasNoErrors();
        $this->backs($kalam, '০.০২')->assertSessionHasErrors('amount');
        $this->backs($kalam, '০.০১')->assertSessionHasNoErrors();
        $this->assertSame(0, $this->net('1110', $kalam));
        $this->pay($kalam, '-5', ['deduct_advance' => '5'])->assertSessionHasErrors();
        $this->pay($kalam, '5', ['deduct_advance' => '-5'])->assertSessionHasErrors();
        $this->get(route('panel.wage_advances.index'))->assertOk();
    }

    public function test_what_the_phone_gets(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '500', '2026-12-19');
        $this->work($kalam, '2026-12-20');
        $this->pay($kalam, '0', ['deduct_advance' => '500', 'account_id' => ''])->assertSessionHasNoErrors();
        $this->travel(10)->seconds();
        \App\Modules\Sync\Support\SyncEntities::flush();
        \App\Modules\Sync\Support\SyncGate::flush();
        $json = $this->getJson(route('panel.api_sync_pull'))->assertOk()->json('changes');
        $this->assertSame([[0, 50000, null]], array_map(fn (array $row) => [$row['amount_paisa'], $row['deduct_paisa'], $row['account_id']], $json['wage_payment']));
        $this->assertEqualsCanonicalizing(['wage_advance', 'wage_payment'], array_column($json['voucher'], 'voucher_type'));
        $this->assertSame($json['wage_payment'][0]['voucher_id'], collect($json['voucher'])->firstWhere('voucher_type', 'wage_payment')['id']);
        $this->get(route('panel.dues.index'))->assertOk();
    }

    public function test_pages_of_the_books(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '500', '2026-12-19');
        $this->work($kalam, '2026-12-20');
        $this->pay($kalam, '50', ['deduct_advance' => '500'])->assertSessionHasNoErrors();
        foreach (['cashbook.index', 'dues.index', 'vouchers.index', 'trial_balance.index', 'reports.account_statement', 'reports.crop_results', 'profit_loss.index', 'parties.index', 'audit_log.index'] as $name) {
            $this->get(route('panel.'.$name))->assertOk()->assertDontSee('agri.labor.wage');
        }
        foreach (Voucher::query()->get() as $v) {
            $this->get(route('panel.vouchers.show', $v))->assertOk();
        }
        $this->get(route('panel.parties.show', $kalam->party_id))->assertOk();
    }

    /** The browser's way back brings the form of before: what is typed into it for somebody else is not lost behind a "done". */
    public function test_a_form_that_comes_back_for_another_is_said_and_then_written(): void
    {
        [$kalam, $jalil] = [$this->worker('কালাম'), $this->worker('জলিল')];
        $key = ['key' => (string) Str::uuid()];
        $this->give($kalam, '500', '2026-12-19', $key)->assertSessionHasNoErrors();
        $this->give($jalil, '500', '2026-12-19', $key)->assertSessionHasErrors(['amount' => __('wage_advances.errors.form_used')]);
        $this->assertNull(session()->getOldInput('key'));
        $this->give($kalam, '300', '2026-12-19', $key)->assertSessionHasErrors('amount');
        $this->give($kalam, '500', '2026-12-19', $key)->assertSessionHasNoErrors();
        $this->work($kalam, '2026-12-20');
        $key = ['key' => (string) Str::uuid(), 'deduct_advance' => '100'];
        $this->pay($kalam, '200', $key)->assertSessionHasNoErrors();
        $this->pay($kalam, '200', $key)->assertSessionHasNoErrors();
        $this->pay($kalam, '250', $key)->assertSessionHasErrors('amount');
        $this->assertNull(session()->getOldInput('key'));
        $this->post(route('panel.wage_payments.reverse', WagePayment::query()->sole()), self::WHY)->assertSessionHas('success');
        $this->pay($kalam, '200', $key)->assertSessionHasErrors('amount');
        $this->assertSame([50000, 0, -60000], [$this->net('1110', $kalam), $this->net('1110', $jalil), $this->net('2020', $kalam)]);
    }

    /** The part "Labour" can be switched on for other kinds of business (M31.03). */
    public function test_other_kinds_of_business_that_have_the_part(): void
    {
        foreach (['retail', 'contractor', 'transport', 'restaurant'] as $type) {
            ['business' => $this->business, 'user' => $this->owner] = $this->signInOwner($type);
            $this->partsOn($this->business, 'M07');
            $kalam = $this->worker('কালাম');
            $codes = [];
            foreach (['index', 'create', 'back'] as $page) {
                $codes[] = $this->get(route('panel.wage_advances.'.$page))->status();
            }
            $this->give($kalam, '500', '2026-12-19')->assertSessionHasNoErrors();
            $this->assertSame([[200, 200, 200], 50000], [$codes, $this->net('1110', $kalam)], $type);
        }
    }

    /** While HR is off its page of advances is shut: what is out, and a new one, are the farm's; what has a plan there stays there. */
    public function test_hr_switched_on_and_off_in_between(): void
    {
        $kalam = $this->worker('কালাম');
        $this->give($kalam, '700', '2026-12-19')->assertSessionHasNoErrors();
        $hr = fn (bool $on) => BusinessModule::query()->updateOrCreate(['business_id' => $this->business->getKey(), 'module' => 'M79'], ['enabled' => $on]);
        $hr(true);
        $employee = new Employee;
        $employee->forceFill(['business_id' => $this->business->id, 'party_id' => $kalam->party_id, 'number' => 'E-0001', 'joined_on' => '2026-12-22', 'state' => 'working'])->save();
        $this->assertSame(0, WageMoney::outOf($kalam));

        $hr(false);
        $this->assertSame(70000, WageMoney::outOf($kalam));
        $this->give($kalam, '100', '2026-12-24')->assertSessionHasNoErrors();
        $this->backs($kalam, '300')->assertSessionHasNoErrors();

        $hr(true);
        $this->assertSame([0, 50000], [WageMoney::outOf($kalam), Advances::loose($employee)]);
        Advances::adopt($employee->load('business'), 50000, 10000, '2027-01', null, (string) $this->owner->id);
        $hr(false);
        $this->assertSame(0, WageMoney::outOf($kalam));
        $this->backs($kalam, '100')->assertSessionHasErrors('party_id');
        $this->assertSame(50000, $this->net('1110', $kalam));
    }

    // ------------------------------------------------------------------ helpers

    private function worker(string $name, string $rate = '600'): Worker
    {
        $party = Party::query()->create(['name' => $name, 'village' => 'কলমা']);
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
        return $this->from(route('panel.wage_payments.create'))->post(route('panel.wage_payments.store'), $more + ['party_id' => $worker->party_id, 'amount' => $amount, 'paid_on' => '2026-12-25', 'account_id' => $this->account('1010'), 'key' => (string) Str::uuid()]);
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('code', $code)->value('id');
    }

    private function net(string $code, ?Worker $worker = null): int
    {
        return (int) JournalLine::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('account_id', $this->account($code))->when($worker, fn ($q) => $q->where('party_id', $worker->party_id))->selectRaw('coalesce(sum(debit), 0) - coalesce(sum(credit), 0) as n')->value('n');
    }
}
