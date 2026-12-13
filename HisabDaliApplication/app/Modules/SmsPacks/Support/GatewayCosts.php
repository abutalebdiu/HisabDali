<?php

namespace App\Modules\SmsPacks\Support;

use App\Models\Setting;
use App\Support\Audit\Audit;
use Throwable;

/**
 * M24.12 Gateway cost per SMS segment (platform settings sms.*):
 * cost_per_segment_nonmasking, cost_per_segment_masking (taka, 4 decimals)
 * and masking_monthly_fee (taka, 2 decimals). Saved as the settings row
 * "sms_packs.costs"; with no row the defaults of SmsPackSettings apply
 * (Plan/02 proposals until the Bulk SMS BD contract, OI-27).
 *
 * Costs are compared with pack prices in whole numbers: a cost in 1/10000
 * taka and a price in paisa × 100, so no rounding creeps in.
 */
final class GatewayCosts
{
    public const KEY = 'sms_packs.costs';

    public const FIELDS = ['cost_per_segment_nonmasking', 'cost_per_segment_masking', 'masking_monthly_fee'];

    /** @return array{cost_per_segment_nonmasking: string, cost_per_segment_masking: string, masking_monthly_fee: string} */
    public static function all(): array
    {
        $defaults = (array) SmsPackSettings::get('gateway_cost');
        $saved = [];

        try {
            $saved = (array) (Setting::query()->find(self::KEY)?->value ?? []);
        } catch (Throwable) {
            // No settings table yet: the defaults.
        }

        $out = [];
        foreach (self::FIELDS as $field) {
            $out[$field] = (string) ($saved[$field] ?? $defaults[$field] ?? '0');
        }

        return $out;
    }

    /** Cost of one non-masking segment in 1/10000 taka: "0.3500" → 3500. */
    public static function nonMaskingE4(): int
    {
        return self::e4(self::all()['cost_per_segment_nonmasking']);
    }

    public static function maskingE4(): int
    {
        return self::e4(self::all()['cost_per_segment_masking']);
    }

    /** "0.35" → 3500 (1/10000 taka). */
    public static function e4(string|int|float $taka): int
    {
        return (int) round(((float) $taka) * 10000);
    }

    /** A price per SMS in 1/10000 taka, from a pack price in paisa: 20000 paisa ÷ 500 = 4000 (৳0.40). */
    public static function pricePerSmsE4(int $pricePaisa, int $smsCount): int
    {
        return $smsCount > 0 ? intdiv($pricePaisa * 100, $smsCount) : 0;
    }

    /** True when the price per SMS is below the non-masking cost (MSG-M24.12-01). Exact: price × 100 < cost × count. */
    public static function belowCost(int $pricePaisa, int $smsCount): bool
    {
        return $smsCount > 0 && $pricePaisa * 100 < self::nonMaskingE4() * $smsCount;
    }

    /** 3500 → "0.3500" taka. */
    public static function e4ToTaka(int $e4): string
    {
        $sign = $e4 < 0 ? '-' : '';
        $e4 = abs($e4);

        return $sign.intdiv($e4, 10000).'.'.str_pad((string) ($e4 % 10000), 4, '0', STR_PAD_LEFT);
    }

    /** Store the admin's values (audited with old and new). */
    public static function save(array $values): void
    {
        $old = self::all();
        $new = [
            'cost_per_segment_nonmasking' => number_format((float) $values['cost_per_segment_nonmasking'], 4, '.', ''),
            'cost_per_segment_masking' => number_format((float) $values['cost_per_segment_masking'], 4, '.', ''),
            'masking_monthly_fee' => number_format((float) $values['masking_monthly_fee'], 2, '.', ''),
        ];

        $setting = Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $new]);

        $changes = [];
        foreach (self::FIELDS as $field) {
            if ((string) $old[$field] !== $new[$field]) {
                $changes[$field] = [$old[$field], $new[$field]];
            }
        }

        Audit::record('platform.billing.sms_cost.updated', $setting, summary: __('sms_packs.audit.costs_updated'), changes: $changes, business: false);
    }
}
