<?php

namespace Tests\Feature\Panel;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\BusinessBooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A list with links into the books asks the database as often for 25 lines as for 3. Added by hand (batch 51). */
class BookLinkQueriesTest extends TestCase
{
    use RefreshDatabase;

    private Business $business;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $me = $this->signInOwner('retail');
        [$this->business, $this->userId] = [$me['business'], (string) $me['user']->getKey()];
        BusinessBooks::setUp($this->business);
    }

    private function account(string $code): string
    {
        return (string) Account::query()->where('code', $code)->firstOrFail()->id;
    }

    /** Expenses, some of today and one each on the days before, so that the pages of a day and of a month get longer. */
    private function spend(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $voucher = CategoryVouchers::record($this->business, 'expense', ['voucher_date' => now('Asia/Dhaka')->subDays($i % 9)->toDateString(), 'lines' => [['account_id' => $this->account('5150'), 'amount_paisa' => 10_00]],
                'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => 10_00]]], $this->userId);
            // Most of them as if another page had written them: such a line leads to the page of the voucher.
            $i % 4 === 1 || DB::table('vouchers')->where('id', $voucher->getKey())->update(['voucher_type' => 'account_transfer']);
        }
    }

    /** @return array<string, int> questions to the database for each page */
    private function asked(): array
    {
        $day = now('Asia/Dhaka');
        $pages = ['day' => route('panel.cashbook.index'), 'range' => route('panel.cashbook.index', ['from' => $day->copy()->subDays(8)->toDateString(), 'to' => $day->toDateString()]),
            'account' => route('panel.reports.account_statement', ['account_id' => $this->account('1010'), 'period' => 'custom', 'from' => $day->copy()->subDays(8)->toDateString(), 'to' => $day->toDateString()]), 'vouchers' => route('panel.vouchers.index'), 'expenses' => route('panel.expenses.index'), 'journal' => route('panel.journal.index')];
        $out = [];

        foreach ($pages as $name => $url) {
            (new \ReflectionProperty(\App\Modules\Vouchers\Support\VoucherAccess::class, 'types'))->setValue(null, []);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $page = $this->get($url)->assertOk();
            $out[$name] = count(DB::getQueryLog());
            DB::disableQueryLog();
            in_array($name, ['vouchers', 'expenses', 'journal'], true) || $this->assertStringContainsString('/panel/vouchers/', (string) $page->getContent(), $name);
        }

        return $out;
    }

    public function test_a_longer_list_asks_no_more(): void
    {
        $this->spend(18);
        $this->asked();
        $few = $this->asked();
        $this->spend(27);
        $many = $this->asked();

        foreach ($few as $page => $n) {
            $this->assertLessThanOrEqual($n + 2, $many[$page], $page);
        }
    }

    /** A page that read only the number of the voucher (materials used at a salon or a laboratory) has the link too. */
    public function test_a_voucher_read_with_few_columns_keeps_its_link(): void
    {
        $this->spend(2);
        $expense = Voucher::query()->where('voucher_type', 'expense')->sole();
        $this->signInStaff($this->business, 'data_entry');
        $this->get(route('panel.vouchers.show', $expense))->assertOk();
        $this->assertStringContainsString('<a ', Blade::render('<x-book-link :voucher="$v">দেখুন</x-book-link>', ['v' => Voucher::query()->select(['id', 'number'])->find($expense->getKey())]));
    }
}
