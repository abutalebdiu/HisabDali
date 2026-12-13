<?php

namespace App\Modules\IncomeExpense\Tests;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\JournalLine;
use App\Models\Operation;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M13.03 Expense and income through the screens (SRS R1 Part 4b
 * AC-M13.03-01 to -05). Written by hand in batch 4; not run yet (no
 * vendor/ in the build box). Needs the batch's new permission keys
 * (core.ledger.income.*, core.ledger.expense.reverse) merged into
 * Permissions::rows().
 */
class IncomeExpenseTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed(UnitSeeder::class);
        $this->business = $this->signInOwner('farm')['business'];
    }

    private function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('code', $code)->value('id');
    }

    private function net(string $code, array $where = []): int
    {
        $q = JournalLine::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('account_id', $this->account($code));
        foreach ($where as $column => $value) {
            $q->where($column, $value);
        }

        return (int) (clone $q)->sum('debit') - (int) $q->sum('credit');
    }

    private function party(string $name): Party
    {
        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $this->business->getKey()])->save();

        return $party;
    }

    private function asset(string $type, string $code): Asset
    {
        $asset = new Asset;
        $asset->forceFill(['business_id' => $this->business->getKey(), 'asset_type' => $type, 'code' => $code, 'name' => $code])->save();

        return $asset;
    }

    private function cycle(?Asset $plot, string $status = 'active'): Operation
    {
        $op = new Operation;
        $op->forceFill([
            'business_id' => $this->business->getKey(), 'operation_type' => 'crop_cycle', 'code' => 'CC-'.random_int(1000, 9999),
            'title' => 'আলু ২০২৬', 'status' => $status, 'starts_on' => Carbon::now('Asia/Dhaka')->subDays(20)->toDateString(),
            'asset_id' => $plot?->getKey(),
        ])->save();

        return $op;
    }

    private function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    public function test_an_expense_with_a_part_payment_posts_the_due_to_payable_with_the_party_and_the_cost_to_the_cycle_plot(): void
    {
        $majid = $this->party('মজিদ');
        $plot = $this->asset('land', 'PL-001');
        $cycle = $this->cycle($plot);

        $this->post(route('panel.expenses.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('5130'), 'amount' => '১৫০০', 'description' => 'সেচের পানি']],
            'operation_id' => $cycle->getKey(),
            'party_id' => $majid->getKey(),
            'payments' => [['account_id' => $this->account('1010'), 'amount' => '500']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $voucher = Voucher::withoutGlobalScope('business')->where('voucher_type', 'expense')->firstOrFail();
        $this->assertStringStartsWith('EX-', $voucher->number);
        $this->assertSame(150000, (int) $voucher->total_paisa);
        $this->assertSame(50000, (int) $voucher->paid_paisa);
        $this->assertSame(150000, $this->net('5130', ['operation_id' => $cycle->getKey(), 'asset_id' => $plot->getKey()]));
        $this->assertSame(-50000, $this->net('1010'));
        $this->assertSame(-100000, $this->net('2010', ['party_id' => $majid->getKey()]));
        // FR-M13.03-04: the party gets the supplier role.
        $this->assertTrue($majid->roles()->where('role_key', 'supplier')->exists());
        $this->get(route('panel.expenses.show', $voucher))->assertOk()->assertSee($voucher->number);
        $this->get(route('panel.expenses.index'))->assertOk()->assertSee($voucher->number);
    }

    public function test_paid_in_full_takes_the_total_from_the_chosen_account_and_needs_no_party(): void
    {
        $this->post(route('panel.expenses.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [
                ['account_id' => $this->account('5180'), 'amount' => '550'],
                ['account_id' => $this->account('5220'), 'amount' => '10'],
                ['account_id' => '', 'amount' => ''],
            ],
            'paid_in_full' => '1',
            'full_account_id' => $this->account('1010'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(-56000, $this->net('1010'));
        $this->assertSame(55000, $this->net('5180'));
        $this->assertSame(0, $this->net('2010'));
    }

    public function test_a_due_without_a_party_is_refused_and_nothing_is_saved(): void
    {
        $this->post(route('panel.expenses.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('5130'), 'amount' => '1500']],
            'payments' => [['account_id' => $this->account('1010'), 'amount' => '500']],
        ])->assertSessionHasErrors('party_id');

        $this->assertSame(0, Voucher::withoutGlobalScope('business')->count());
    }

    public function test_more_paid_than_the_total_and_server_computed_fields_are_refused(): void
    {
        $base = [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('5130'), 'amount' => '100']],
        ];

        $this->post(route('panel.expenses.store'), $base + ['payments' => [['account_id' => $this->account('1010'), 'amount' => '150']]])
            ->assertSessionHasErrors('payments');
        $this->post(route('panel.expenses.store'), $base + ['paid_in_full' => '1', 'full_account_id' => $this->account('1010'), 'total' => '100'])
            ->assertSessionHasErrors('total');

        $this->assertSame(0, Voucher::withoutGlobalScope('business')->count());
    }

    public function test_an_income_category_is_not_offered_on_an_expense(): void
    {
        $this->post(route('panel.expenses.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('4090'), 'amount' => '100']],
            'paid_in_full' => '1',
            'full_account_id' => $this->account('1010'),
        ])->assertSessionHasErrors('lines.0.account_id');
    }

    public function test_with_a_cycle_only_a_machine_may_be_the_asset(): void
    {
        $plot = $this->asset('land', 'PL-002');
        $cycle = $this->cycle($plot);

        $this->post(route('panel.expenses.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('5180'), 'amount' => '550']],
            'operation_id' => $cycle->getKey(),
            'asset_id' => $plot->getKey(),
            'paid_in_full' => '1',
            'full_account_id' => $this->account('1010'),
        ])->assertSessionHas('error', __('income_expense.asset_from_cycle'));

        $tiller = $this->asset('machine', 'MC-001');
        $this->post(route('panel.expenses.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('5180'), 'amount' => '550']],
            'operation_id' => $cycle->getKey(),
            'asset_id' => $tiller->getKey(),
            'paid_in_full' => '1',
            'full_account_id' => $this->account('1010'),
        ])->assertSessionHasNoErrors();

        $this->assertSame(55000, $this->net('5180', ['operation_id' => $cycle->getKey(), 'asset_id' => $tiller->getKey()]));
    }

    public function test_a_closed_cycle_is_refused_online(): void
    {
        $cycle = $this->cycle(null, 'completed');

        $this->post(route('panel.expenses.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('5130'), 'amount' => '100']],
            'operation_id' => $cycle->getKey(),
            'paid_in_full' => '1',
            'full_account_id' => $this->account('1010'),
        ])->assertSessionHas('error');

        $this->assertSame(0, Voucher::withoutGlobalScope('business')->count());
    }

    public function test_an_income_on_credit_posts_receivable_and_gives_the_customer_role(): void
    {
        $matin = $this->party('মতিন');

        $this->post(route('panel.incomes.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('4090'), 'amount' => '400', 'description' => 'ঘাস বিক্রি']],
            'party_id' => $matin->getKey(),
            'payments' => [],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $voucher = Voucher::withoutGlobalScope('business')->where('voucher_type', 'income')->firstOrFail();
        $this->assertStringStartsWith('IN-', $voucher->number);
        $this->assertSame(40000, $this->net('1100', ['party_id' => $matin->getKey()]));
        $this->assertSame(-40000, $this->net('4090'));
        $this->assertTrue($matin->roles()->where('role_key', 'customer')->exists());
        $this->get(route('panel.incomes.show', $voucher))->assertOk();
        // An income is not found on the expense pages.
        $this->get(route('panel.expenses.show', $voucher))->assertNotFound();
    }

    public function test_reversing_needs_a_reason_and_puts_the_books_back(): void
    {
        $this->post(route('panel.expenses.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('5130'), 'amount' => '300']],
            'paid_in_full' => '1',
            'full_account_id' => $this->account('1010'),
        ])->assertSessionHasNoErrors();
        $voucher = Voucher::withoutGlobalScope('business')->firstOrFail();

        $this->post(route('panel.expenses.reverse', $voucher), ['reason' => 'ছোট'])->assertSessionHasErrors('reason');
        $this->post(route('panel.expenses.reverse', $voucher), ['reason' => 'ভুল করে দুবার লেখা হয়েছিল'])->assertSessionHasNoErrors();

        $this->assertSame('reversed', $voucher->fresh()->status);
        $this->assertSame(0, $this->net('1010'));
        $this->assertSame(0, $this->net('5130'));
    }

    public function test_the_list_filters_by_category_and_totals_the_filter(): void
    {
        foreach ([['5130', '100'], ['5180', '250'], ['5180', '50']] as [$code, $amount]) {
            $this->post(route('panel.expenses.store'), [
                '_form' => '1',
                'voucher_date' => $this->today(),
                'lines' => [['account_id' => $this->account($code), 'amount' => $amount]],
                'paid_in_full' => '1',
                'full_account_id' => $this->account('1010'),
            ])->assertSessionHasNoErrors();
        }

        $this->get(route('panel.expenses.index', ['category' => $this->account('5180')]))
            ->assertOk()
            ->assertViewHas('totals', fn ($t) => $t['total'] === 30000 && $t['count'] === 2);
    }

    public function test_a_data_entry_user_may_record_but_not_reverse(): void
    {
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.expenses.create'))->assertOk();
        $this->post(route('panel.expenses.store'), [
            '_form' => '1',
            'voucher_date' => $this->today(),
            'lines' => [['account_id' => $this->account('5130'), 'amount' => '100']],
            'paid_in_full' => '1',
            'full_account_id' => $this->account('1010'),
        ])->assertSessionHasNoErrors();

        $voucher = Voucher::withoutGlobalScope('business')->firstOrFail();
        $this->post(route('panel.expenses.reverse', $voucher), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertForbidden();
    }
}
