<?php

namespace App\Modules\Ledger\Support;

use App\Models\Account;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Accounts a bought thing may stand on: the fixed asset accounts, without 1490 (what assets have lost) and without
 * 1420 (a security deposit is money that comes back, not a thing bought; Depreciation leaves both out as well).
 * Added by hand (batch 26).
 */
final class AssetAccounts
{
    public const SUBTYPE = 'fixed_asset';

    /** Fixed asset accounts nothing is bought on. */
    public const NOT_BOUGHT = ['1490', '1420'];

    /** @param  list<string>  $keep  ids that stay offered: the ones an old entry already stands on, when it is corrected */
    public static function query(string $businessId, array $keep = []): Builder
    {
        return Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('status', Account::ACTIVE)->where('subtype', self::SUBTYPE)
            ->where(fn (Builder $q) => $q->whereNotIn('code', self::NOT_BOUGHT)->when($keep !== [], fn (Builder $w) => $w->orWhereIn('id', $keep)))
            ->orderBy('code');
    }

    /** @param  list<string>  $keep */
    public static function rule(string $businessId, array $keep = []): Exists
    {
        return Rule::exists('accounts', 'id')->where('business_id', $businessId)->where('status', Account::ACTIVE)->where('subtype', self::SUBTYPE)
            ->where(fn ($q) => $q->whereNotIn('code', self::NOT_BOUGHT)->when($keep !== [], fn ($w) => $w->orWhereIn('id', $keep)));
    }

    /** Asset accounts an entry already stands on. @return list<string> */
    public static function ofVoucher(string $voucherId): array
    {
        return DB::table('voucher_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.voucher_id', $voucherId)
            ->where('a.subtype', self::SUBTYPE)->distinct()->pluck('a.id')->map(fn ($id) => (string) $id)->all();
    }
}
