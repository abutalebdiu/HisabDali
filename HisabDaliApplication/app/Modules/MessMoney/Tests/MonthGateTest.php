<?php

namespace App\Modules\MessMoney\Tests;

use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Posting;
use App\Modules\MessMoney\Support\MonthBook;
use App\Modules\MessMoney\Support\Months;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M54.05 A closed month of a mess keeps its costs, whatever page writes them. Added by hand (batch 51). */
class MonthGateTest extends TestCase
{
    use MoneySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMess();
        $this->eaten('2026-11-01', '2026-11-30', ['rafiq' => 100, 'karim' => 200]);
        $this->spend('5130', 4500_00, '2026-11-05');
    }

    /** @return array<string, mixed> */
    private function form(string $day): array
    {
        return ['voucher_date' => $day, 'lines' => [['account_id' => $this->messAccount('5150'), 'amount' => '৫০০']], 'payments' => [['account_id' => $this->messAccount('1010'), 'amount' => '৫০০']], 'notes' => 'ইন্টারনেট'];
    }

    private function record(string $day, string $channel = Posting::ONLINE): Voucher
    {
        return CategoryVouchers::record($this->mess, 'expense', ['voucher_date' => $day, 'lines' => [['account_id' => $this->messAccount('5150'), 'amount_paisa' => 500_00]], 'payments' => [['account_id' => $this->messAccount('1010'), 'amount_paisa' => 500_00]]], $this->messUserId, $channel === Posting::ONLINE ? 'web' : 'app', $channel);
    }

    public function test_the_common_expense_page_refuses_and_shows_the_way(): void
    {
        $before = $this->record('2026-11-10');
        $row = $this->close('2026-11');
        $n = Voucher::query()->count();

        $this->from(route('panel.expenses.create'))->post(route('panel.expenses.store'), $this->form('2026-11-15'))->assertRedirect(route('panel.expenses.create'))->assertSessionHas('error', fn ($t) => str_contains($t, 'নভেম্বর ২০২৬'));
        $this->assertSame($n, Voucher::query()->count());
        $this->from(route('panel.expenses.create'))->followingRedirects()->post(route('panel.expenses.store'), $this->form('2026-11-15'))->assertOk()->assertSee(route('panel.mess_months.show', '2026-11'))->assertSee('আবার খুলতে এখানে যান');
        // Taking one back, from its own page and from the page of all vouchers.
        $this->post(route('panel.expenses.reverse', $before), ['reason' => 'ভুল করে লেখা হয়েছিল'])->assertSessionHas('error')->assertSessionHas('error_link.url', route('panel.mess_months.show', '2026-11'));
        $this->assertTrue($before->refresh()->isPosted());
        $this->assertFalse(Months::changed($this->mess, $row));
        // An open month, and money that is no cost.
        $this->post(route('panel.expenses.store'), $this->form('2026-12-02'))->assertSessionMissing('error');
        $this->assertSame($n + 1, Voucher::query()->count());

        Months::open($this->mess, '2026-11', 'cost', $this->messUserId);
        $this->record('2026-11-15');
        $this->close('2026-11');
        $this->assertSame(5500_00, MonthBook::read($this->mess, '2026-11')['total']);
    }

    public function test_what_a_phone_wrote_goes_to_the_first_open_day_as_late(): void
    {
        $row = $this->close('2026-11');
        $late = $this->record('2026-11-15', Posting::SYNC);
        $entry = JournalEntry::query()->withoutGlobalScopes()->findOrFail($late->journal_entry_id);
        $this->assertSame(['2026-11-15', '2026-12-01', true, '2026-11-15'], [$late->voucher_date->toDateString(), $entry->entry_date->toDateString(), $entry->posted_late, $entry->written_on->toDateString()]);
        $this->assertContains('posted_late', $late->flags);
        $this->assertFalse(Months::changed($this->mess, $row));
        $this->assertSame(500_00, MonthBook::of($this->mess, '2026-12')['total']);
    }

    /** It counts in the month it went to, so there it is put right too. */
    public function test_a_late_cost_is_undone_on_the_page_of_the_mess(): void
    {
        $this->close('2026-11');
        $late = $this->record('2026-11-15', Posting::SYNC);
        \App\Modules\MessMoney\Support\MessCosts::undo($this->mess, $late, 'wrong', $this->messUserId);
        $this->assertSame([false, 0], [$late->refresh()->isPosted(), MonthBook::of($this->mess, '2026-12')['total']]);
    }

    public function test_a_phone_that_takes_back_a_cost_of_a_closed_month(): void
    {
        $old = $this->record('2026-11-10');
        $row = $this->close('2026-11');
        Vouchers::reverse($old, 'ভুল করে লেখা হয়েছিল', $this->messUserId, Posting::SYNC);
        $this->assertFalse(Months::changed($this->mess, $row));
        $this->assertSame(-500_00, MonthBook::of($this->mess, '2026-12')['total']);
    }

    public function test_a_correction_is_refused_as_a_whole(): void
    {
        $old = $this->record('2026-11-10');
        $this->close('2026-11');
        $lines = [['line_kind' => 'account', 'account_id' => $this->messAccount('5150'), 'amount_paisa' => 100_00, 'side' => 'debit'], ['line_kind' => 'payment', 'account_id' => $this->messAccount('1010'), 'amount_paisa' => 100_00]];
        $this->assertThrows(fn () => Vouchers::correct($old, 'ভুল অঙ্ক লেখা হয়েছিল', ['voucher_date' => '2026-12-02'], $lines, $this->messUserId), \App\Modules\Ledger\Support\PostingException::class);
        $this->assertTrue($old->refresh()->isPosted());
    }

    public function test_the_words_in_english(): void
    {
        $this->close('2026-11');
        app()->setLocale('en');

        try {
            $this->record('2026-11-15');
            $this->fail();
        } catch (\App\Modules\Ledger\Support\PostingException $e) {
            $this->assertStringContainsString('November 2026', $e->message());
        }
    }
}
