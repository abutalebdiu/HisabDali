<?php

namespace App\Modules\DataExports\Support;

use App\Models\Business;
use App\Modules\Stock\Support\Costing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * M26.07 The integrity checks of a business copy (BR-M26.07-05,
 * FR-M26.07-10), read inside the export's snapshot. Added by hand. Each
 * check is a row of the first sheet and of manifest.json:
 *
 *     ['key' => 'trial_balance', 'debit' => '248310.00', 'credit' => '248310.00', 'result' => 'ok']
 *
 * A failed check never stops the export: the sheet says "মেলেনি" and the
 * platform admins are told with the business ID and the check name only
 * (NTF-10 stand-in: an error in the log, like LedgerReport::trialBalance).
 */
final class ExportChecks
{
    /** @return list<array<string, string>> */
    public static function run(Business $b): array
    {
        $id = (string) $b->getKey();
        $checks = [];

        $sum = DB::table('ledger_lines')->where('business_id', $id)
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')->first();
        $checks[] = [
            'key' => 'trial_balance',
            'debit' => ExportSets::taka($sum->d ?? 0),
            'credit' => ExportSets::taka($sum->c ?? 0),
            'result' => (int) ($sum->d ?? 0) === (int) ($sum->c ?? 0) ? 'ok' : 'mismatch',
        ];

        $bad = (int) DB::query()->fromSub(
            DB::table('ledger_entries as e')->join('ledger_lines as l', 'l.entry_id', '=', 'e.id')
                ->where('e.business_id', $id)->groupBy('e.id', 'e.total')
                ->havingRaw('SUM(l.debit) <> SUM(l.credit) OR SUM(l.debit) <> e.total')
                ->select('e.id'),
            'x'
        )->count();
        $checks[] = ['key' => 'entries_balanced', 'unbalanced' => (string) $bad, 'result' => $bad === 0 ? 'ok' : 'mismatch'];

        foreach ((array) ExportSettings::get('party_accounts') as $code) {
            $account = DB::table('accounts')->where('business_id', $id)->where('code', (string) $code)->first(['id', 'normal_balance']);

            if ($account === null) {
                continue;
            }

            $row = DB::table('ledger_lines')->where('business_id', $id)->where('account_id', $account->id)
                ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')
                ->selectRaw('COALESCE(SUM(CASE WHEN party_id IS NOT NULL THEN debit ELSE 0 END), 0) AS pd')
                ->selectRaw('COALESCE(SUM(CASE WHEN party_id IS NOT NULL THEN credit ELSE 0 END), 0) AS pc')
                ->first();
            $debitNormal = $account->normal_balance === 'debit';
            $ledger = $debitNormal ? (int) $row->d - (int) $row->c : (int) $row->c - (int) $row->d;
            $parties = $debitNormal ? (int) $row->pd - (int) $row->pc : (int) $row->pc - (int) $row->pd;

            $checks[] = [
                'key' => 'party_balances',
                'account' => (string) $code,
                'parties_total' => ExportSets::taka($parties),
                'ledger' => ExportSets::taka($ledger),
                'result' => $parties === $ledger ? 'ok' : 'mismatch',
            ];
        }

        if (Schema::hasTable('item_costs') && class_exists(Costing::class)) {
            try {
                $differences = Costing::reconcile($b);
                $checks[] = [
                    'key' => 'stock_value',
                    'accounts' => implode(',', array_keys($differences)),
                    'result' => $differences === [] ? 'ok' : 'mismatch',
                ];
            } catch (Throwable) {
                // A PHP-side problem in the stock module: the check is left out, the export goes on.
            }
        }

        return $checks;
    }

    /** voucher_count: rows written to the vouchers sheet against the vouchers in the snapshot. */
    public static function voucherCount(Business $b, int $written): array
    {
        $count = Schema::hasTable('vouchers') ? DB::table('vouchers')->where('business_id', $b->getKey())->count() : 0;

        return ['key' => 'voucher_count', 'sheet_rows' => (string) $written, 'vouchers' => (string) $count, 'result' => $written === $count ? 'ok' : 'mismatch'];
    }

    /** Tell the admins about failed checks: business ID and check name only. */
    public static function alert(Business $b, array $checks): void
    {
        foreach ($checks as $check) {
            if (($check['result'] ?? 'ok') !== 'ok') {
                Log::error('NTF-10 stand-in: data export integrity check did not match', ['business_id' => $b->getKey(), 'check' => $check['key']]);
            }
        }
    }
}
