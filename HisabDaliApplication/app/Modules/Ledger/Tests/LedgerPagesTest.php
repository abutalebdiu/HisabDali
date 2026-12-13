<?php

namespace App\Modules\Ledger\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalEntry;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Posting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M13.01 panel pages: chart of accounts, own accounts, statement, journal,
 * trial balance and the owner's manual entry.
 * Written by hand in batch 2; not run yet (no vendor/ in the build box).
 */
class LedgerPagesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->business = $this->signInOwner('retail')['business'];
        BusinessBooks::setUp($this->business);
    }

    private function account(string $code): Account
    {
        return Account::query()->where('code', $code)->firstOrFail();
    }

    private function postEntry(string $id, array $lines): JournalEntry
    {
        return Posting::post($this->business, LedgerReport::today(), $lines, ['type' => 'test', 'id' => $id], memo: 'পরীক্ষা '.$id);
    }

    public function test_chart_lists_accounts_in_groups_with_balances(): void
    {
        $this->postEntry('open', ['1010' => ['debit' => 2000000], '3030' => ['credit' => 2000000]]);

        $this->get(route('panel.accounts.index'))
            ->assertOk()
            ->assertSee(__('ledger.groups.payment'))
            ->assertSee('নগদ টাকা')
            ->assertSee('২০,০০০');
    }

    public function test_a_business_without_books_can_set_them_up(): void
    {
        Account::query()->delete();

        $this->get(route('panel.accounts.index'))->assertOk()->assertSee(__('ledger.set_up_books'));
        $this->post(route('panel.accounts.set_up'))->assertRedirect(route('panel.accounts.index'));
        $this->assertTrue(Account::query()->where('code', '1010')->exists());
    }

    public function test_owner_adds_an_own_expense_heading_with_the_next_code(): void
    {
        $this->post(route('panel.accounts.store'), ['kind' => 'expense', 'name_bn' => 'পাহারাদার খরচ'])
            ->assertRedirect();

        $own = Account::query()->where('name_bn', 'পাহারাদার খরচ')->firstOrFail();
        $this->assertSame('5300', $own->code);
        $this->assertTrue($own->is_category);
        $this->assertNull($own->template_code);

        $this->post(route('panel.accounts.store'), ['kind' => 'bank', 'name_bn' => 'সোনালী ব্যাংক'])->assertRedirect();
        $this->assertSame('1021', Account::query()->where('name_bn', 'সোনালী ব্যাংক')->value('code'));
    }

    public function test_the_same_name_twice_is_refused(): void
    {
        $this->post(route('panel.accounts.store'), ['kind' => 'expense', 'name_bn' => 'পাহারাদার খরচ'])->assertRedirect();

        $this->from(route('panel.accounts.create'))
            ->post(route('panel.accounts.store'), ['kind' => 'expense', 'name_bn' => 'পাহারাদার খরচ'])
            ->assertSessionHasErrors('name_bn');
    }

    public function test_only_own_accounts_are_renamed(): void
    {
        $cash = $this->account('1010');

        $this->put(route('panel.accounts.update', $cash), ['name_bn' => 'ক্যাশ বাক্স'])
            ->assertSessionHas('error', __('ledger.system_locked'));
        $this->assertSame('নগদ টাকা', $cash->fresh()->name_bn);

        $this->post(route('panel.accounts.store'), ['kind' => 'cash', 'name_bn' => 'দোকানের ক্যাশ']);
        $own = Account::query()->where('code', '1011')->firstOrFail();

        $this->put(route('panel.accounts.update', $own), ['name_bn' => 'দোকানের ড্রয়ার'])->assertRedirect(route('panel.accounts.show', $own));
        $this->assertSame('দোকানের ড্রয়ার', $own->fresh()->name_bn);
    }

    public function test_a_money_account_is_archived_only_at_zero(): void
    {
        $this->post(route('panel.accounts.store'), ['kind' => 'bank', 'name_bn' => 'সোনালী ব্যাংক']);
        $bank = Account::query()->where('code', '1021')->firstOrFail();
        $this->postEntry('dep', [$bank->code => ['debit' => 100000], '1010' => ['credit' => 100000]]);

        $this->post(route('panel.accounts.archive', $bank))->assertSessionHas('error');
        $this->assertTrue($bank->fresh()->isActive());

        $this->postEntry('back', ['1010' => ['debit' => 100000], $bank->code => ['credit' => 100000]]);
        $this->post(route('panel.accounts.archive', $bank))->assertRedirect(route('panel.accounts.index'));
        $this->assertFalse($bank->fresh()->isActive());

        $this->post(route('panel.accounts.archive', $this->account('1010')))->assertSessionHas('error', __('ledger.system_locked'));
    }

    public function test_statement_shows_opening_lines_and_running_balance(): void
    {
        $this->postEntry('a', ['1010' => ['debit' => 500000], '4010' => ['credit' => 500000]]);
        $this->postEntry('b', ['5100' => ['debit' => 120000], '1010' => ['credit' => 120000]]);

        $this->get(route('panel.accounts.show', $this->account('1010')))
            ->assertOk()
            ->assertSee(__('ledger.statement.title'))
            ->assertSee('পরীক্ষা b')
            ->assertSee('৩,৮০০');
    }

    public function test_trial_balance_balances(): void
    {
        // AC-M13.01-01 style: opening cash 20,000 and a cash sale of 5,500.
        $this->postEntry('open', ['1010' => ['debit' => 2000000], '3030' => ['credit' => 2000000]]);
        $this->postEntry('sale', ['1010' => ['debit' => 550000], '4010' => ['credit' => 550000]]);

        $trial = LedgerReport::trialBalance($this->business, LedgerReport::today());
        $this->assertTrue($trial['balanced']);
        $this->assertSame(2550000, $trial['total_debit']);
        $this->assertSame(2550000, $trial['total_credit']);

        $this->get(route('panel.trial_balance.index'))
            ->assertOk()
            ->assertSee('২৫,৫০০')
            ->assertSee(__('ledger.trial.badge_ok'));
    }

    public function test_journal_list_and_entry_detail(): void
    {
        $entry = $this->postEntry('a', ['1010' => ['debit' => 500000], '4010' => ['credit' => 500000]]);

        $this->get(route('panel.journal.index'))->assertOk()->assertSee('পরীক্ষা a');
        $this->get(route('panel.journal.show', $entry))->assertOk()->assertSee('নগদ টাকা')->assertSee('পণ্য বিক্রি');
    }

    public function test_owner_posts_a_balanced_manual_entry_once(): void
    {
        $form = [
            'token' => (string) Str::uuid(),
            'entry_date' => LedgerReport::today(),
            'memo' => 'শুরুর ক্যাশ',
            'lines' => [
                ['account_id' => $this->account('1010')->id, 'debit' => '১০০০০', 'credit' => ''],
                ['account_id' => $this->account('3030')->id, 'debit' => '', 'credit' => '10000'],
                ['account_id' => '', 'debit' => '', 'credit' => ''],
            ],
        ];

        $this->post(route('panel.journal.store'), $form)->assertRedirect();
        $this->post(route('panel.journal.store'), $form)->assertRedirect();

        $this->assertSame(1, JournalEntry::query()->where('source_type', JournalEntry::MANUAL)->count());
        $this->assertSame(1000000, $this->account('1010')->balance());
    }

    public function test_an_unbalanced_manual_entry_is_refused(): void
    {
        $this->post(route('panel.journal.store'), [
            'token' => (string) Str::uuid(),
            'entry_date' => LedgerReport::today(),
            'memo' => 'ভুল এন্ট্রি',
            'lines' => [
                ['account_id' => $this->account('1010')->id, 'debit' => '100'],
                ['account_id' => $this->account('3030')->id, 'credit' => '90'],
            ],
        ])->assertSessionHasErrors('lines');

        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_owner_reverses_a_manual_entry(): void
    {
        $entry = Posting::post($this->business, LedgerReport::today(), ['1010' => ['debit' => 1000], '3030' => ['credit' => 1000]],
            ['type' => JournalEntry::MANUAL, 'id' => (string) Str::uuid()], memo: 'ভুল');

        $this->post(route('panel.journal.reverse', $entry), ['reason' => 'ভুল করে দেওয়া হয়েছিল'])->assertRedirect();

        $this->assertTrue($entry->fresh()->isReversed());
        $this->assertSame(0, $this->account('1010')->balance());
    }

    public function test_staff_cannot_make_manual_entries(): void
    {
        $this->signInStaff($this->business, 'manager');

        $this->get(route('panel.journal.create'))->assertForbidden();
        $this->get(route('panel.accounts.index'))->assertOk();
    }

    public function test_data_entry_cannot_open_the_chart(): void
    {
        $this->signInStaff($this->business, 'data_entry');

        $this->get(route('panel.accounts.index'))->assertForbidden();
        $this->get(route('panel.trial_balance.index'))->assertForbidden();
    }
}
