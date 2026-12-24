<?php

namespace App\Modules\CoreReports\Controllers;

use App\Models\Account;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\CoreReports\Support\LedgerExports;
use App\Modules\ProfitLoss\Support\ProfitService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M23.02 FR-M23.02-11: the trial balance (RPT-06, as of the period's end
 * date) and an account statement (RPT-07, the period) as printable and
 * exportable reports under core.ledger.ledger.export. The figures are
 * M13.01's LedgerReport, unchanged. Added by hand.
 */
class LedgerReportController extends CoreReportController
{
    private string $key = 'core.report.trial_balance';

    protected function key(): string
    {
        return $this->key;
    }

    public function trialBalance(Request $request): Response|View
    {
        $this->key = 'core.report.trial_balance';
        [$business, $user, $entry, $period, $money] = $this->open($request);
        $asOf = $period->to->toDateString();
        $trial = ProfitService::snapshot(fn () => LedgerExports::trialBalance($business, $asOf));

        return $this->respond($request, $business, $user, $entry, $period,
            LedgerExports::trialColumns(),
            LedgerExports::trialPresent($trial['rows'], $asOf),
            [
                'name' => __($trial['balanced'] ? 'core_reports.trial.balanced' : 'core_reports.trial.unbalanced'),
                'debit' => Fmt::money($trial['total_debit']),
                'credit' => Fmt::money($trial['total_credit']),
            ],
            $money,
            [__('core_reports.filters.as_of') => Fmt::date($asOf)],
            'core_reports::reports.trial_balance',
            ['trial' => $trial, 'asOf' => $asOf, 'empty' => $trial['rows'] === []]);
    }

    public function statement(Request $request): Response|View
    {
        $this->key = 'core.report.account_statement';
        [$business, $user, $entry, $period, $money] = $this->open($request, 'this_month');
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->orderBy('code')->get();
        $chosen = is_string($request->query('account_id')) ? $accounts->firstWhere('id', $request->query('account_id')) : null;
        $options = $accounts->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->optionLabel()])->all();

        if (! $chosen) {
            abort_if($request->query('export'), 422, __('core_reports.statement.pick_account'));

            return $this->respond($request, $business, $user, $entry, $period, LedgerExports::statementColumns(), [], null, $money, [],
                'core_reports::reports.account_statement', ['account' => null, 'options' => $options, 'statement' => null, 'empty' => true]);
        }

        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
        $s = ProfitService::snapshot(fn () => LedgerExports::statement($chosen, $from, $to));

        return $this->respond($request, $business, $user, $entry, $period,
            LedgerExports::statementColumns(),
            LedgerExports::statementPresent($s),
            [
                'description' => __('core_reports.statement.closing'),
                'debit' => LedgerExports::sum($s['money_in']),
                'credit' => LedgerExports::sum($s['money_out']),
                'balance' => LedgerExports::sum($s['closing']),
            ],
            $money,
            [__('core_reports.filters.account') => $chosen->optionLabel()],
            'core_reports::reports.account_statement',
            ['account' => $chosen, 'options' => $options, 'statement' => $s, 'empty' => $s['lines'] === []]);
    }
}
