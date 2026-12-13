<?php

namespace App\Modules\CropUses\Support;

/**
 * M08.05 Other use of crop: settings. config('hisabdali.crop_uses.*') first,
 * then these defaults (batch 8 report, CONFIG block crop_uses).
 *
 *  - kinds: use_kind => movement type and debit account (BR-M08.05-01);
 *    'dims' says which dimensions the debit line carries: none, the
 *    voucher's cycle (landlord share) or the line's lot's cycle.
 *  - credit_account: produce stock 1210 (the item's own stock account is
 *    used; this is the fallback for the reports).
 *  - max_lines: a line per lot; within ledger.max_lines_per_entry.
 *  - notes: spoilage reason 5–200 characters, other notes up to 500.
 *  - seed_suffix / seed_category: the seed item made for seed_kept.
 */
final class CropUseSettings
{
    public const DEFAULTS = [
        'kinds' => [
            'own_use' => ['movement' => 'own_use_out', 'account' => '3020', 'dims' => 'none'],
            'seed_kept' => ['movement' => 'seed_keep_out', 'account' => '1200', 'dims' => 'none'],
            'landlord_share' => ['movement' => 'landlord_share_out', 'account' => '5175', 'dims' => 'voucher'],
            'donation' => ['movement' => 'donation_out', 'account' => '5240', 'dims' => 'lot'],
            'spoilage' => ['movement' => 'damage_out', 'account' => '5230', 'dims' => 'lot'],
        ],
        'seed_in_movement' => 'seed_keep_in',
        'credit_account' => '1210',
        'max_lines' => 30,
        'blank_rows' => 2,
        'spoilage_reason' => [5, 200],
        'notes_max' => 500,
        'seed_suffix' => ' (বীজ)',
        'seed_category' => 'seed',
        'default_unit' => 'maund',
        'per_page' => 25,
        'export_max_rows' => 5000,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.crop_uses.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_keys((array) self::get('kinds'));
    }

    /** @return array{movement: string, account: string, dims: string} */
    public static function kind(string $kind): array
    {
        $row = (array) (self::get('kinds')[$kind] ?? self::DEFAULTS['kinds'][$kind] ?? []);

        return ['movement' => (string) ($row['movement'] ?? ''), 'account' => (string) ($row['account'] ?? ''), 'dims' => (string) ($row['dims'] ?? 'none')];
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = (array) self::get($key);

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }
}
