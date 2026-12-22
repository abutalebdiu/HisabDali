<?php

namespace App\Modules\CodRemits\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M18.07 After how many days money still with a carrier is late, for each
 * kind of carrier: set by the admin at /admin/cod_remits/settings and kept
 * as the settings row "cod_remits.settings" over the starting values of
 * config('hisabdali.cod_remits'). Added by hand (batch 16).
 */
final class CodRemitSettings
{
    public const KEY = 'cod_remits.settings';

    /** Kinds of carriers; agents come with M19.05. */
    public const KINDS = ['courier', 'own', 'agent', 'other'];

    /** Starting values of what the admin changes: days after which money is late. */
    public const EDITABLE = ['late_courier' => 7, 'late_own' => 1, 'late_agent' => 3, 'late_other' => 3];

    public const RANGE = [1, 90];

    /** Config only. */
    private const FIXED = [
        'number_prefix' => 'CR',
        'number_pad' => 6,
        'per_page' => 25,
        // Orders of one remit at most; the courier's file.
        'max_lines' => 300,
        'max_kb' => 5120,
        'max_rows' => 2000,
        'header_rows' => 30,
        // Last digits of a mobile that are enough beside the same amount.
        'mobile_digits' => 4,
        // Letters of a reason (least, most).
        'reason' => [3, 200],
        // Headings read as each column (lower case).
        'headers' => [
            'order' => ['order', 'order no', 'order no.', 'order id', 'order number', 'merchant order id', 'merchant order no', 'invoice', 'invoice no', 'invoice id', 'reference', 'ref', 'অর্ডার', 'অর্ডার নম্বর', 'অর্ডার নং'],
            'tracking' => ['tracking', 'tracking no', 'tracking no.', 'tracking id', 'tracking code', 'tracking number', 'consignment', 'consignment no', 'consignment id', 'cn', 'cn no', 'parcel id', 'কনসাইনমেন্ট', 'কনসাইনমেন্ট নম্বর', 'ট্র্যাকিং নম্বর'],
            'mobile' => ['mobile', 'mobile no', 'phone', 'phone no', 'phone number', 'customer phone', 'customer mobile', 'recipient phone', 'recipient mobile', 'recipient number', 'receiver phone', 'মোবাইল', 'মোবাইল নম্বর', 'ফোন'],
            'amount' => ['collected amount', 'collected', 'amount collected', 'cod', 'cod amount', 'cash collection', 'cash collected', 'collection', 'collected cod', 'amount', 'আদায়', 'আদায়ের টাকা', 'টাকা'],
            'charge' => ['charge', 'charges', 'total charge', 'total fee', 'delivery charge', 'delivery fee', 'fee', 'fees', 'courier charge', 'চার্জ', 'ডেলিভারি চার্জ'],
            // Added to the charge when the file has it in a column of its own.
            'cod_charge' => ['cod charge', 'cod fee', 'collection charge', 'collection fee', 'সিওডি চার্জ'],
        ],
        // Rows of the courier's own sums.
        'not_rows' => ['total', 'grand total', 'sub total', 'subtotal', 'মোট', 'সর্বমোট'],
    ];

    private static ?array $current = null;

    /** @return array<string, int> */
    public static function defaults(): array
    {
        return array_replace(self::EDITABLE, array_intersect_key((array) config('hisabdali.cod_remits'), self::EDITABLE));
    }

    /** @return array<string, int> */
    public static function all(): array
    {
        if (self::$current !== null) {
            return self::$current;
        }

        $saved = [];
        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet: the starting values.
        }

        return self::$current = array_replace(self::defaults(), array_intersect_key($saved, self::EDITABLE));
    }

    public static function get(string $key): mixed
    {
        return array_key_exists($key, self::EDITABLE) ? self::all()[$key] : config('hisabdali.cod_remits.'.$key, self::FIXED[$key] ?? null);
    }

    public static function lateDays(?string $kind): int
    {
        return (int) (self::all()['late_'.$kind] ?? self::all()['late_other']);
    }

    /** Use these values without the database (tests). Null goes back to the database. */
    public static function fake(?array $values = []): void
    {
        self::$current = $values === null ? null : array_replace(self::defaults(), array_intersect_key($values, self::EDITABLE));
    }

    /** @param array<string, int> $values */
    public static function save(array $values): void
    {
        DB::transaction(function () use ($values) {
            $old = self::all();
            $new = array_replace($old, array_intersect_key($values, self::EDITABLE));
            $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);
            self::$current = $new;
            $changes = [];

            foreach ($new as $key => $value) {
                if ((int) $old[$key] !== (int) $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }

            Audit::record('platform.cod_remit.settings.updated', $setting,
                summary: __('cod_remit.audit.settings', ['count' => Display::number(count($changes))], 'bn'), changes: $changes, business: false);
        });
    }
}
