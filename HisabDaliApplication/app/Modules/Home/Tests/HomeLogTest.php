<?php

namespace App\Modules\Home\Tests;

use App\Models\Account;
use App\Models\AuditLog;
use App\Modules\Cashbook\Support\CashCounts;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M52 The log of a home says what was done, not how much, with whom or in which bank. Added by hand (batch 32). */
class HomeLogTest extends TestCase
{
    use HomeSetup;
    use RefreshDatabase;

    /** The same work in any business: an entry, its undoing, a count, an own bank, a person and a bill. */
    private function work(): string
    {
        $voucher = $this->homeEntry('expense', '5290', 7654_00);
        Vouchers::reverse($voucher->fresh(), 'দুইবার লেখা হয়েছিল', $this->homeUserId);
        $cash = Account::query()->withoutGlobalScope('business')->findOrFail($this->homeAccount('1010'));
        $book = CashCounts::book($cash);
        CashCounts::save($this->home, $cash, $book - 4321_00, $book, [], false, null, $this->homeUserId);
        $bank = MoneyAccounts::create($this->home, 'bank', 'পদ্মাপার ব্যাংক', null, null, $this->homeUserId);
        MoneyAccounts::update($bank, 'মেঘনাপার ব্যাংক', null, null, false);
        $party = $this->homeParty('জমিরুদ্দিন');
        Audit::record('core.party.party.created', $party, summary: 'জমিরুদ্দিন যোগ হলো', meta: ['name' => $party->name, 'opening_paisa' => 3333_00], business: $this->home);
        $bill = Bills::save($this->home, null, ['name' => 'কিডনি হাসপাতালের কিস্তি', 'bill_kind' => 'other', 'expense_account_id' => $this->homeAccount('5290'), 'frequency' => 'monthly', 'day_of_month' => 5,
            'starts_on' => '2026-12-05', 'amount_kind' => 'fixed', 'amount_paisa' => 5432_00, 'due_after_days' => 5, 'remind_before_days' => 2, 'auto_create' => 'draft'], $this->homeUserId);
        Bills::save($this->home, $bill, ['amount_paisa' => 9876_00] + $bill->only(['name', 'bill_kind', 'expense_account_id', 'frequency', 'day_of_month', 'starts_on', 'amount_kind', 'due_after_days', 'remind_before_days', 'auto_create']), $this->homeUserId);

        return json_encode(DB::table('audit_logs')->where('business_id', $this->home->getKey())->get()->map(fn ($r) => [$r->summary, $r->subject_label, $r->changes, $r->meta]), JSON_UNESCAPED_UNICODE);
    }

    private const PRIVATE = ['765400', '৭,৬৫৪', '432100', '৪,৩২১', '567900', 'পদ্মাপার', 'মেঘনাপার', 'জমিরুদ্দিন', '333300', 'কিডনি', '543200', '987600'];

    public function test_no_sum_bank_person_or_bill_of_a_home_stands_in_its_log(): void
    {
        $this->setUpHome();
        $log = $this->work();

        foreach (self::PRIVATE as $word) {
            $this->assertStringNotContainsString($word, $log, $word);
        }
        // What was done, and to which entry, stays.
        $made = AuditLog::query()->where('event', 'core.ledger.expense.created')->sole();
        $this->assertSame('expense', $made->meta['voucher_type']);
        $this->assertStringContainsString($made->subject_label, $made->summary);
        $this->assertSame(1, AuditLog::query()->where('event', 'core.ledger.cashbook.counted')->count());
        $this->get(route('panel.audit_log.index'))->assertOk();
    }

    public function test_the_notice_of_a_bill_names_no_bill_at_home(): void
    {
        foreach (['personal' => false, 'retail' => true] as $type => $named) {
            $this->setUpHome($type);
            Bills::save($this->home, null, ['name' => 'কিডনি হাসপাতাল', 'bill_kind' => 'other', 'expense_account_id' => $this->homeAccount('5290'), 'frequency' => 'monthly', 'day_of_month' => 24,
                'starts_on' => '2026-12-24', 'amount_kind' => 'fixed', 'amount_paisa' => 5432_00, 'due_after_days' => 2, 'remind_before_days' => 2, 'auto_create' => 'draft'], $this->homeUserId);
            BillScheduler::run('2026-12-24');
            BillScheduler::remind('2026-12-24');
            $rows = DB::table('notifications')->where('business_id', $this->home->getKey())->where('type', 'bill.due')->get();
            $this->assertNotEmpty($rows, $type);
            $text = json_encode($rows, JSON_UNESCAPED_UNICODE);
            $this->assertSame($named, str_contains($text, 'কিডনি'), $type);
            $this->assertStringNotContainsString('recurring_bills.msg.due_soon_home', (string) $rows->firstWhere('channel', 'in_app')->body);
        }
    }

    public function test_a_shop_keeps_its_log_as_before(): void
    {
        $this->setUpHome();
        ['business' => $this->home] = $this->signInOwner('retail');
        $log = $this->work();

        foreach (['765400', '৭,৬৫৪', '432100', 'মেঘনাপার', 'জমিরুদ্দিন', 'কিডনি', '987600'] as $word) {
            $this->assertStringContainsString($word, $log, $word);
        }
    }
}
