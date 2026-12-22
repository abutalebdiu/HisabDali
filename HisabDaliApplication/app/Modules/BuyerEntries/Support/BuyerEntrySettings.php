<?php

namespace App\Modules\BuyerEntries\Support;

/** M17.06 settings: config('hisabdali.buyer_entries.<key>'). Added by hand (batch 13). */
final class BuyerEntrySettings
{
    public const DEFAULTS = [
        'expense_accounts' => ['5290'],
        'refund_accounts' => ['4090'],
        'new_item_category' => 'other',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.buyer_entries.'.$key, self::DEFAULTS[$key] ?? null);
    }
}
