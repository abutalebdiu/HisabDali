<?php

namespace App\Modules\Purchases\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Suppliers for the purchase forms (M10.04, M11.01, M11.02):
 *
 *  - picker: parties with the role "supplier" first, then "অন্যরা" (the
 *    other active parties); picking one of those adds the role when the
 *    document is saved (FR-M10.04-03, MSG-M10.04-05)
 *  - quick add: a new party made with the role supplier (FR-M11.01-15)
 *  - balances from the ledger, never typed in (M11 module rules):
 *    owed() is what the business owes the party on 2010 (Σ credit − Σ
 *    debit; below zero is an advance paid), receivable() what the party
 *    owes on 1100 (Σ debit − Σ credit).
 *
 * Stand-in: party_balances (M13.11 read model) is not built, so balances
 * are summed from ledger_lines here. The BN-09 earlier balance kept on the
 * party row is not counted; it reaches the ledger only through an
 * opening_balance voucher (M10.01, M13.08).
 */
final class Suppliers
{
    public const ROLE = 'supplier';

    /**
     * Picker choices: ['suppliers' => [id => label], 'others' => [id => label]].
     *
     * @return array{suppliers: array<string, string>, others: array<string, string>}
     */
    public static function options(?string $keepId = null): array
    {
        $parties = Party::query()
            ->pickable($keepId)
            ->with('roles')->orderBy('name')->get();

        $suppliers = [];
        $others = [];

        foreach ($parties as $party) {
            $label = $party->name.($party->trade_name ? ' ('.$party->trade_name.')' : '').($party->mobileLast4() ? ' …'.$party->mobileLast4() : '');

            if (in_array(self::ROLE, $party->roleKeys(), true)) {
                $suppliers[$party->id] = $label;
            } else {
                $others[$party->id] = $label;
            }
        }

        return ['suppliers' => $suppliers, 'others' => $others];
    }

    /** Is the party a supplier already? */
    public static function hasRole(Party $party, string $role = self::ROLE): bool
    {
        return $party->roles()->where('role_key', $role)->exists();
    }

    /** Give the party the supplier role when it lacks it (FR-M11.01-15, FR-M11.02-09); audited. */
    public static function ensureRole(Party $party, ?Voucher $voucher = null, string $role = self::ROLE): bool
    {
        if (self::hasRole($party, $role)) {
            return false;
        }

        $party->roles()->create(['role_key' => $role]);

        Audit::record('core.party.party.role_added', $party,
            summary: __('purchases.audit.role_added', ['name' => $party->name, 'number' => $voucher?->number ?? '—'], 'bn'),
            meta: ['role' => $role, 'voucher_id' => $voucher?->getKey()]);

        return true;
    }

    /** Quick add from the purchase form: name (and mobile), with the supplier role. */
    public static function quickAdd(Business $business, string $name, ?string $mobile = null): Party
    {
        $party = new Party(['name' => $name, 'mobile' => $mobile]);
        $party->business_id = $business->getKey();
        $party->save();
        $party->roles()->create(['role_key' => self::ROLE]);

        Audit::record('core.party.party.created', $party,
            summary: __('purchases.audit.party_quick_added', ['name' => $party->name], 'bn'),
            meta: ['source' => 'purchase_form']);

        return $party;
    }

    /** What the business owes the party on 2010 (paisa); below zero = advance paid to the party. */
    public static function owed(Business|string $business, string $partyId): int
    {
        return -self::net($business, $partyId, PurchaseSettings::account('payable'));
    }

    /**
     * What the business owes every party with lines on 2010, party id =>
     * paisa (one query, for the picker's "বাকি ৳…" under the name). Who is
     * owed for work too is left out for a reader who may not see that
     * (batch 42, as in Receivables\Support\DuesBook).
     *
     * @return array<string, int>
     */
    public static function owedAll(Business|string $business): array
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;

        return DB::table('ledger_lines')
            ->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $businessId)
            ->whereNotNull('ledger_lines.party_id')
            ->where('accounts.code', PurchaseSettings::account('payable'))
            ->whereNotIn('ledger_lines.party_id', self::unseen((string) $businessId)->select('w.party_id'))
            ->groupBy('ledger_lines.party_id')
            ->selectRaw('ledger_lines.party_id AS party_id, COALESCE(SUM(ledger_lines.credit), 0) - COALESCE(SUM(ledger_lines.debit), 0) AS owed')
            ->pluck('owed', 'party_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /** Is this party owed for work (a sardar, a finisher) that the reader may not see the pay of? Then no page says what is owed; owed() stays right for the books. Batch 42 (M72.03, M70.05, M71.04). */
    public static function owedUnseen(Business|string $business, string $partyId): bool
    {
        return self::unseen((string) ($business instanceof Business ? $business->getKey() : $business))->where('w.party_id', $partyId)->exists();
    }

    /** Lines on 2010 under a rule whose person is kept back from the reader (SalaryVeil). */
    private static function unseen(string $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('ledger_lines as w')->join('accounts as wa', 'wa.id', '=', 'w.account_id')->join('ledger_entries as we', 'we.id', '=', 'w.entry_id')
            ->where('w.business_id', $businessId)->whereNotNull('w.party_id')->where('wa.code', PurchaseSettings::account('payable'))
            ->whereIn('we.posting_rule', \App\Modules\Payroll\Support\SalaryVeil::rules());
    }

    /** What the party owes the business on 1100 (paisa); below zero = advance received. */
    public static function receivable(Business|string $business, string $partyId): int
    {
        return self::net($business, $partyId, PurchaseSettings::account('receivable'));
    }

    /** Is the party owed wages (2020) or a lender (2100, 2110)? For the hints of FR-M11.02-07: code => paisa owed. */
    public static function otherDues(Business|string $business, string $partyId): array
    {
        $out = [];

        foreach (['2020', '2100', '2110'] as $code) {
            // Batch 19 (M79): what somebody earns only for who may see salaries.
            $owed = $code === '2020' && \App\Modules\Payroll\Support\SalaryVeil::isOn() ? 0 : -self::net($business, $partyId, $code);
            if ($owed > 0) {
                $out[$code] = $owed;
            }
        }

        return $out;
    }

    /** Account id of a code in the business's chart, or null. */
    public static function accountId(Business|string $business, string $code): ?string
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;

        return Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('code', $code)->value('id');
    }

    /** Σ debit − Σ credit of the party's ledger lines on one account code. */
    private static function net(Business|string $business, string $partyId, string $code): int
    {
        $businessId = $business instanceof Business ? $business->getKey() : $business;

        $row = DB::table('ledger_lines')
            ->join('accounts', 'accounts.id', '=', 'ledger_lines.account_id')
            ->where('ledger_lines.business_id', $businessId)
            ->where('ledger_lines.party_id', $partyId)
            ->where('accounts.code', $code)
            ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) AS d, COALESCE(SUM(ledger_lines.credit), 0) AS c')
            ->first();

        return (int) ($row->d ?? 0) - (int) ($row->c ?? 0);
    }
}
