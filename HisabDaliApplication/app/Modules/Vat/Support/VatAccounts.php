<?php

namespace App\Modules\Vat\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M13.18 The two VAT ledger accounts of a business, made on first use:
 *
 *   2050 আউটপুট ভ্যাট (দেয়)   liability / payable  — VAT on sales, owed to NBR
 *   1150 ইনপুট ভ্যাট (রেয়াত)  asset / advance       — VAT paid on purchases, taken off
 *
 * The chart templates (Ledger\Support\ChartTemplates) do not have them and
 * are left as they are (the farm chart is the SRS's 46 rows and most
 * businesses never use VAT), so they are added here the way BusinessBooks
 * adds template rows: same columns, is_system, not a heading, template_key
 * "vat". Codes, names, types and subtypes are in VatSettings
 * (account_rows) [to confirm with the accountant]. Safe to call again; an
 * existing code is used as it is. Added by hand.
 */
final class VatAccounts
{
    /** Make both accounts when missing; returns [side => account id]. @return array{output: string, input: string} */
    public static function ensure(Business $business): array
    {
        $businessId = (string) $business->getKey();
        $rows = (array) VatSettings::get('account_rows');
        $codes = ['output' => VatSettings::account('output'), 'input' => VatSettings::account('input')];
        $have = Account::withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('code', array_values($codes))->pluck('id', 'code')->all();

        if (count($have) === count(array_unique($codes))) {
            return ['output' => (string) $have[$codes['output']], 'input' => (string) $have[$codes['input']]];
        }

        return DB::transaction(function () use ($business, $businessId, $rows, $codes) {
            if (! Account::withoutGlobalScope('business')->where('business_id', $businessId)->exists()) {
                BusinessBooks::setUp($business);
            }

            $out = [];
            $added = [];

            foreach ($codes as $side => $code) {
                $found = Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('code', $code)->lockForUpdate()->first();

                if (! $found) {
                    $row = (array) ($rows[$side] ?? []);
                    $type = (string) ($row['type'] ?? ($side === 'output' ? 'liability' : 'asset'));
                    $subtype = (string) ($row['subtype'] ?? ($side === 'output' ? 'payable' : 'advance'));

                    $found = new Account(['name_bn' => (string) ($row['name_bn'] ?? $code), 'name_en' => (string) ($row['name_en'] ?? $code)]);
                    $found->forceFill([
                        'business_id' => $businessId,
                        'code' => $code,
                        'account_type' => $type,
                        'subtype' => $subtype,
                        'parent_id' => null,
                        'normal_balance' => Account::normalBalanceFor($type, $subtype),
                        'is_payment_account' => false,
                        'is_category' => false,
                        'is_system' => true,
                        'requires_party' => false,
                        'template_code' => $code,
                        'template_key' => 'vat',
                        'sort' => (int) $code,
                    ])->save();
                    $added[] = $code;
                }

                $out[$side] = (string) $found->getKey();
            }

            if ($added !== []) {
                Audit::record('core.ledger.account.created', $business,
                    summary: __('vat.audit.accounts_added', ['codes' => implode(', ', $added)], 'bn'),
                    meta: ['source' => 'vat', 'codes' => $added], business: $business);
            }

            return $out;
        });
    }

    /** Account id of 'output' or 'input' VAT (made when missing). */
    public static function id(Business $business, string $side): string
    {
        return self::ensure($business)[$side];
    }
}
