<?php

namespace App\Modules\AirTickets\Tests;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Role;
use App\Models\User;
use App\Modules\AirTickets\Support\TicketChanges;
use App\Modules\CoreReports\Support\LedgerExports;
use App\Modules\Receivables\Support\DuesBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M44.04 The buying price of a ticket is not read in the books either by who may not see it. Added by hand (batch 28). */
class TicketVeilTest extends TestCase
{
    use RefreshDatabase;
    use TicketSetup;

    private function account(string $code): Account
    {
        return Account::query()->withoutGlobalScope('business')->where('business_id', $this->agency->id)->where('code', $code)->firstOrFail();
    }

    /** @param list<string> $more rights the role gets besides */
    private function open(Role $role, User $user, array $more): void
    {
        array_map(fn (string $key) => $role->permissions()->firstOrCreate(['permission' => $key]), $more);
        $this->freshAccess();
        $this->openBusinessAs($user, $this->agency);
    }

    public function test_the_pages_of_the_books_keep_the_buying_price_back(): void
    {
        $sale = $this->sell([['A A', 50123, 47045]]);
        $loss = $this->sell([['B B', 9001, 9234]], ['below_ok' => true]);
        $entries = JournalEntry::query()->withoutGlobalScope('business')->whereIn('voucher_id', [$sale->voucher_id, $loss->voucher_id])->get()->keyBy('voucher_id');
        $secret = ['৪৭,০৪৫', '৩,০৭৮', '৯,২৩৪', '৳২৩৩', '47045', '9234'];
        $role = Role::query()->where('business_id', $this->agency->id)->where('key', 'data_entry')->firstOrFail();
        $user = $this->asAgencyStaff('data_entry');
        $have = $role->permissions()->pluck('permission')->all();
        $this->assertContains('core.ledger.ledger.view', $have);
        $this->assertNotContains('service.travel.ticket.cost', $have);
        // As the role stands at the start: the statement of an account among the reports.
        $report = $this->get(route('panel.reports.account_statement', ['account_id' => $this->account('2010')->id, 'period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-23']))->assertOk()->assertSee(__('ledger.ticket_hidden.statement'));
        array_map(fn (string $s) => $report->assertDontSee($s), $secret);
        // With the right to the chart of accounts and the dues also the pages of the ledger.
        $this->open($role, $user, ['core.ledger.account.view', 'core.ledger.dues.view']);

        foreach ([$sale, $loss] as $one) {
            $page = $this->get(route('panel.journal.show', $entries[$one->voucher_id]))->assertOk()->assertSee(__('ledger.ticket_hidden.entry'))->assertDontSee(route('panel.accounts.show', $this->account('4956')->id), false)->assertDontSee(route('panel.accounts.show', $this->account('2010')->id), false);
            array_map(fn (string $s) => $page->assertDontSee($s), $secret);
        }
        $list = $this->get(route('panel.journal.index'))->assertOk();
        array_map(fn (string $s) => $list->assertDontSee($s), $secret);

        foreach (['4956', '5990', '2010'] as $code) {
            $page = $this->get(route('panel.accounts.show', [$this->account($code), 'from' => '2026-12-01', 'to' => '2026-12-23']))->assertOk()->assertSee(__('ledger.ticket_hidden.statement'));
            $lines = LedgerExports::statement($this->account($code), '2026-12-01', '2026-12-23');
            $this->assertTrue($lines['hidden']);
            foreach ($lines['lines'] as $l) {
                $this->assertSame([0, 0, null], [$l['debit'], $l['credit'], $l['balance']]);
                $this->assertStringContainsString(__('ledger.ticket_hidden.line'), $l['description']);
            }
        }
        // The sum of a whole account stays, or the books would not add up.
        $this->assertSame(-5627900, $lines['closing'] * -1);
        // What the customer pays is no secret.
        $this->assertSame([5912400, false], [LedgerExports::statement($this->account('1100'), '2026-12-01', '2026-12-23')['closing'], LedgerExports::statement($this->account('1100'), '2026-12-01', '2026-12-23')['hidden']]);

        // Dues of the supplier: the total, not each ticket; dues of the customer as ever.
        $dues = collect(DuesBook::rows((string) $this->agency->id, '2026-12-23'))->keyBy('group');
        $this->assertSame([5627900, [], true], [$dues['supplier']['amount'], $dues['supplier']['items'], $dues['supplier']['hidden']]);
        $this->assertSame([2, false], [count($dues['customer']['items']), $dues['customer']['hidden']]);
        $this->get(route('panel.dues.show', $this->portal))->assertOk()->assertSee(__('ledger.ticket_hidden.dues'))->assertDontSee('৪৭,০৪৫')->assertDontSee('৯,২৩৪');

        // Who may see the cost sees all of it, in balance.
        $this->actingAs($this->agencyOwner);
        $this->freshAccess();
        $this->openBusinessAs($this->agencyOwner, $this->agency);
        $this->get(route('panel.journal.show', $entries[$sale->voucher_id]))->assertOk()->assertSee('৪৭,০৪৫')->assertDontSee(__('ledger.ticket_hidden.entry'));
        $this->get(route('panel.accounts.show', $this->account('2010')))->assertOk()->assertSee('৪৭,০৪৫')->assertDontSee(__('ledger.ticket_hidden.statement'));
        $this->assertNotNull(LedgerExports::statement($this->account('2010'), '2026-12-01', '2026-12-23')['lines'][0]['balance']);
    }

