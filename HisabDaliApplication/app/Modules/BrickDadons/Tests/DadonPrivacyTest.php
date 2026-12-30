<?php

namespace App\Modules\BrickDadons\Tests;

use App\Models\JournalEntry;
use App\Models\Schedule;
use App\Models\Voucher;
use App\Modules\BrickDadons\Support\Settling;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Loans\Support\Loans;
use App\Modules\Operations\Support\ReminderJob;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncGate;
use App\Modules\Vouchers\Support\VoucherAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M72.03 What a sardar was given ahead or is owed for work is on no other page, notice or phone of one of the staff who may not see it. Added by hand (batch 42). */
class DadonPrivacyTest extends TestCase
{
    use DadonSetup;
    use RefreshDatabase;

    private const DADON = 'commerce.brick.dadon.view';

    private const WAGE = 'commerce.brick.wage.view';

    private function pulled(): string
    {
        SyncGate::flush();

        return (string) $this->getJson(route('panel.api_sync_pull', ['entities' => 'loan,voucher,operation', 'limit' => 500]))->assertOk()->getContent();
    }

    private function text(string $url): string
    {
        return strtr((string) $this->get($url)->assertOk()->getContent(), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }

    public function test_the_phone_gets_a_dadon_only_with_its_right(): void
    {
        SyncEntities::flush();
        $loan = $this->give((string) $this->kalam->party_id, 40000)->loan;
        $this->clockAt('2027-01-14 13:00'); // the phone gets what is some seconds old
        $rights = ['core.ledger.loan.view', 'core.ledger.account.view', 'core.ledger.voucher.view'];

        foreach ([[...$rights, self::DADON], $rights] as $keys) {
            $this->only($keys);
            $pulled = $this->pulled();

            foreach ([$loan->getKey(), $loan->operation_id, $loan->first_voucher_id] as $id) {
                in_array(self::DADON, $keys, true) ? $this->assertStringContainsString((string) $id, $pulled) : $this->assertStringNotContainsString((string) $id, $pulled);
            }
        }

        $this->actingAs($this->user);
        $this->freshAccess();
        $this->assertStringContainsString((string) $loan->getKey(), $this->pulled());
    }

    public function test_what_was_let_off_names_nobody_in_the_books(): void
    {
        $this->give((string) $this->jobbar->party_id, 31313);
        $this->settle((string) $this->jobbar->party_id, ['rest' => 'let_off']);
        $let = Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'loan_let_off')->sole();
        $entry = JournalEntry::query()->withoutGlobalScope('business')->findOrFail($let->journal_entry_id);
        $account = DB::table('accounts')->where('business_id', $this->business->id)->where('code', '1120')->value('id');
        $rights = ['core.ledger.ledger.view', 'core.ledger.account.view', 'core.ledger.voucher.view', 'home.personal.lending.view'];

        foreach ([[...$rights, self::DADON], $rights] as $keys) {
            $this->only($keys);

            foreach ([route('panel.journal.show', $entry), route('panel.accounts.show', $account)] as $url) {
                in_array(self::DADON, $keys, true) ? $this->assertStringContainsString('Jobbar', $this->text($url)) : $this->assertStringNotContainsString('Jobbar', $this->text($url));
            }
        }
    }

