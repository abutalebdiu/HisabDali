<?php

namespace App\Modules\FreeProfit\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeInvoices\Models\FreeReceipt;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeInvoices\Support\Receipts;
use App\Modules\FreeProfit\Support\Profit;
use App\Modules\FreeProfit\Support\ProfitReport;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Tests\FreeSetup;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M47.06 Profit of projects against the books, and the list of money from abroad. Added by hand (batch 29). */
class FreeProfitTest extends TestCase
{
    use FreeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFreelance();
    }

    /** An ordinary expense or income on a heading, in cash, on a project or on none. */
    private function book(string $code, int $taka, ?FreeProject $project, string $day = '2026-12-10', string $type = 'expense'): Voucher
    {
        SystemAccounts::ensure($this->agency, $code);
        $id = (string) Account::query()->where('code', $code)->value('id');

        return CategoryVouchers::record($this->agency, $type, ['voucher_date' => $day, 'operation_id' => $project?->operation_id, 'lines' => [['account_id' => $id, 'amount_paisa' => $taka * 100, 'operation_id' => $project?->operation_id]], 'payments' => [['account_id' => $this->freeCash, 'amount_paisa' => $taka * 100]]], $this->freeUserId);
    }

    /** Issued at a rate, in the currency of the project. */
    private function invoice(FreeProject $project, int $minor, ?string $rate, string $day): FreeInvoice
    {
        $draft = Invoices::draft($this->agency, ['party_id' => (string) $project->party_id, 'project_id' => (string) $project->id, 'currency' => $project->currency, 'lines' => [['words' => 'Work', 'qty' => '1', 'price_minor' => $minor]], 'form_key' => (string) Str::uuid()], $this->freeUserId);

        return Invoices::issue($draft, ['day' => $day, 'rate' => $rate], $this->freeUserId);
    }

    /** Dollars straight into the bank. */
    private function dollars(int $minor, int $taka, string $day, array $more = []): FreeReceipt
    {
        return Receipts::pay($this->agency, $this->bright, $more + ['form_key' => (string) Str::uuid(), 'day' => $day, 'currency' => 'USD', 'minor' => $minor, 'account_id' => $this->freeBank, 'got_paisa' => $taka * 100], $this->freeUserId);
    }

    private function someEntries(): void
    {
        $this->invoice($this->website, 400_00, '120', '2026-11-20');
        $this->invoice($this->support, 100_00, '121', '2026-12-05');
        $this->invoice($this->schoolSite, 10000_00, null, '2026-12-12');
        // $400 at 122 with a transfer fee of $5: gained on the rate, fee apart.
        $this->dollars(400_00, 48190, '2026-12-08', ['transfer_minor' => 5_00, 'invoice_ids' => [(string) FreeInvoice::query()->where('project_id', $this->website->id)->value('id')], 'certificate_no' => 'BC-77', 'certificate_got' => true, 'certificate_on' => '2026-12-09']);
        $this->book('5977', 2500, $this->website);
        $this->book('5130', 700, $this->schoolSite, '2026-12-15');
        $this->book('5130', 900, null);
        $this->freeHours($this->website, 600, '2026-12-02');
        $this->freeHours($this->website, 60, '2026-11-28', more: ['billable' => false]);
    }

    public function test_a_project_from_the_books_and_an_hour_of_work(): void
    {
        $this->someEntries();
        $sums = Profit::of($this->website->refresh());
        $transfer = $this->freeBalance('5999', $this->website);
        $rate = -$this->freeBalance('4963', $this->website) - $this->freeBalance('5997', $this->website);
        $this->assertGreaterThan(0, $transfer);
        $this->assertGreaterThan(0, $rate);
        $this->assertSame([48000_00, 0, $rate, 0, $transfer, 0, 2500_00, $transfer + 2500_00, 48000_00 + $rate - $transfer - 2500_00, 660], array_values($sums));
        $this->assertSame((int) round($sums['profit'] / 11), Profit::anHour($sums));
        $this->assertSame(48000_00, Profit::of($this->website, '2026-11-01', '2026-11-30')['profit']);
        $this->assertNull(Profit::anHour(Profit::START));
        $this->assertNull(Profit::margin(Profit::START));
        $this->assertSame(-60, Profit::anHour(['profit' => -90, 'minutes' => 90] + Profit::START));
    }

    public function test_every_way_of_adding_up_gives_the_sums_of_the_books(): void
    {
        $this->someEntries();
        $check = function (): int {
            $table = Profit::table($this->agency, null);
            $total = Profit::sum(array_map(fn ($months) => Profit::sum($months), $table));
            $rest = Profit::rest($this->agency);
            $books = ProfitService::sections((string) $this->agency->id, '2026-01-01', '2026-12-31');
            $costs = array_sum(array_map(fn (string $s) => abs($books[$s]['total']), array_diff(array_keys($books), ['income'])));
            $this->assertSame($books['income']['total'] - $costs, $total['profit'] + $rest['income'] - $rest['cost']);
            $this->assertSame($total['profit'], $total['invoiced'] + $total['income'] + $total['rate'] - $total['cost']);

            return $total['profit'];
        };
        $before = $check();
        $wrong = $this->book('5130', 333, $this->support);
        $this->assertSame($before - 333_00, $check());
        Vouchers::reverse($wrong, 'ভুল প্রকল্প', $this->freeUserId);
        $this->assertSame($before, $check());

        $period = ProfitReport::period($this->agency, request());

        foreach (ProfitReport::BY as $by) {
            $report = ProfitReport::by($this->agency, $period, $by);
            $this->assertSame($before, array_sum(array_column($report['rows'], 'profit')), $by);
            $this->assertSame($before, $report['total']['profit'], $by);
            $this->assertSame(660, array_sum(array_column($report['rows'], 'minutes')), $by);
        }
    }

    public function test_the_pages_the_files_and_who_may_see_them(): void
    {
        $this->get(route('panel.free_profit.index'))->assertOk();
        $this->get(route('panel.free_profit.show', $this->website))->assertOk();
        $this->get(route('panel.free_profit.foreign'))->assertOk()->assertSee('বিদেশ থেকে আসা কোনো টাকা লেখা নেই');
        $this->someEntries();
        $this->get(route('panel.free_profit.index'))->assertOk()->assertSee('Shop website')->assertSee('প্রকল্প ছাড়া খরচ')->assertSee('৳৯০০')->assertSee('১১:০০');
        $this->get(route('panel.free_profit.index', ['by' => 'client']))->assertOk()->assertSee('Bright Pixel LLC');
        $this->get(route('panel.free_profit.index', ['by' => 'source']))->assertOk()->assertSee('Upwork')->assertSee('সরাসরি');
        $this->get(route('panel.free_profit.index', ['by' => 'month']))->assertOk()->assertSee('নভেম্বর');
        $this->get(route('panel.free_profit.index', ['by' => 'year']))->assertOk()->assertSee('২০২৬-২৭');
        $this->get(route('panel.free_profit.show', $this->website))->assertOk()->assertSee('১১ ঘণ্টা')->assertSee('টাকা তোলার ফি');

        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            $this->get(route('panel.free_profit.index', ['export' => $format, 'by' => 'client']))->assertOk();
            $this->get(route('panel.free_profit.show', [$this->website, 'export' => $format]))->assertOk();
            $this->get(route('panel.free_profit.foreign', ['export' => $format]))->assertOk();
        }

        $this->get(route('panel.reports.index'))->assertOk()->assertSee('প্রকল্পের লাভ')->assertSee('বিদেশি আয়ের তালিকা');
        $this->asFreeStaff();
        $this->get(route('panel.free_profit.index'))->assertForbidden();
        $this->get(route('panel.free_profit.foreign'))->assertForbidden();
        $this->put(route('panel.free_profit.adviser'), [])->assertForbidden();
        $this->asNewFreeStaff('viewer');
        $this->get(route('panel.free_profit.show', $this->website))->assertForbidden();
        $this->asNewFreeStaff('manager');
        $this->get(route('panel.free_profit.index'))->assertOk();
        $this->signInOwner('freelancer');
        $this->get(route('panel.free_profit.show', $this->website))->assertNotFound();
        $this->get(route('panel.free_profit.index'))->assertOk()->assertDontSee('Shop website');
    }

    public function test_money_from_abroad_with_the_papers_that_are_missing_first(): void
    {
        $this->someEntries();
        $this->dollars(100_00, 10980, '2026-12-20', ['tax_paisa' => 1220_00]);
        $this->book('4964', 300, null, '2026-12-22', 'income');
        $html = $this->get(route('panel.free_profit.foreign'))->assertOk()->assertSee('সফটওয়্যার তা জানে না')->assertSee('$১০০ USD')->assertSee('৳১,২২০')->assertSee('BC-৭৭')->assertSee('৳৩০০')->assertSee('১টি টাকার ব্যাংকের কাগজ এখনো আসেনি')->getContent();
        // The one without a paper is above the older one with it.
        $this->assertLessThan(strpos($html, 'BC-৭৭'), strpos($html, 'আসেনি</'));
        $this->assertStringNotContainsString('করমুক্ত', $html);
        // The year before: nothing.
        $this->get(route('panel.free_profit.foreign', ['period' => 'custom', 'from' => '2025-07-01', 'to' => '2026-06-30']))->assertOk()->assertDontSee('BC-৭৭');
    }

    public function test_the_words_of_the_adviser_are_kept_and_change_nothing(): void
    {
        $this->from(route('panel.free_profit.foreign'))->put(route('panel.free_profit.adviser'), ['adviser_words' => 'রিটার্নে দেখাতে হবে'])->assertSessionHasErrors(['adviser_name', 'adviser_on']);
        $this->put(route('panel.free_profit.adviser'), ['adviser_words' => 'রিটার্নে দেখাতে হবে', 'adviser_name' => 'করিম অ্যান্ড কোং', 'adviser_on' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->get(route('panel.free_profit.foreign'))->assertOk()->assertSee('রিটার্নে দেখাতে হবে')->assertSee('করিম অ্যান্ড কোং');
        $this->assertStringNotContainsString('রিটার্নে', json_encode(DB::table('audit_logs')->where('event', 'service.freelance.settings.updated')->get(), JSON_UNESCAPED_UNICODE));
        $this->put(route('panel.free_profit.adviser'), ['adviser_words' => ''])->assertSessionHasNoErrors();
        $this->assertNull(FreeSettings::of($this->agency->refresh())['adviser_name']);
    }

    public function test_english_without_a_missing_word(): void
    {
        $this->someEntries();

        foreach ([route('panel.free_profit.index'), route('panel.free_profit.index', ['by' => 'year']), route('panel.free_profit.show', $this->website), route('panel.free_profit.foreign')] as $url) {
            $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(free_profit|free_projects|free_time|reports|ui)\.[a-z_]+/', preg_replace('/(href|action|src)="[^"]*"/', '', $html), $url);
        }

        $keys = fn (string $l) => array_keys(Arr::dot(require app_path("Modules/FreeProfit/lang/{$l}/free_profit.php")));
        $this->assertSame($keys('bn'), $keys('en'));
    }
}
