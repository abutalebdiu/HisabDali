<?php

namespace App\Modules\Labour\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\JournalLine;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\WageBook;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M07.01 workers and M07.02 attendance and wages: a worker is a party with
 * the worker role, a day sheet posts Dr 5140 / Cr 2020 per worker, a
 * paid-now row and a wage payment post Dr 2020 / Cr cash, more than is
 * owed is refused, a worker with a balance is not archived, a cancel
 * reverses the bill. Written by hand, not run yet (no vendor/ in the build
 * box). Needs the agri.labor permission rows (SHARED CHANGES) in place.
 */
class LabourTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->business = $this->signInOwner('farm')['business'];
        BusinessModule::query()->updateOrCreate(
            ['business_id' => $this->business->getKey(), 'module' => 'M07'],
            ['enabled' => true],
        );
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')
            ->where('business_id', $this->business->getKey())->where('code', $code)->value('id');
    }

    /** Debit minus credit on an account, for one party when given. */
    private function net(string $code, ?string $partyId = null): int
    {
        $query = JournalLine::withoutGlobalScope('business')
            ->where('business_id', $this->business->getKey())
            ->where('account_id', $this->account($code));

        if ($partyId) {
            $query->where('party_id', $partyId);
        }

        return (int) (clone $query)->sum('debit') - (int) $query->sum('credit');
    }

    private function addWorker(string $name, string $mobile, string $rate = '৬০০'): Worker
    {
        $this->post(route('panel.workers.store'), [
            'name' => $name,
            'mobile' => $mobile,
            'village' => 'কলমা',
            'daily_rate' => $rate,
            'skill' => 'general',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return Worker::withoutGlobalScope('business')->whereHas('party', fn ($q) => $q->where('name', $name))->with('party')->firstOrFail();
    }

    private function yesterday(): string
    {
        return Carbon::now('Asia/Dhaka')->subDay()->toDateString();
    }

    private function sheet(array $rows, array $header = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('panel.attendance.store'), [
            'worked_on' => $this->yesterday(),
            'work' => 'ধান রোপণ',
            'paid_account_id' => $this->account('1010'),
            'confirm' => '1',
            ...$header,
            'rows' => $rows,
        ]);
    }

    public function test_adding_a_worker_makes_a_party_with_the_worker_role_and_rate(): void
    {
        $worker = $this->addWorker('জলিল মিয়া', '০১৯১১০০০৪০১');

        $this->assertSame(60000, (int) $worker->daily_rate_paisa);
        $this->assertSame('+8801911000401', $worker->party->mobile);
        $this->assertTrue($worker->party->roles()->where('role_key', 'worker')->exists());
        $this->get(route('panel.workers.show', $worker))->assertOk()->assertSee('জলিল মিয়া');
        $this->get(route('panel.workers.index'))->assertOk()->assertSee('জলিল মিয়া');
    }

    public function test_the_day_sheet_posts_wages_against_wages_payable_per_worker(): void
    {
        $jalil = $this->addWorker('জলিল মিয়া', '01911000401');
        $amena = $this->addWorker('আমেনা বেগম', '01911000403');

        $this->sheet([
            ['party_id' => $jalil->party_id, 'mark' => 'full', 'rate' => '600'],
            ['party_id' => $amena->party_id, 'mark' => 'half', 'rate' => '৬০০'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $rows = Attendance::withoutGlobalScope('business')->orderBy('amount_paisa', 'desc')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(60000, (int) $rows[0]->amount_paisa);
        $this->assertSame(30000, (int) $rows[1]->amount_paisa); // half day of ৳600 is ৳300
        $this->assertSame('0.500', (string) $rows[1]->qty);

        $this->assertSame(90000, $this->net('5140'));
        $this->assertSame(-60000, $this->net('2020', $jalil->party_id));
        $this->assertSame(-30000, $this->net('2020', $amena->party_id));
        $this->assertSame(30000, WageBook::owedTo($this->business->getKey(), $amena->party_id));
    }

    public function test_a_contract_row_posts_its_agreed_amount_and_needs_one(): void
    {
        $kalam = $this->addWorker('কালাম শেখ', '01911000402');

        $this->sheet([['party_id' => $kalam->party_id, 'mark' => 'contract', 'amount' => '']])
            ->assertSessionHasErrors('rows.0.amount');

        $this->sheet([['party_id' => $kalam->party_id, 'mark' => 'contract', 'amount' => '১,৫০০']])
            ->assertSessionHasNoErrors();

        $row = Attendance::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame('contract', $row->pay_basis);
        $this->assertSame(150000, (int) $row->amount_paisa);
        $this->assertSame(-150000, $this->net('2020', $kalam->party_id));
    }

    public function test_paid_now_posts_a_payment_and_leaves_nothing_owed(): void
    {
        $kalam = $this->addWorker('কালাম শেখ', '01911000402');

        $this->sheet([['party_id' => $kalam->party_id, 'mark' => 'full', 'rate' => '600', 'paid_now' => '1']])
            ->assertSessionHasNoErrors();

        $payment = WagePayment::withoutGlobalScope('business')->firstOrFail();
        $this->assertSame(60000, (int) $payment->amount_paisa);
        $this->assertNotNull($payment->attendance_id);
        $this->assertSame(0, $this->net('2020', $kalam->party_id));
        $this->assertSame(-60000, $this->net('1010'));
    }

    public function test_paying_more_than_is_owed_is_refused(): void
    {
        $jalil = $this->addWorker('জলিল মিয়া', '01911000401');
        $this->sheet([['party_id' => $jalil->party_id, 'mark' => 'full', 'rate' => '600']])->assertSessionHasNoErrors();

        $pay = fn (string $amount) => $this->post(route('panel.wage_payments.store'), [
            'party_id' => $jalil->party_id,
            'paid_on' => $this->yesterday(),
            'amount' => $amount,
            'account_id' => $this->account('1010'),
        ]);

        $pay('700')->assertSessionHasErrors('amount');
        $this->assertSame(0, WagePayment::withoutGlobalScope('business')->count());

        $pay('৪০০')->assertSessionHasNoErrors()->assertRedirect(route('panel.workers.show', $jalil));
        $this->assertSame(20000, WageBook::owedTo($this->business->getKey(), $jalil->party_id));
    }

    public function test_a_worker_who_is_owed_is_not_archived(): void
    {
        $jalil = $this->addWorker('জলিল মিয়া', '01911000401');
        $this->sheet([['party_id' => $jalil->party_id, 'mark' => 'full', 'rate' => '600']])->assertSessionHasNoErrors();

        $this->post(route('panel.workers.archive', $jalil))->assertSessionHas('error');
        $this->assertNull($jalil->fresh()->archived_at);
    }

    public function test_cancelling_a_row_reverses_its_bill(): void
    {
        $jalil = $this->addWorker('জলিল মিয়া', '01911000401');
        $this->sheet([['party_id' => $jalil->party_id, 'mark' => 'full', 'rate' => '600']])->assertSessionHasNoErrors();
        $row = Attendance::withoutGlobalScope('business')->firstOrFail();

        $this->post(route('panel.attendance.cancel', $row), ['reason' => 'ভুল দিনে লেখা হয়েছিল'])
            ->assertSessionHasNoErrors();

        $this->assertSame(Attendance::CANCELLED, $row->fresh()->status);
        $this->assertSame(0, $this->net('5140'));
        $this->assertSame(0, WageBook::owedTo($this->business->getKey(), $jalil->party_id));

        $this->post(route('panel.workers.archive', $jalil))->assertRedirect(route('panel.workers.index'));
        $this->assertNotNull($jalil->fresh()->archived_at);
    }

    public function test_the_wage_register_lists_the_period(): void
    {
        $jalil = $this->addWorker('জলিল মিয়া', '01911000401');
        $this->sheet([['party_id' => $jalil->party_id, 'mark' => 'full', 'rate' => '600']])->assertSessionHasNoErrors();

        $this->get(route('panel.wage_register.index', ['from' => $this->yesterday(), 'to' => $this->yesterday()]))
            ->assertOk()
            ->assertSee('জলিল মিয়া');
    }

    public function test_the_screens_are_closed_when_the_module_is_off(): void
    {
        BusinessModule::query()->where('business_id', $this->business->getKey())->where('module', 'M07')->update(['enabled' => false]);

        $this->get(route('panel.workers.index'))->assertRedirect(route('panel.home'));
        $this->get(route('panel.machines.index'))->assertRedirect(route('panel.home'));
    }
}
