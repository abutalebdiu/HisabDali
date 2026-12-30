<?php

namespace App\Modules\MedReports\Tests;

use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ExpiryWatch\Support\Watch;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MedReports\Support\MedBook;
use App\Modules\MedReturns\Support\Returns;
use App\Modules\MedReturns\Tests\PharmacySetup;
use App\Modules\Sales\Support\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M83 The report of a pharmacy: every sum is that of the ledger, and the parts add up to it. Added by hand (batch 46). */
class MedReportTest extends TestCase
{
    use PharmacySetup;
    use RefreshDatabase;

    /** Purchases, sales by strip and piece, a return, a batch thrown away, one given back and answered, rent. */
    private function weeks(): array
    {
        $party = (string) $this->company()->party_id;
        $a = $this->medicine('নমুনা ট্যাব ৫০০', ['company_party_id' => $party]);
        $c = $this->medicine('নমুনা ক্যাপ ২০', ['company_name' => 'নমুনা ল্যাব']);
        $this->buy($party, $a, '2026-06-01', '3', '33.33', 'OLD', '2026-12-10');
        $this->buy($party, $a, '2026-12-01', '10', '35', 'NEW', '2028-01-31');
        $this->buy($party, $c, '2026-12-01', '5', '50', 'C1', '2028-01-31');
        $piece = $this->unit('piece');
        $this->sell('2026-12-20', [[$a, 'strip', '2', '45'], [$c, 'piece', '3', '7']]);
        $sale = $this->sell('2026-12-21', [[$a, 'piece', '5', '4.50', '1.25']]);
        // Out of date: some thrown away, some given back; the company took less off than it had cost.
        $old = $this->lot('OLD');
        Watch::throwAway($this->business, $old, ['store_id' => $this->store(), 'qty' => '7', 'reason' => 'মেয়াদ শেষ', 'done_on' => '2026-12-21', 'form_key' => (string) Str::uuid()], (string) $this->user->id);
        $paper = Returns::give($this->business, ['form_key' => (string) Str::uuid(), 'party_id' => $party, 'given_on' => '2026-12-21', 'rows' => [['lot_id' => (string) $old->id, 'store_id' => $this->store(), 'qty' => '20', 'unit_id' => $piece, 'why' => 'over']]], (string) $this->user->id);
        Returns::answer($this->business, $paper, ['form_key' => (string) Str::uuid(), 'answered_on' => '2026-12-22', 'less_paisa' => 2000, 'rows' => [(string) $paper->lines()->first()->id => ['how' => 'money', 'qty' => '10', 'unit_id' => $piece]]], (string) $this->user->id);
        CategoryVouchers::record($this->business, 'expense', ['voucher_date' => '2026-12-22', 'lines' => [['account_id' => (string) SystemAccounts::ensure($this->business, '5290')->getKey(), 'amount_paisa' => 12345]], 'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 12345]]], (string) $this->user->id);

        return [$sale, $paper, $party];
    }

    private function between(string $where, string $from, string $until): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->business->id)->whereBetween('l.entry_date', [$from, $until])->whereRaw($where)->selectRaw('coalesce(sum(l.credit - l.debit), 0) as n')->value('n');
    }

