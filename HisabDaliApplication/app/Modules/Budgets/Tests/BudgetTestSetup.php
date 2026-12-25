<?php

namespace App\Modules\Budgets\Tests;

use App\Models\Account;
use App\Models\Business;
use App\Models\JournalLine;
use App\Models\Voucher;
use App\Modules\Budgets\Models\Budget;
use App\Modules\Budgets\Support\Budgets;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Posting;
use Carbon\Carbon;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\DB;

/**
 * A household on 20 December 2026, and expenses written the way the software writes them. Every type that reads the words of a home
 * is private and has a chart of its own by now (the last one, a personal assistant, since batch 34), so a club stands in for it here: a
 * plain business with the general chart that is told to use the words of a home.
 */
trait BudgetTestSetup
{
    private Business $business;

    protected function open(string $type = 'club', string $now = '2026-12-20 12:00:00'): void
    {
        $this->withoutVite();
        config(['hisabdali.budgets.home_types' => ['personal', 'family', 'mess', 'assistant', 'club']]);
        Carbon::setTestNow(Carbon::parse($now, 'Asia/Dhaka'));
        $this->seed(UnitSeeder::class);
        $this->business = $this->signInOwner($type)['business'];
        DB::table('businesses')->where('id', $this->business->getKey())->update(['created_at' => '2026-01-01']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function account(string $code, ?Business $business = null): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', ($business ?? $this->business)->getKey())->where('code', $code)->value('id');
    }

    /** ৳ whole taka on a heading; the general chart: 5100 rent, 5130 food. */
    private function spend(string $code, int $taka, string $day = '2026-12-10', array $more = [], ?string $channel = null): Voucher
    {
        return CategoryVouchers::record($this->business, 'expense', $more + [
            'voucher_date' => $day,
            'lines' => [['account_id' => $this->account($code), 'amount_paisa' => $taka * 100]],
            'payments' => [['account_id' => $this->account('1010'), 'amount_paisa' => $taka * 100]],
        ], null, 'web', $channel ?? Posting::ONLINE);
    }

    /** @param array<string, int> $taka code (or whole) => taka */
    private function budget(array $taka, string $month = '2026-12', ?string $asset = null): void
    {
        $amounts = [];
        foreach ($taka as $code => $sum) {
            $amounts[$code === 'whole' ? 'whole' : $this->account((string) $code)] = $sum * 100;
        }

        Budgets::save($this->business, $month, $asset, $amounts, null, null);
    }

    private function limit(string $code, string $month = '2026-12'): ?int
    {
        $row = Budget::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('month', $month.'-01')->whereNull('asset_id')->where('account_id', $code === 'whole' ? null : $this->account($code))->first();

        return $row?->amount_paisa;
    }

    /** @return list<string> bodies of the notices, oldest first */
    private function notices(): array
    {
        return DB::table('notifications')->where('type', 'budget.over')->where('channel', 'in_app')->orderBy('id')->get()->map(fn ($n) => $n->title.' | '.$n->body)->all();
    }

    private function ledger(string $code): int
    {
        $q = JournalLine::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('account_id', $this->account($code));

        return (int) (clone $q)->sum('debit') - (int) $q->sum('credit');
    }
}
