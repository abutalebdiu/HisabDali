<?php

namespace App\Modules\Ledger\Support;

use App\Models\Account;
use App\Models\Business;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Accounts a business makes for itself: another cash box, a bank account,
 * a mobile wallet (M13.01, later M13.02) and own income or expense
 * headings (M04.04). The code is the next free one in the kind's range
 * (BR-M13.01-03, BR-M04.04-01), taken under a row lock on the business so
 * two people adding at once get different codes. A code is never reused,
 * even after the account is archived.
 *
 * Ranges: config hisabdali.ledger.custom_ranges.
 */
class OwnAccounts
{
    /** kind => [account_type, subtype, parent template code, payment account, heading] */
    public const KINDS = [
        'cash' => ['asset', 'cash', '1010', true, false],
        'bank' => ['asset', 'bank', '1020', true, false],
        'mobile_wallet' => ['asset', 'mobile_wallet', null, true, false],
        'income' => ['income', 'income', null, false, true],
        'expense' => ['expense', 'expense', null, false, true],
    ];

    /** The next free code of a kind for this business, or null when the range is full (MSG-M04.04-03). */
    public static function nextCode(Business|string $business, string $kind): ?string
    {
        [$from, $to] = LedgerSettings::range('custom_ranges.'.$kind);
        $businessId = $business instanceof Business ? $business->getKey() : $business;

        $used = Account::withoutGlobalScope('business')->where('business_id', $businessId)
            ->whereRaw('length(code) = ?', [strlen((string) $from)])
            ->whereBetween('code', [(string) $from, (string) $to])
            ->pluck('code')->map(fn ($c) => (int) $c)->all();

        $next = $used === [] ? $from : max($used) + 1;

        return $next <= $to ? (string) $next : null;
    }

    /**
     * Make an own account. Returns null when the range is full.
     *
     * @throws \InvalidArgumentException for an unknown kind
     */
    public static function create(Business $business, string $kind, string $nameBn, ?string $nameEn = null, ?string $userId = null): ?Account
    {
        if (! isset(self::KINDS[$kind])) {
            throw new \InvalidArgumentException("Unknown account kind: {$kind}");
        }

        [$type, $subtype, $parentCode, $payment, $heading] = self::KINDS[$kind];

        return DB::transaction(function () use ($business, $kind, $type, $subtype, $parentCode, $payment, $heading, $nameBn, $nameEn, $userId) {
            // Row lock on the business: concurrent adds get different codes (M04.04 edge case).
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            $code = self::nextCode($business, $kind);

            if ($code === null) {
                return null;
            }

            $parentId = $parentCode === null ? null : Account::withoutGlobalScope('business')
                ->where('business_id', $business->getKey())->where('code', $parentCode)->value('id');

            $account = new Account(['name_bn' => $nameBn, 'name_en' => $nameEn !== null && $nameEn !== '' ? $nameEn : $nameBn]);
            $account->forceFill([
                'business_id' => $business->getKey(),
                'code' => $code,
                'account_type' => $type,
                'subtype' => $subtype,
                'parent_id' => $parentId,
                'normal_balance' => Account::normalBalanceFor($type, $subtype),
                'is_payment_account' => $payment,
                'is_category' => $heading,
                'is_system' => false,
                'requires_party' => false,
                'sort' => (int) $code,
                'created_by' => $userId,
            ])->save();

            Audit::record($heading ? 'core.ledger.category.created' : 'core.ledger.account.created', $account,
                summary: __('ledger.audit.created', ['name' => $account->name_bn, 'code' => $code], 'bn'),
                meta: ['kind' => $kind, 'source' => 'business'], business: $business);

            return $account;
        });
    }

    /**
     * Is there an active account of this type with the same name in the
     * business (MSG-M04.04-04)? Case and extra spaces are ignored.
     */
    public static function nameTaken(Business|string $business, string $type, string $name, ?string $exceptId = null): bool
    {
        $normal = mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));

        return Account::withoutGlobalScope('business')
            ->where('business_id', $business instanceof Business ? $business->getKey() : $business)
            ->where('account_type', $type)
            ->where('status', Account::ACTIVE)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->get(['id', 'name_bn', 'name_en'])
            ->contains(fn (Account $a) => in_array($normal, [mb_strtolower(trim($a->name_bn)), mb_strtolower(trim($a->name_en))], true));
    }
}