    public function test_every_sum_is_that_of_the_ledger(): void
    {
        [, $paper, $party] = $this->weeks();
        $days = MedBook::days($this->business, '2026-12-20', '2026-12-22');
        $t = MedBook::total($days);
        $this->assertSame(['2026-12-20', '2026-12-21', '2026-12-22'], array_column($days, 'day'));
        // Two strips at 45, three at 7; five at 4.50 less 1.25.
        $this->assertSame([9000 + 2100, 2250 - 125, 0], array_column($days, 'sold'));
        $this->assertSame([125, $t['sold']], [$t['less'], $t['taken']]);
        $this->assertSame($this->between("a.account_type in ('income', 'expense')", '2026-12-20', '2026-12-22'), $t['left']);
        $this->assertSame(-$this->between("a.code = '5010'", '2026-12-20', '2026-12-22'), $t['cost']);
        $this->assertSame([12345, $t['sold'] - $t['cost']], [$t['spent'], $t['gain']]);

        $losses = MedBook::losses($this->business, '2026-12-20', '2026-12-22');
        $this->assertSame($t['lost'], $losses['thrown'] + $losses['gap']);
        $this->assertSame([2000, 0, 0], [$losses['less'], $losses['cash'], $losses['goods']]);
        $this->assertSame((int) $paper->lines()->first()->cost_paisa, $losses['given']);
        $companies = MedBook::companies($this->business, '2026-12-22');
        $this->assertSame([-$this->net('2010', $party), $this->net('1195')], [$companies['owed'], $companies['waits']]);
        $this->assertSame($losses['given'] - 2000 - $losses['gap'], $companies['waits']);
        // What was bought before is not of these days; of the month it is.
        $this->assertSame([0, 35000 + 25000], [$t['bought'], MedBook::total(MedBook::days($this->business, '2026-12-01', '2026-12-31'))['bought']]);

        foreach (MedBook::BY as $by) {
            $this->assertSame($t['sold'], array_sum(array_column(MedBook::parts($this->business, '2026-12-20', '2026-12-22', $by), 'sum')), $by);
        }

        $this->assertSame(['পাতা' => 9000, 'পিস' => 2100 + 2125], collect(MedBook::parts($this->business, '2026-12-20', '2026-12-22', 'unit'))->pluck('sum', 'key')->all());
        $this->assertSame(['নমুনা ফার্মা' => 9000 + 2125, 'নমুনা ল্যাব' => 2100], collect(MedBook::parts($this->business, '2026-12-20', '2026-12-22', 'company'))->pluck('sum', 'key')->all());
    }

    public function test_the_page_the_excel_and_who_may_see_it(): void
    {
        [$sale] = $this->weeks();
        $line = $sale->lines()->where('line_kind', VoucherLine::ITEM)->firstOrFail();
        SalesService::createReturn($this->business, $sale, ['voucher_date' => '2026-12-22', 'return_reason' => 'ক্রেতা ফেরত দিলেন', 'lines' => [(string) $line->id => ['qty' => '2']], 'refunds' => [['account_id' => $this->account('1010'), 'amount' => '8.50']]], (string) $this->user->id);
        $this->asMember($this->user, $this->business);
        $url = fn (array $q = []) => route('panel.med_report.index', $q);
        $this->clean($this->get($url()))->assertSee('১২৩.৪৫');

        foreach (['form', 'company', 'medicine', 'unit'] as $by) {
            $this->clean($this->get($url(['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-22', 'by' => $by])))->assertSee('১৩২.২৫');
        }

        $this->get($url(['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-22', 'export' => 'xlsx']))->assertOk();
        $this->clean($this->get(route('panel.home')))->assertSee('কোম্পানির কাছে দেনা');

        $this->only(['core.inventory.item.view', 'commerce.pharmacy.report.view']);
        $this->clean($this->get($url()))->assertSee(__('med_report.no_pay'))->assertDontSee(__('med_report.columns.left'));
        $this->only(['core.inventory.item.view', 'core.report.dashboard.view']);
        $this->get($url())->assertForbidden();
        $this->get(route('panel.home'))->assertOk()->assertDontSee('কোম্পানির কাছে দেনা');
    }

    public function test_in_english(): void
    {
        $party = (string) $this->company('Sample Pharma')->party_id;
        $a = $this->medicine('Sample Tab 500');
        $this->buy($party, $a, '2026-12-01', '10', '35', 'NEW', '2028-01-31');
        $this->sell('2026-12-22', [[$a, 'strip', '2', '45']]);
        $this->asMember($this->user, $this->business);

        foreach (MedBook::BY as $by) {
            $this->english(route('panel.med_report.index', ['by' => $by]));
        }
    }
}