    public function test_a_refund_too_and_other_entries_of_the_account_stay_open(): void
    {
        $sale = $this->sell([['A A', 50123, 47045]]);
        TicketChanges::refund($sale->tickets->first(), $this->refundData(41111, 500), $this->me());
        \App\Modules\Ledger\Support\Posting::post($this->agency, '2026-12-23', [['account' => '5210', 'debit' => 77700], ['account' => '2010', 'credit' => 77700, 'party_id' => (string) $this->portal->id]], ['type' => 'test', 'id' => (string) \Illuminate\Support\Str::uuid()], rule: 'expense.v1');
        $user = $this->asAgencyStaff('data_entry');
        $this->open(Role::query()->where('business_id', $this->agency->id)->where('key', 'data_entry')->firstOrFail(), $user, ['core.ledger.account.view']);
        $s = LedgerExports::statement($this->account('2010'), '2026-12-01', '2026-12-23');
        $this->assertSame([0, 0, 77700], collect($s['lines'])->pluck('credit')->sort()->values()->all());
        $this->assertSame([null], array_values(array_unique(array_column($s['lines'], 'balance'))));
        app()->setLocale('en');
        $this->get(route('panel.accounts.show', $this->account('2010')))->assertOk()->assertSee('777')->assertDontSee('ledger.ticket_hidden');
    }

    /** Batch 30: a sum that is of one ticket alone tells its buying price as well. */
    public function test_no_sum_of_one_ticket_alone_is_shown(): void
    {
        $this->sell([['A A', 50123, 47045]]);
        $user = $this->asAgencyStaff('data_entry');
        $role = Role::query()->where('business_id', $this->agency->id)->where('key', 'data_entry')->firstOrFail();
        $this->open($role, $user, ['core.ledger.account.view', 'core.ledger.profit.view', 'core.ledger.profit.export', 'core.report.expense.view', 'core.report.report.export', 'core.ledger.ledger.export']);
        $secret = fn (\Illuminate\Testing\TestResponse $page) => array_map(fn (string $s) => $page->assertDontSee($s), ['৪৭,০৪৫', '৩,০৭৮', '47045', '3078']);
        $days = ['from' => '2026-12-01', 'to' => '2026-12-23'];

        foreach (['2010', '4956'] as $code) {
            $secret($this->get(route('panel.accounts.show', [$this->account($code)] + $days))->assertOk()->assertSee(__('ledger.ticket_hidden.sum')));
            $s = LedgerExports::statement($this->account($code), '2026-12-01', '2026-12-23');
            $this->assertSame([0, null, null, null], [$s['opening'], $s['closing'], $s['money_in'], $s['money_out']]);
            $this->assertNull(LedgerExports::statement($this->account($code), '2026-12-24', '2026-12-24')['opening']);
            foreach ([[], ['export' => 'pdf']] as $as) {
                $answer = $this->get(route('panel.reports.account_statement', ['account_id' => $this->account($code)->id, 'period' => 'custom'] + $days + $as))->assertOk();
                $text = (string) $answer->getContent();
                $this->assertStringContainsString(__('ledger.ticket_hidden.sum'), $text);
                $this->assertStringNotContainsString('47,045', strtr($text, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9))));
            }
        }
        // What the customer owes is no secret.
        $this->assertSame(5012300, LedgerExports::statement($this->account('1100'), '2026-12-01', '2026-12-23')['closing']);
        $secret($this->get(route('panel.profit_loss.index', ['period' => 'custom'] + $days))->assertOk()->assertSee(__('profit_loss.msg.one_ticket')));
        $this->get(route('panel.profit_loss.export', ['period' => 'custom'] + $days))->assertStatus(422);

        // A second one: the sums are of both and are there again; the loss on the second is not told by the list of costs.
        $this->actingAs($this->agencyOwner);
        $this->freshAccess();
        $this->openBusinessAs($this->agencyOwner, $this->agency);
        $loss = $this->sell([['B B', 9001, 9234]], ['below_ok' => true]);
        $cost = fn (string $by) => $this->get(route('panel.reports.expense', ['period' => 'custom', 'group_by' => $by, 'scope' => 'all'] + $days));
        $cost('voucher')->assertOk()->assertSee(\App\Support\Display::digits($loss->voucher->number))->assertDontSee(__('ledger.ticket_hidden.left_out'));
        $this->actingAs($user);
        $this->open($role, $user, []);
        $this->assertTrue(\App\Modules\AirTickets\Support\TicketVeil::isOn());
        $this->assertSame(-5627900, LedgerExports::statement($this->account('2010'), '2026-12-01', '2026-12-23')['closing'] * -1);
        $this->get(route('panel.profit_loss.index', ['period' => 'custom'] + $days))->assertOk()->assertDontSee(__('profit_loss.msg.one_ticket'));
        foreach (['account', 'voucher'] as $by) {
            $cost($by)->assertOk()->assertDontSee(\App\Support\Display::digits($loss->voucher->number))->assertDontSee('৳২৩৩')->assertSee(__('ledger.ticket_hidden.left_out'));
        }
        $this->assertFalse(\App\Modules\AirTickets\Support\TicketVeil::lone((string) $this->agency->id, null, '2026-12-23'));
        app()->setLocale('en');
        $cost('voucher')->assertOk()->assertDontSee('ticket_hidden');
    }
}
