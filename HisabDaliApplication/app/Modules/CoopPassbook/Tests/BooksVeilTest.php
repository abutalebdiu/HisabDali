<?php

namespace App\Modules\CoopPassbook\Tests;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\User;
use App\Modules\BankRecon\Models\BankRecon;
use App\Modules\BankRecon\Support\ReconBooks;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopLoans\Tests\LoanSetup;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Shares;
use App\Modules\CoopSavings\Support\Collect;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Reports\Support\Cards\RecentVouchersCard;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M49 Who saves, holds shares or borrowed is read in the general pages of the books only by who may see it there; the sums stay. Added by hand (batch 30). */
class BooksVeilTest extends TestCase
{
    use LoanSetup;
    use RefreshDatabase;

    private const SAVER = 'আব্দুল করিম';

    private const HOLDER = 'রহিমা বেগম';

    private const BORROWER = 'জসিম উদ্দিন';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCoop();
        Collect::take($this->coop, [(string) $this->members[1]->getKey() => ['main' => 200_00, 'fine' => 20_00]], ['account_id' => $this->coopCash, 'day' => '2026-12-23', 'key' => (string) Str::uuid()], $this->coopUserId);
        CoopSettings::save($this->coop, ['kind' => 'unregistered', 'fee_paisa' => 50_00, 'share_prices' => [['from' => '2026-01-01', 'paisa' => 100_00]]]);
        Shares::take($this->coop, $this->members[2], ['day' => '2026-12-23', 'account_id' => $this->coopCash, 'key' => (string) Str::uuid(), 'fee' => 50_00, 'count' => 3], $this->coopUserId);
        $this->openGate();
        $loan = $this->given(['party_id' => (string) $this->members[3]->getKey()]);
        MemberLoans::take($loan, $this->money(550_00), $this->coopUserId);
        MemberLoans::letOff($loan, ['day' => '2026-12-23', 'charge' => 0, 'loan' => 100_00, 'reason' => 'অসুস্থ ছিলেন', 'form_key' => (string) Str::uuid()], $this->coopUserId);
    }

    /** @return array<string, string> address => the name the owner reads there ('' = nobody's) */
    private function pages(): array
    {
        $days = ['from' => '2026-12-01', 'to' => '2026-12-23'];
        $custom = ['period' => 'custom'] + $days;
        $out = [];

        foreach (['2200' => self::SAVER, '4978' => self::SAVER, '3060' => self::HOLDER, '4977' => self::HOLDER, '1120' => self::BORROWER, '4976' => self::BORROWER, '5950' => '', '1010' => ''] as $code => $name) {
            $account = Account::query()->withoutGlobalScope('business')->where('business_id', $this->coop->getKey())->where('code', (string) $code)->firstOrFail();
            $out[route('panel.accounts.show', [$account] + $days)] = $name;
            $out[route('panel.reports.account_statement', ['account_id' => $account->getKey()] + $custom)] = $name;
            $out[route('panel.reports.account_statement', ['account_id' => $account->getKey(), 'export' => 'pdf'] + $custom)] = $name;
        }

        foreach (JournalEntry::query()->withoutGlobalScope('business')->where('business_id', $this->coop->getKey())->whereNotNull('voucher_id')->with('lines')->get() as $entry) {
            $out[route('panel.journal.show', $entry)] = (string) collect($this->members)->first(fn ($p) => $entry->lines->contains('party_id', $p->getKey()))?->name;
        }

        return $out + [
            route('panel.journal.index') => '', route('panel.cashbook.index', $days) => self::SAVER, route('panel.money_accounts.show', $this->coopCash) => '',
            route('panel.dues.index') => self::BORROWER, route('panel.reports.dues') => self::BORROWER, route('panel.dues.index', ['q' => 'জসিম']) => self::BORROWER,
            ...collect(['account', 'voucher', 'party'])->mapWithKeys(fn (string $by) => [route('panel.reports.expense', ['group_by' => $by, 'scope' => 'all'] + $custom) => ''])->all(),
            route('panel.vouchers.index') => self::SAVER, route('panel.parties.index') => self::SAVER, route('panel.home') => '',
        ];
    }

    public function test_the_books_name_no_saver_shareholder_or_borrower_to_others(): void
    {
        $pages = $this->pages();

        // Who may see everything reads the names, so the pages are the right ones.
        foreach ($pages as $page => $name) {
            $answer = $this->get($page)->assertOk();
            $name === '' || $this->assertStringContainsString($name, (string) $answer->getContent(), $page);
        }

        $this->asCoopStaff('data_entry', ['community.association.member.view', 'community.association.member.manage', 'community.association.saving.view', 'community.association.saving.record', 'community.association.share.record', 'community.association.passbook.view'],
            ['core.ledger.account.view', 'core.ledger.ledger.view', 'core.ledger.dues.view', 'core.ledger.loan.view', 'core.party.party.view', 'core.report.expense.view', 'core.report.report.export', 'core.ledger.ledger.export']);

        foreach (array_keys($pages) as $page) {
            $text = (string) $this->get($page)->assertOk()->getContent();

            foreach ([self::SAVER, self::HOLDER, self::BORROWER, 'অসুস্থ ছিলেন'] as $private) {
                $this->assertStringNotContainsString($private, $text, $page);
            }
        }

        foreach ([1, 2, 3] as $n) {
            $this->assertStringNotContainsString($this->members[$n]->name, (string) $this->get(route('panel.dues.show', $this->members[$n]))->getContent());
        }

        // Nor can the words typed about somebody be searched for, and the phone does not get them.
        $let = JournalEntry::query()->withoutGlobalScope('business')->where('posting_rule', 'coop_loan_let.v1')->sole();
        $this->get(route('panel.journal.index', ['q' => 'অসুস্থ']))->assertOk()->assertDontSee(route('panel.journal.show', $let), false);
        $this->get(route('panel.journal.show', $let))->assertSee(__('payroll.hidden_person'));
        $this->coopClock('2026-12-23 11:30');
        SyncEntities::flush();
        ModuleCatalog::flush();
        SyncGate::flush();
        $phone = (string) $this->getJson(route('panel.api_sync_pull', ['entities' => 'ledger_entry', 'limit' => 500]))->assertOk()->getContent();
        $phone = json_encode(json_decode($phone, true), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString((string) $let->getKey(), $phone);

        foreach (['অসুস্থ', ...array_map(fn (int $n) => (string) $this->members[$n]->getKey(), [1, 2, 3])] as $private) {
            $this->assertStringNotContainsString($private, $phone);
        }

        // The sums stay, or the books would not add up: 200 saved, and 5,000 less 500 paid back and 100 let off still lent.
        $this->assertSame([-200_00, 4400_00], [$this->coopBooks('2200'), $this->coopBooks('1120')]);
        $this->get(route('panel.cashbook.index', ['from' => '2026-12-01', 'to' => '2026-12-23']))->assertSee('৫,০০০')->assertSee(__('payroll.hidden_person'));
    }

    public function test_the_statement_of_the_bank_and_the_latest_vouchers_name_nobody_either(): void
    {
        $bank = MoneyAccounts::create($this->coop, 'bank', 'সোনালী ব্যাংক চলতি', 'Sonali current', '0012345678', $this->coopUserId);
        Collect::take($this->coop, [(string) $this->members[1]->getKey() => ['main' => 300_00]], ['account_id' => (string) $bank->getKey(), 'day' => '2026-12-21', 'key' => (string) Str::uuid(), 'note' => 'করিম ভাই'], $this->coopUserId);
        $this->given(['party_id' => (string) $this->members[4]->getKey()], ['day' => '2026-12-22', 'account_id' => (string) $bank->getKey()]);
        $this->post(route('panel.bank_recon.store'), ['account_id' => $bank->getKey(), 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-22', 'opening' => '0', 'closing' => '0'])->assertSessionHasNoErrors();
        $recon = BankRecon::query()->withoutGlobalScope('business')->sole();
        $lines = fn () => (string) json_encode(ReconBooks::openEntries($recon)->values(), JSON_UNESCAPED_UNICODE);
        $latest = fn (User $user) => (string) json_encode((new RecentVouchersCard)->card($this->coop, $user, ReportPeriod::fromRequest(Request::create('/'), 'this_month'), true), JSON_UNESCAPED_UNICODE);

        foreach (['আব্দুল করিম', 'সালমা খাতুন', 'করিম ভাই'] as $name) {
            $this->assertStringContainsString($name, $lines());
        }
        $this->assertStringContainsString('সালমা খাতুন', $latest($this->coopOwner));

        $staff = $this->asCoopStaff('data_entry', ['community.association.member.view', 'community.association.saving.view'], ['core.ledger.ledger.view', 'core.ledger.loan.view']);

        foreach (['আব্দুল করিম', 'সালমা খাতুন', 'করিম ভাই', self::HOLDER, self::BORROWER] as $name) {
            $this->assertStringNotContainsString($name, $lines());
            $this->assertStringNotContainsString($name, $latest($staff));
        }
        // The sums stay, so the bank can be compared.
        $this->assertCount(2, ReconBooks::openEntries($recon));
    }
}
