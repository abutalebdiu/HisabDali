<?php

namespace App\Modules\Reports\Support\Cards;

use App\Models\Business;
use App\Models\User;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\ProfitLoss\Support\ProfitFormat;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;

/**
 * M23.03 Card "নগদ ও ব্যাংক" (FR-M23.03-05): the total of the payment
 * accounts and one row per active account (cash, bank, mobile wallet, then
 * code), with the last 4 digits of the number, from MoneyAccounts::overview
 * (M13.02), the same figures as the "মোট টাকা" strip of the cashbook. Now,
 * not the period. A balance below zero keeps its minus sign. Added by hand.
 */
final class CashBankCard implements CardProvider
{
    public function card(Business $b, User $u, ReportPeriod $p, bool $money): array
    {
        $overview = MoneyAccounts::overview($b);
        $rows = [];
        $count = 0;

        foreach ($overview['kinds'] as $accounts) {
            foreach ($accounts as $row) {
                $account = $row['account'];
                $count++;
                $last4 = $account->getAttribute('account_ref_last4');
                $rows[] = [
                    'label' => $account->label().($last4 ? ' ••••'.Display::digits((string) $last4) : ''),
                    'amount' => $money ? ProfitFormat::money((int) $row['balance']) : null,
                    'tone' => (int) $row['balance'] < 0 ? 'bad' : null,
                ];
            }
        }

        if (! $money) {
            return ['rows' => [['label' => __('reports.cards.accounts_count', ['count' => Display::number($count)]), 'amount' => null]], 'empty' => $count === 0];
        }

        array_unshift($rows, ['label' => __('reports.cards.cash_bank_total'), 'amount' => ProfitFormat::money((int) $overview['total']), 'strong' => true, 'tone' => (int) $overview['total'] < 0 ? 'bad' : null]);

        return ['rows' => $rows, 'empty' => false];
    }
}
