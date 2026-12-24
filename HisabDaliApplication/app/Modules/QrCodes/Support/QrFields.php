<?php

namespace App\Modules\QrCodes\Support;

use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Models\QrShowSetting;

/**
 * M35.02 What the owner can switch on and off on a public page. What is not
 * in this list is never offered: money, dues, cost price, buyers, suppliers,
 * whole paper numbers, the exact plot. The name, "checked by HisabDali or
 * not" of a business and the note that a lot was bought are always shown, so
 * that nobody can look more checked than they are. Added by hand (batch 18).
 */
final class QrFields
{
    /** kind => field => shown before the owner decides. */
    public const FIELDS = [
        QrCode::BUSINESS => ['kind' => true, 'area' => true, 'since' => true, 'shop' => true, 'papers' => false, 'papers_day' => false, 'mobile' => false, 'address' => false, self::SALON_PRICES => false, self::MOSQUE_ACCOUNTS => false],
        QrCode::ASSET => ['kind' => true, 'owner' => true, 'area' => false, 'papers' => true, 'papers_day' => false, 'mobile' => false],
        QrCode::LOT => ['variety' => true, 'grade' => true, 'area' => true, 'harvest' => true, 'pesticide' => false, 'farm_name' => false],
    ];

    /** Only the owner switches these: core.qr.contact.update. */
    public const PRIVATE = ['mobile', 'address'];

    /** Shown only while the owner's agreement is in force (QrConsents). */
    public const FARM_NAME = 'farm_name';

    /** Batch 26 (M42.01): services and prices of a salon; only offered while M42 is on. */
    public const SALON_PRICES = 'salon_prices';

    /** Batch 30 (M48.06): the accounts of a mosque by month; only offered while M48 is on. */
    public const MOSQUE_ACCOUNTS = 'mosque_accounts';

    /** @return array<string, bool> */
    public static function starts(string $kind): array
    {
        $set = array_intersect_key((array) (((array) QrSettings::get('starts'))[$kind] ?? []), self::FIELDS[$kind]);

        return array_map(boolval(...), array_replace(self::FIELDS[$kind], $set));
    }

    /** As the owner decided for every code of the kind. @return array<string, bool> */
    public static function usual(string $businessId, string $kind): array
    {
        $saved = QrShowSetting::withoutGlobalScope('business')->where('business_id', $businessId)->where('kind', $kind)->first()?->shows;

        return self::over(self::starts($kind), $saved);
    }

    /** What this code shows now: its own switches, else those of its kind. @return array<string, bool> */
    public static function of(QrCode $code): array
    {
        return $code->shows === null ? self::usual((string) $code->business_id, $code->kind) : self::over(self::starts($code->kind), $code->shows);
    }

    /**
     * The ticked fields of a form as switches. The private ones stay as they
     * were for somebody who may not change them.
     *
     * @param  list<string>  $ticked
     * @param  array<string, bool>  $before
     * @return array<string, bool>
     */
    public static function fromForm(string $kind, array $ticked, array $before, bool $mayPrivate): array
    {
        $out = [];

        foreach (array_keys(self::FIELDS[$kind]) as $field) {
            $out[$field] = in_array($field, self::PRIVATE, true) && ! $mayPrivate ? (bool) ($before[$field] ?? false) : in_array($field, $ticked, true);
        }

        return $out;
    }

    /** @return array<string, bool> */
    private static function over(array $base, ?array $saved): array
    {
        return array_replace($base, array_map(boolval(...), array_intersect_key((array) $saved, $base)));
    }
}
