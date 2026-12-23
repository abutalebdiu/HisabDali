<?php

namespace App\Modules\Sellers\Support;

/**
 * M15.01 to M15.03 and M24.05 settings from config('hisabdali.sellers.*'),
 * with the batch 10 defaults below used for a key that is not there.
 * Added by hand.
 */
final class SellerSettings
{
    public const DEFAULTS = [
        // The module switch every seller page needs (M31.03).
        'module' => 'M15',
        // What each kind of seller must give: private papers (sellers.papers.*) and licence types (M15.02).
        // A farmer or a person takes the short step: photo and NID only.
        'kinds' => [
            'farmer' => ['papers' => ['photo', 'nid_front', 'nid_back'], 'licences' => []],
            'person' => ['papers' => ['photo', 'nid_front', 'nid_back'], 'licences' => []],
            'shop' => ['papers' => ['photo', 'nid_front', 'nid_back'], 'licences' => ['trade']],
            'supplier' => ['papers' => ['photo', 'nid_front', 'nid_back', 'tin'], 'licences' => ['trade']],
            'factory' => ['papers' => ['photo', 'nid_front', 'nid_back', 'tin'], 'licences' => ['trade']],
        ],
        // Starting kind by business type; any other type starts as "shop".
        'kind_by_type' => ['supplier' => 'supplier', 'farm' => 'farmer', 'poultry' => 'farmer', 'dairy' => 'farmer', 'cattle' => 'farmer', 'fish' => 'farmer', 'factory' => 'factory'],
        'number_prefix' => 'SE',
        'number_pad' => 5,
        // Bangladesh NID numbers have 10 (smart card), 13 or 17 digits.
        'nid_lengths' => [10, 13, 17],
        // The consent text the seller ticks; a new version asks again at the next submit.
        'consent_version' => '2026-12',
        // Private papers: encrypted on this disk; a replaced file is deleted after paper_keep_days.
        'paper_disk' => 'local',
        'paper_max_kb' => 5120,
        'paper_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'paper_keep_days' => 90,
        // Admin reasons, characters.
        'reason' => [5, 500],
        // Full NID and mobile on the admin page only after a fresh authenticator code.
        'reveal_needs_code' => true,

        // M15.02: remind this many days before a licence ends, and the longest licence we accept, years.
        'licence_remind_days' => [30, 7, 1],
        'licence_max_years' => 10,
        // M34 document type of a licence paper; any other type is kept as "other" with its name as title.
        'document_kinds' => ['trade' => 'trade_license', 'pesticide' => 'pesticide_license', 'seed' => 'seed_license', 'fertilizer' => 'fertilizer_license', 'drug' => 'drug_license'],
        // Buying wholesale in this licence type needs the buyer's own licence of this scale (M17 asks Licences::mayBuyWholesale).
        'wholesale_buyer_scale' => ['pesticide' => 'retail'],
        'job_time' => '07:20',

        // M24.05: closed online until an active "needs a licence" rule for the category has legal permission (G3).
        // Categories the admin marks "restricted" (M04.02) are closed the same way.
        'closed_categories' => ['pesticide', 'seed', 'fertilizer', 'medicine'],

        // M15.03 store page.
        'about_max' => 1000,
        'reserved_slugs' => ['admin', 'api', 'panel', 'shop', 'store', 'stores', 'hisabdali', 'help', 'support', 'login', 'new', 'edit'],
        'image_max_kb' => 3072,
        'image_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'image_max_side' => 6000,
        // Longest side after we shrink it, pixels.
        'logo_side' => 400,
        'cover_side' => 1600,
        'web_rate_per_minute' => 60,
        'per_page' => 20,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.sellers.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** @return list<string> */
    public static function papersFor(string $kind): array
    {
        return array_values((array) (((array) self::get('kinds'))[$kind]['papers'] ?? []));
    }

    /** @return list<string> licence types this kind of seller must have */
    public static function licencesFor(string $kind): array
    {
        return array_values((array) (((array) self::get('kinds'))[$kind]['licences'] ?? []));
    }

    /** @return array{0: int, 1: int} */
    public static function reason(): array
    {
        $value = array_values((array) self::get('reason'));

        return [(int) ($value[0] ?? 5), (int) ($value[1] ?? 500)];
    }
}
