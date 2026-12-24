<?php

namespace App\Modules\Funds\Tests;

use App\Models\Account;
use App\Models\Voucher;
use App\Modules\CommunityPeople\Tests\MosqueSetup;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;

/** M48.05 The mosque of MosqueSetup with books; call $this->setUpFunds() in setUp(). Added by hand (batch 30). */
trait FundSetup
{
    use MosqueSetup;

    protected function setUpFunds(): void
    {
        $this->setUpMosque();
        SystemAccounts::ensure($this->mosque, '3050');
    }

    protected function account(string $code): string
    {
        return (string) Account::withoutGlobalScope('business')->where('business_id', $this->mosque->getKey())->where('code', $code)->sole()->getKey();
    }

    protected function fund(string $kind = Fund::ZAKAT, ?string $name = null): Fund
    {
        return FundBook::add($this->mosque, ['name' => $name ?? (string) __('funds.kinds.'.$kind, [], 'bn'), 'kind' => $kind], $this->mosqueUserId);
    }

    /** Taka that came in, into a fund (null = the general one). */
    protected function came(int $taka, ?Fund $fund = null, string $heading = '4020', string $day = '2026-12-10', string $money = '1010'): Voucher
    {
        return $this->entry('income', $taka, $fund, $heading, $day, $money);
    }

    protected function paid(int $taka, ?Fund $fund = null, string $heading = '5110', string $day = '2026-12-15', string $money = '1010'): Voucher
    {
        return $this->entry('expense', $taka, $fund, $heading, $day, $money);
    }

    protected function entry(string $type, int $taka, ?Fund $fund, string $heading, string $day, string $money): Voucher
    {
        return CategoryVouchers::record($this->mosque, $type, ['voucher_date' => $day, 'lines' => [['account_id' => $this->account($heading), 'amount_paisa' => $taka * 100]], 'payments' => [['account_id' => $this->account($money), 'amount_paisa' => $taka * 100]], 'fund_id' => $fund?->getKey()], $this->mosqueUserId);
    }

    /** What a fund holds, in taka. */
    protected function has(?Fund $fund = null): int
    {
        return intdiv(Funds::money((string) $this->mosque->getKey(), $fund?->getKey()), 100);
    }
}
