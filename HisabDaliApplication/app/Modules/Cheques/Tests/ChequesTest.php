<?php

namespace App\Modules\Cheques\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Cheques\Models\Cheque;
use App\Modules\Cheques\Support\ChequeReminders;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M13.15 Cheque register and PDC: Bangla digits, nothing posted before
 * clearing, clear posts a collection (received) or a supplier payment
 * (issued) into or out of the bank, bounce before / after clearing,
 * history, edit lock, duplicate number, the PDC list, the daily reminder
 * and the clear permission. Hand-written (batch 9); not run in the build
 * sandbox (no vendor/). The generated ChequeCrudTest was replaced by this
 * file (no delete route; money in paisa).
 */
class ChequesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private array $owner;

    private Account $bank;

    private Party $buyer;

    private Party $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->owner = $this->signInOwner('retail');
        $this->business = $this->owner['business'];
        BusinessBooks::setUp($this->business);
        $this->bank = MoneyAccounts::create($this->business, 'bank', 'সোনালী ব্যাংক চলতি', 'Sonali current', '0012345678', $this->owner['user']->id);
        $this->buyer = $this->party('নাসির পাইকার', 'customer');
        $this->supplier = $this->party('রহিম ট্রেডার্স', 'supplier');
    }

    private function party(string $name, string $role): Party
    {
        $party = new Party(['name' => $name]);
        $party->business_id = $this->business->id;
        $party->save();
        $party->roles()->create(['role_key' => $role]);

        return $party;
    }

    private function day(int $offset): string
    {
        return now('Asia/Dhaka')->addDays($offset)->toDateString();
    }

    private function form(array $over = []): array
    {
        return array_replace([
            'direction' => 'received',
            'party_id' => $this->buyer->id,
            'bank_name' => 'ডাচ-বাংলা ব্যাংক',
            'branch' => 'সাভার',
            'cheque_no' => '১২৩৪৫৬৭',
            'cheque_date' => $this->day(0),
            'entry_date' => $this->day(-2),
            'amount' => '২৫,০০০',
            'money_account_id' => $this->bank->id,
            'note' => '',
        ], $over);
    }

    private function make(array $over = []): Cheque
    {
        $this->post(route('panel.cheques.store'), $this->form($over))->assertSessionHasNoErrors()->assertRedirect();

        return Cheque::query()->latest('created_at')->latest('id')->firstOrFail();
    }

    /** Debit − credit on one account. */
    private function balance(string $accountId): int
    {
        $row = DB::table('ledger_lines')->where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();

        return (int) $row->d - (int) $row->c;
    }

    private function receivable(): int
    {
        return SalesBook::receivable((string) $this->business->id, (string) $this->buyer->id);
    }

    public function test_a_cheque_is_recorded_with_bangla_digits_and_posts_nothing(): void
    {
        $vouchers = Voucher::withoutGlobalScope('business')->count();
        $cheque = $this->make();

        $this->assertSame('1234567', $cheque->cheque_no);
        $this->assertSame(2500000, $cheque->amount_paisa);
        $this->assertSame('pending', $cheque->status);
        $this->assertNull($cheque->voucher_id);
        $this->assertSame($vouchers, Voucher::withoutGlobalScope('business')->count());
        $this->assertSame(0, $this->balance($this->bank->id));
        $this->assertDatabaseHas('cheque_events', ['cheque_id' => $cheque->id, 'action' => 'created', 'to_status' => 'pending']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'core.ledger.cheque.created']);
    }

    public function test_the_same_number_from_the_same_bank_is_refused(): void
    {
        $this->make();

        $this->post(route('panel.cheques.store'), $this->form(['cheque_no' => '1234567']))->assertSessionHasErrors('cheque_no');
        $this->post(route('panel.cheques.store'), $this->form(['cheque_no' => '1234567', 'bank_name' => 'ইসলামী ব্যাংক']))->assertSessionHasNoErrors();
    }

    public function test_an_issued_cheque_needs_our_bank_account_and_a_stale_cheque_is_refused(): void
    {
        $this->post(route('panel.cheques.store'), $this->form(['direction' => 'issued', 'party_id' => $this->supplier->id, 'money_account_id' => '']))
            ->assertSessionHasErrors('money_account_id');
        $this->post(route('panel.cheques.store'), $this->form(['cheque_date' => now('Asia/Dhaka')->subMonths(7)->toDateString()]))
            ->assertSessionHasErrors('cheque_date');
    }

    public function test_a_post_dated_cheque_cannot_clear_before_its_date(): void
    {
        $cheque = $this->make(['cheque_date' => $this->day(5)]);

        $this->post(route('panel.cheques.money_step', [$cheque, 'clear']), ['on_date' => $this->day(0), 'money_account_id' => $this->bank->id])
            ->assertSessionHasErrors('on_date');

        $this->assertSame('pending', $cheque->fresh()->status);
        $this->assertNull($cheque->fresh()->voucher_id);
    }

    public function test_a_received_cheque_posts_a_collection_into_the_bank_only_when_it_clears(): void
    {
        $cheque = $this->make();
        $dueBefore = $this->receivable();

        $this->post(route('panel.cheques.step', [$cheque, 'deposit']), ['on_date' => $this->day(0), 'money_account_id' => $this->bank->id])
            ->assertSessionHasNoErrors();
        $this->assertSame('deposited', $cheque->fresh()->status);
        $this->assertSame(0, $this->balance($this->bank->id));
        $this->assertSame($dueBefore, $this->receivable());

        $this->post(route('panel.cheques.money_step', [$cheque, 'clear']), ['on_date' => $this->day(0)])->assertSessionHasNoErrors();

        $cheque->refresh();
        $this->assertSame('cleared', $cheque->status);
        $voucher = Voucher::withoutGlobalScope('business')->findOrFail($cheque->voucher_id);
        $this->assertSame('collection', $voucher->voucher_type);
        $this->assertSame((string) $cheque->id, (string) data_get($voucher->meta, 'cheque_id'));
        $this->assertSame(2500000, $this->balance($this->bank->id));
        $this->assertSame($dueBefore - 2500000, $this->receivable());
    }

    public function test_a_bounce_before_clearing_leaves_the_due_and_posts_nothing(): void
    {
        $cheque = $this->make();
        $dueBefore = $this->receivable();

        $this->post(route('panel.cheques.money_step', [$cheque, 'bounce']), ['on_date' => $this->day(0), 'reason' => 'হিসাবে টাকা নেই'])
            ->assertSessionHasNoErrors();

        $cheque->refresh();
        $this->assertSame('bounced', $cheque->status);
        $this->assertSame(1, $cheque->bounce_count);
        $this->assertNull($cheque->voucher_id);
        $this->assertNull($cheque->reversal_voucher_id);
        $this->assertSame($dueBefore, $this->receivable());
        $this->assertSame(0, $this->balance($this->bank->id));

        // Present again, then return it to the party.
        $this->post(route('panel.cheques.step', [$cheque, 'deposit']), ['on_date' => $this->day(0)])->assertSessionHasNoErrors();
        $this->post(route('panel.cheques.money_step', [$cheque, 'bounce']), ['on_date' => $this->day(0), 'reason' => 'আবার ফেরত এসেছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.cheques.step', [$cheque, 'return']), ['on_date' => $this->day(0)])->assertSessionHasNoErrors();
        $this->assertSame('returned', $cheque->fresh()->status);
        $this->assertSame(2, $cheque->fresh()->bounce_count);
    }

    public function test_a_bounce_after_clearing_reverses_the_collection_and_the_due_comes_back(): void
    {
        $cheque = $this->make();
        $dueBefore = $this->receivable();
        $this->post(route('panel.cheques.money_step', [$cheque, 'clear']), ['on_date' => $this->day(0)])->assertSessionHasNoErrors();

        $this->post(route('panel.cheques.money_step', [$cheque, 'bounce']), ['on_date' => $this->day(0), 'reason' => 'স্বাক্ষর মেলেনি'])
            ->assertSessionHasNoErrors();

        $cheque->refresh();
        $this->assertSame('bounced', $cheque->status);
        $this->assertNotNull($cheque->reversal_voucher_id);
        $this->assertSame('reversed', Voucher::withoutGlobalScope('business')->find($cheque->voucher_id)->status);
        $this->assertSame(0, $this->balance($this->bank->id));
        $this->assertSame($dueBefore, $this->receivable());
    }

    public function test_an_issued_cheque_posts_a_supplier_payment_out_of_the_bank_when_it_clears(): void
    {
        $owedBefore = Suppliers::owed($this->business, $this->supplier->id);
        $cheque = $this->make(['direction' => 'issued', 'party_id' => $this->supplier->id, 'amount' => '10000']);

        $this->assertSame($owedBefore, Suppliers::owed($this->business, $this->supplier->id));

        $this->post(route('panel.cheques.money_step', [$cheque, 'clear']), ['on_date' => $this->day(0)])->assertSessionHasNoErrors();

        $cheque->refresh();
        $this->assertSame('supplier_payment', Voucher::withoutGlobalScope('business')->find($cheque->voucher_id)->voucher_type);
        $this->assertSame(-1000000, $this->balance($this->bank->id));
        $this->assertSame($owedBefore - 1000000, Suppliers::owed($this->business, $this->supplier->id));
    }

    public function test_edit_is_allowed_only_while_pending_and_a_cleared_cheque_cannot_be_cancelled(): void
    {
        $cheque = $this->make();
        $this->put(route('panel.cheques.update', $cheque), $this->form(['amount' => '30000']))->assertSessionHasNoErrors();
        $this->assertSame(3000000, $cheque->fresh()->amount_paisa);

        $this->post(route('panel.cheques.money_step', [$cheque, 'clear']), ['on_date' => $this->day(0)])->assertSessionHasNoErrors();
        $this->get(route('panel.cheques.edit', $cheque))->assertRedirect(route('panel.cheques.show', $cheque));
        $this->put(route('panel.cheques.update', $cheque), $this->form(['amount' => '1']))->assertSessionHasErrors();

        $this->post(route('panel.cheques.step', [$cheque, 'cancel']), ['on_date' => $this->day(0), 'reason' => 'ভুল করে লেখা'])->assertSessionHasErrors('on_date');
        $this->assertSame('cleared', $cheque->fresh()->status);
    }

    public function test_the_pdc_list_filters_and_totals(): void
    {
        $this->make(['cheque_no' => '1', 'cheque_date' => $this->day(2), 'amount' => '1000']);
        $this->make(['cheque_no' => '2', 'cheque_date' => $this->day(30), 'amount' => '2000']);
        $this->make(['cheque_no' => '3', 'cheque_date' => $this->day(-1), 'amount' => '4000']);
        $this->make(['cheque_no' => '4', 'direction' => 'issued', 'party_id' => $this->supplier->id, 'cheque_date' => $this->day(1), 'amount' => '500']);

        $this->get(route('panel.cheques.pdc', ['filter' => 'week']))->assertOk()
            ->assertViewHas('totals', fn ($t) => $t['received']['paisa'] === 100000 && $t['issued']['paisa'] === 50000);
        $this->get(route('panel.cheques.pdc', ['filter' => 'overdue']))->assertOk()
            ->assertViewHas('totals', fn ($t) => $t['received']['paisa'] === 400000 && $t['issued']['n'] === 0);
        $this->get(route('panel.cheques.pdc', ['filter' => 'open', 'direction' => 'received']))->assertOk()
            ->assertViewHas('totals', fn ($t) => $t['received']['n'] === 3);
    }

    public function test_the_daily_job_reminds_before_and_on_the_cheque_date_once(): void
    {
        $soon = $this->make(['cheque_no' => '11', 'cheque_date' => $this->day(3)]);
        $today = $this->make(['cheque_no' => '12', 'cheque_date' => $this->day(0)]);

        $counts = ChequeReminders::run($this->day(0));
        $this->assertSame(['before' => 1, 'due' => 1], $counts);
        $this->assertSame($this->day(3), $soon->fresh()->reminded_before_on->toDateString());
        $this->assertSame($this->day(0), $today->fresh()->reminded_due_on->toDateString());
        $this->assertDatabaseHas('notifications', ['type' => 'cheques.due_soon', 'subject_id' => $soon->id]);
        $this->assertDatabaseHas('notifications', ['type' => 'cheques.due_today', 'subject_id' => $today->id]);

        $this->assertSame(['before' => 0, 'due' => 0], ChequeReminders::run($this->day(0)));
    }

    public function test_a_viewer_cannot_clear_a_cheque(): void
    {
        $cheque = $this->make();
        $this->signInStaff($this->business, 'viewer');

        $this->get(route('panel.cheques.show', $cheque))->assertOk();
        $this->post(route('panel.cheques.money_step', [$cheque, 'clear']), ['on_date' => $this->day(0)])->assertForbidden();
        $this->assertSame('pending', $cheque->fresh()->status);
    }
}
