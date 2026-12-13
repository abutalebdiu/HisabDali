<?php

namespace App\Modules\Cashbook\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\LedgerSettings;
use App\Modules\Ledger\Support\OwnAccounts;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * M13.02 Payment accounts: the cash boxes, banks and mobile wallets of a
 * business (SRS R1 Part 4b M13.02). They are accounts of the chart with
 * is_payment_account = true; a new one is made by the Ledger's OwnAccounts
 * in its kind's code range (BR-M13.02-01) and gets its parent (1010, 1020,
 * 1030). The account or wallet number is kept encrypted with its last 4
 * digits apart (FR-M13.02-03). Balances are read from the ledger.
 */
final class MoneyAccounts
{
    /** The business's payment accounts (any status), kind order then code. */
    public static function query(Business|string $business, bool $archived = false): \Illuminate\Database\Eloquent\Builder
    {
        $kinds = (array) CashbookSettings::get('kinds');

        return Account::withoutGlobalScope('business')
            ->where('business_id', $business instanceof Business ? $business->getKey() : $business)
            ->where('is_payment_account', true)
            ->whereIn('subtype', $kinds)
            ->where('status', $archived ? Account::ARCHIVED : Account::ACTIVE)
            ->orderByRaw("CASE subtype WHEN 'cash' THEN 0 WHEN 'bank' THEN 1 ELSE 2 END")
            ->orderBy('code');
    }

    /**
     * Accounts with their balance as of a date, grouped by kind, with the
     * total of all (FR-M13.02-05).
     *
     * @return array{kinds: array<string, list<array{account: Account, balance: int}>>, total: int}
     */
    public static function overview(Business $business, ?string $asOf = null, bool $archived = false): array
    {
        $sums = LedgerReport::sums($business, $asOf ?? LedgerReport::today());
        $kinds = array_fill_keys((array) CashbookSettings::get('kinds'), []);
        $total = 0;

        foreach (self::query($business, $archived)->get() as $account) {
            $balance = LedgerReport::balanceFrom($account, $sums);
            $kinds[$account->subtype][] = ['account' => $account, 'balance' => $balance];
            $total += $balance;
        }

        return ['kinds' => $kinds, 'total' => $total];
    }

    /** id => "1010 নগদ টাকা" of the active payment accounts, for pickers. */
    public static function options(): array
    {
        return Account::query()->pickable()
            ->where('is_payment_account', true)
            ->whereIn('subtype', (array) CashbookSettings::get('kinds'))
            ->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [(string) $a->id => $a->optionLabel()])
            ->all();
    }

    /** Most accounts a kind may get: the size of its code range (MSG-M13.02-02). */
    public static function maxFor(string $kind): int
    {
        [$from, $to] = LedgerSettings::range('custom_ranges.'.$kind);

        return max(0, $to - $from + 1);
    }

    /** Name with case and spaces ignored (BR-TXT-02). */
    public static function normalName(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    /** An active payment account of the business already has this name (MSG-M13.02-03). */
    public static function nameTaken(Business|string $business, string $name, ?string $exceptId = null): bool
    {
        $normal = self::normalName($name);

        return self::query($business)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->get(['id', 'name_bn', 'name_en'])
            ->contains(fn (Account $a) => in_array($normal, [self::normalName($a->name_bn), self::normalName((string) $a->name_en)], true));
    }

    /**
     * Add a payment account (FR-M13.02-01). Returns null when the kind's
     * range is full (MSG-M13.02-02). The caller checks the name first.
     */
    public static function create(Business $business, string $kind, string $nameBn, ?string $nameEn, ?string $number, ?string $userId): ?Account
    {
        if (! in_array($kind, (array) CashbookSettings::get('kinds'), true)) {
            throw new \InvalidArgumentException("Not a payment account kind: {$kind}");
        }

        return DB::transaction(function () use ($business, $kind, $nameBn, $nameEn, $number, $userId) {
            $account = OwnAccounts::create($business, $kind, $nameBn, $nameEn, $userId);

            if ($account === null) {
                return null;
            }

            // BR-M13.02-01: a new wallet sits under 1030 (OwnAccounts leaves it without a parent).
            $parentCode = (string) (CashbookSettings::get('parents')[$kind] ?? '');
            $parentId = $parentCode === '' ? null : Account::withoutGlobalScope('business')
                ->where('business_id', $business->getKey())->where('code', $parentCode)->value('id');

            $account->forceFill(['parent_id' => $account->parent_id ?? $parentId, 'requires_party' => false])
                ->forceFill(self::refColumns($number))
                ->save();

            return $account;
        });
    }

    /** Rename or change the number (FR-M13.02-04); bumps the version. */
    public static function update(Account $account, string $nameBn, ?string $nameEn, ?string $number, bool $changeNumber): Account
    {
        $old = ['name_bn' => $account->name_bn, 'name_en' => $account->name_en, 'last4' => $account->account_ref_last4];

        $account->forceFill([
            'name_bn' => $nameBn,
            'name_en' => $nameEn !== null && $nameEn !== '' ? $nameEn : $nameBn,
            'version' => (int) $account->version + 1,
        ]);

        if ($changeNumber) {
            $account->forceFill(self::refColumns($number));
        }

        $account->save();

        Audit::record('core.ledger.payment_account.updated', $account,
            summary: __('money_accounts.audit.updated', ['name' => $account->name_bn], 'bn'),
            changes: ['before' => $old, 'after' => ['name_bn' => $account->name_bn, 'name_en' => $account->name_en, 'last4' => $account->account_ref_last4]]);

        return $account;
    }

    /** The encrypted number and its last 4 digits, or both empty. */
    public static function refColumns(?string $number): array
    {
        $digits = preg_replace('/\D/', '', (string) $number);

        if ($digits === '') {
            return ['account_ref_enc' => null, 'account_ref_last4' => null];
        }

        return ['account_ref_enc' => Crypt::encryptString($digits), 'account_ref_last4' => substr($digits, -4)];
    }

    /** The full number, read once on the detail page by the owner (audited by the caller). */
    public static function fullNumber(Account $account): ?string
    {
        $enc = $account->getAttribute('account_ref_enc');

        if (! $enc) {
            return null;
        }

        try {
            return Crypt::decryptString($enc);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Why this account cannot be archived, or null when it can (FR-M13.02-04, BR-M13.01-04). */
    public static function archiveRefusal(Account $account): ?string
    {
        if ($account->code === (string) CashbookSettings::get('main_cash') || $account->is_system) {
            return __('money_accounts.main_cash_locked');
        }

        $balance = $account->balance(LedgerReport::today());

        if ($balance !== 0) {
            return __('money_accounts.archive_has_balance', ['amount' => \App\Modules\Ledger\Support\Money::signed($balance)]);
        }

        return null;
    }

    /**
     * The kind of a payment account, from its subtype.
     */
    public static function kindOf(Account $account): string
    {
        return in_array($account->subtype, (array) CashbookSettings::get('kinds'), true) ? $account->subtype : 'cash';
    }

    /** Children of each parent among the given rows: parent id => list of rows (BR-M13.02-01 group totals). */
    public static function childrenOf(Collection|array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            if ($row['account']->parent_id) {
                $out[(string) $row['account']->parent_id][] = $row;
            }
        }

        return $out;
    }
}
