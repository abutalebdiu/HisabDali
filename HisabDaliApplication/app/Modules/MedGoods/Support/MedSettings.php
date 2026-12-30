<?php

namespace App\Modules\MedGoods\Support;

use App\Models\Business;

/** M83.01, M83.03 Settings from config('hisabdali.med_goods.*'), with these values until that block is there; code reads them only through here. Added by hand (batch 46). */
final class MedSettings
{
    public const DEFAULTS = [
        // Rows of one paste, and how many pieces a strip or strips a box may have.
        'paste_max' => 500,
        'pack_max' => 1000,
        // Medicines a search shows, and other brands under one strength and form.
        'search_most' => 30,
        'brands_most' => 20,
        // Batch and expiry on the receipt of the counter: off until the shop turns it on (businesses.settings pos_receipt_lots).
        'receipt_lots' => false,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.med_goods.'.$key) ?? self::DEFAULTS[$key];
    }

    public static function receiptLots(Business $b): bool
    {
        return (bool) (($b->settings ?? [])['pos_receipt_lots'] ?? self::get('receipt_lots'));
    }
}