    public function test_what_a_sardar_is_owed_for_work_is_on_no_page_of_suppliers(): void
    {
        // The set-up switches purchases off; since batch 49 that closes the pages this test looks at.
        $this->partsOn($this->business, 'M11');
        $id = (string) $this->kalam->party_id;
        $this->earn($id, 85413);
        $rights = ['core.purchase.purchase.create', 'core.purchase.purchase.view', 'core.purchase.supplier_payment.create', 'core.purchase.supplier_payment.view', 'core.ledger.loan.create', 'core.ledger.loan.view'];
        $pages = [route('panel.purchases.create'), route('panel.supplier_payments.create', ['party' => $id]), route('panel.supplier_payments.index'), route('panel.set_offs.create', ['party' => $id])];

        $this->only([...$rights, self::WAGE]);
        foreach ($pages as $url) {
            $this->assertStringContainsString('85,413', $this->text($url), $url);
        }

        $this->only($rights);
        foreach ($pages as $url) {
            $this->assertStringNotContainsString('85,413', $this->text($url), $url);
        }
        $this->clean($this->get($pages[1]))->assertSee(__('supplier_payments.owed_unseen', ['party' => 'Kalam']))->assertDontSee(__('supplier_payments.nothing_owed_now', ['party' => 'Kalam']));

        // Paying as to a supplier says nothing of it either, before or after.
        $form = ['party_id' => $id, 'voucher_date' => '2027-01-14', 'payments' => [['account_id' => $this->cash, 'amount' => '1000']]];
        $asked = $this->post(route('panel.supplier_payments.store'), $form)->assertSessionHas('advance_warning');
        $this->assertStringNotContainsString('85', strtr((string) session('advance_warning'), ['৮' => '8', '৫' => '5']));
        $asked->assertRedirect();
        $this->post(route('panel.supplier_payments.store'), $form + ['confirm_advance' => 1])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertStringNotContainsString('84,413', strtr((string) session('success'), ['৮' => '8', '৪' => '4', '১' => '1', '৩' => '3']));
        $paid = Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'supplier_payment')->sole();
        foreach (['show', 'print'] as $page) {
            $this->assertStringNotContainsString('84,413', $this->text(route('panel.supplier_payments.'.$page, $paid)));
        }
    }

    public function test_the_change_log_says_what_was_done_and_names_nobody(): void
    {
        $id = (string) $this->kalam->party_id;
        $this->give($id, 40000);
        $this->earn($id, 9000, reckon: true);
        $settling = $this->settle($id, ['off' => 5000]);
        Settling::undo($settling, 'Written wrong', $this->by);
        $log = DB::table('audit_logs')->where('event', 'like', 'commerce.brick.dadon.%')->get(['event', 'summary', 'subject_label', 'changes', 'meta']);
        $this->assertSame([], array_diff(['commerce.brick.dadon.given', 'commerce.brick.dadon.settled', 'commerce.brick.dadon.settling_undone'], $log->pluck('event')->all()));
        $this->assertDoesNotMatchRegularExpression('/Kalam|:[a-z]/u', $log->pluck('summary')->merge($log->pluck('subject_label'))->implode(' '));
        $this->assertStringNotContainsString('Kalam', $log->toJson());
    }

    public function test_words_of_a_kiln_that_is_not_closed_stay_when_the_owner_forgets(): void
    {
        DB::table('brick_seasons')->where('id', $this->season->id)->update(['note' => 'near the river']);
        Seasons::forget($this->by);
        $this->assertSame('near the river', DB::table('brick_seasons')->where('id', $this->season->id)->value('note'));
        DB::table('businesses')->where('id', $this->business->id)->update(['status' => 'closed']);
        Seasons::forget($this->by);
        $this->assertNull(DB::table('brick_seasons')->where('id', $this->season->id)->value('note'));
    }

    public function test_the_list_of_parties_calls_a_sardar_no_borrower(): void
    {
        $this->give((string) $this->kalam->party_id, 40000);
        $this->assertSame(['supplier'], $this->kalam->party->fresh()->roleKeys());
    }

    public function test_days_of_return_of_a_dadon_are_on_no_list_of_tasks_and_in_no_notice(): void
    {
        $loan = $this->give((string) $this->kalam->party_id, 40000)->loan->fresh();
        Loans::updateTerms($loan, ['name' => $loan->name, 'plan' => ['freq' => 'monthly', 'count' => 4, 'first_due_on' => '2027-01-15', 'instalment_paisa' => 10000_00, 'remind_before_days' => 2]], $this->by);
        $schedule = Schedule::query()->withoutGlobalScope('business')->findOrFail($loan->fresh()->schedule_id);
        $this->assertSame('member_loan', $schedule->schedule_type);
        ReminderJob::run();
        $this->only(['core.ledger.loan.view', 'core.operation.reminder.view', 'core.operation.reminder.manage']);
        $this->assertStringNotContainsString('Kalam', $this->text(route('panel.tasks.index')));
        $this->assertSame(0, DB::table('notifications')->where(fn ($q) => $q->where('body', 'like', '%Kalam%')->orWhere('body', 'like', '%'.$loan->code.'%'))->count());
    }

    public function test_the_common_page_of_a_voucher_undoes_no_dadon_without_the_right_to_keep_them(): void
    {
        $first = Voucher::query()->withoutGlobalScope('business')->findOrFail($this->give((string) $this->kalam->party_id, 40000)->loan->first_voucher_id);
        $rights = ['core.ledger.voucher.view', 'core.ledger.voucher.reverse', 'core.ledger.loan.view', 'core.ledger.loan.reverse', self::DADON];
        $this->only([...$rights, 'commerce.brick.dadon.manage']);
        $this->get(route('panel.vouchers.show', $first))->assertOk();
        $this->assertNull(VoucherAccess::reverseBlock($first));
        $this->only($rights);
        $this->get(route('panel.vouchers.show', $first))->assertOk();
        $this->assertSame(__('vouchers.no_reverse_right'), VoucherAccess::reverseBlock($first));
    }
}
