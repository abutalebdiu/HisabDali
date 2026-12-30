<?php

namespace Tests\Feature\Panel;

use App\Models\Business;
use App\Models\Role;
use App\Models\Voucher;
use App\Modules\EduStudents\Tests\PageWalk;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PortalDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Who enters data sees less than the owner: no link on a page he may open
 * leads to a page that refuses him, and no form with a button either. Walks
 * the sample shop and the sample farm with their first vouchers, bills and
 * notes. Added by hand (batch 51).
 */
class StaffLinksTest extends TestCase
{
    use PageWalk;
    use RefreshDatabase;

    /** Sample data with entries in the books, in the order of DatabaseSeeder. */
    private const DEMOS = [
        \App\Modules\Ledger\Database\Seeders\LedgerDemoSeeder::class, \App\Modules\Farm\Database\Seeders\FarmDemoSeeder::class, \App\Modules\Stock\Database\Seeders\StockDemoSeeder::class,
        \App\Modules\CropCycles\Database\Seeders\CropCycleDemoSeeder::class, \App\Modules\Labour\Database\Seeders\LabourDemoSeeder::class, \App\Modules\Machinery\Database\Seeders\MachineryDemoSeeder::class,
        \App\Modules\Harvests\Database\Seeders\HarvestDemoSeeder::class, \App\Modules\Vouchers\Database\Seeders\VoucherDemoSeeder::class, \App\Modules\Cashbook\Database\Seeders\CashbookDemoSeeder::class,
        \App\Modules\Purchases\Database\Seeders\PurchaseDemoSeeder::class, \App\Modules\Sales\Database\Seeders\SalesDemoSeeder::class, \App\Modules\IncomeExpense\Database\Seeders\IncomeExpenseDemoSeeder::class,
        \App\Modules\Loans\Database\Seeders\LoanDemoSeeder::class, \App\Modules\Parties\Database\Seeders\PartiesDemoSeeder::class, \App\Modules\RecurringBills\Database\Seeders\RecurringBillDemoSeeder::class,
        \App\Modules\Meters\Database\Seeders\MeterDemoSeeder::class, \App\Modules\PettyCash\Database\Seeders\PettyCashDemoSeeder::class, \App\Modules\InputUse\Database\Seeders\InputUseDemoSeeder::class,
        \App\Modules\CropUses\Database\Seeders\CropUseDemoSeeder::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $env = $this->app['env'];
        $this->app['env'] = 'local';
        $this->seed([PortalDemoSeeder::class, ...self::DEMOS]);
        $this->app['env'] = $env;
        // Else everybody is asked to agree to the policies first.
        DB::table('policy_documents')->update(['status' => 'draft']);
    }

    public function test_no_link_of_a_data_entry_worker_is_refused(): void
    {
        foreach (['retail' => 60, 'farm' => 60] as $type => $least) {
            $business = Business::query()->where('type', $type)->orderBy('created_at')->firstOrFail();
            $this->assertTrue(Role::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('key', 'data_entry')->exists());
            $this->signInStaff($business, 'data_entry');
            // The page of the business and of an expense stand far down in the list of links, so they are looked at first.
            $expense = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'expense')->value('id');
            // The statement of an account with an entry that has no voucher: such a line leads to the journal.
            $line = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->where('l.business_id', $business->getKey())->whereNull('e.voucher_id')->where('e.entry_kind', '!=', 'opening')->orderByDesc('l.entry_date')->first(['l.account_id', 'l.entry_date']);
            $statement = $line === null ? null : route('panel.reports.account_statement', ['account_id' => $line->account_id, 'period' => 'custom', 'from' => $line->entry_date, 'to' => $line->entry_date]);
            $first = array_filter([$statement, route('panel.business.show'), $expense === null ? null : route('panel.expenses.show', $expense), route('panel.home')]);
            $walk = $this->walkPages(array_values($first), '~^/panel~', 'bn', [], 130);
            $bad = array_filter($walk['faults'], fn (string $f) => preg_match('/^(40\d|50\d) |: form (he may|goes)/', $f) === 1);
            $this->assertSame([], array_values($bad), $type);
            $this->assertGreaterThan($least, $walk['pages'], $type);
        }
    }

    /** The component itself: a link for who may open the voucher, the same words for the others. */
    public function test_a_link_into_the_books_is_plain_text_for_who_may_not_open_it(): void
    {
        $voucher = Voucher::withoutGlobalScope('business')->whereIn('voucher_type', ['journal', 'expense', 'other_income', 'money_transfer'])->firstOrFail();
        $business = Business::query()->findOrFail($voucher->business_id);
        $draw = fn (string $more = '') => trim(Blade::render('<x-book-link :voucher="$v" '.$more.' class="underline text-sm">দেখুন</x-book-link>', ['v' => $voucher]));
        $account = fn () => trim(Blade::render('<x-book-link :account="$id">দেখুন</x-book-link>', ['id' => (string) $voucher->getKey()]));

        $this->actingAs($business->owner)->withSession([\App\Support\Access\CurrentBusiness::SESSION_KEY => $business->getKey()]);
        $this->freshAccess();
        $this->get(route('panel.vouchers.show', $voucher))->assertOk();
        $this->assertStringContainsString('href="'.route('panel.vouchers.show', $voucher).'"', $draw());
        $this->assertStringContainsString('<a ', $account());

        $this->signInStaff($business, 'data_entry');
        $this->get(route('panel.home'))->assertOk();
        $this->get(route('panel.accounts.index'))->assertForbidden();
        $this->assertSame('<span >দেখুন</span>', $account());
        $this->assertSame($this->get(route('panel.vouchers.show', $voucher))->isOk(), str_contains($draw(), '<a '));
    }
}
