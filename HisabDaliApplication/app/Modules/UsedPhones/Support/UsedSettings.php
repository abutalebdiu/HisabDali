<?php

namespace App\Modules\UsedPhones\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M63.04 What a shop sets for its used phones, kept as businesses.settings
 * "used_phones" over config('hisabdali.used_phones.defaults'), and the fixed
 * limits. ask_paper: null = the shop was not asked yet (then nothing of a
 * seller's papers is kept). Added by hand (batch 38).
 */
final class UsedSettings
{
    private const START = ['ask_paper' => null, 'paper_months' => 24];

    private const FIXED = [
        'paper_months_range' => [1, 60],
        'warranty_days_max' => 365,
        'nid_lengths' => [10, 13, 17],
        'photo_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'photo_kb' => 6144,
        'photo_side' => 1400,
        'job_time' => '04:50',
        'per_page' => 30,
    ];

    /** @return array{ask_paper: ?bool, paper_months: int} */
    public static function of(Business $business): array
    {
        $start = array_replace(self::START, (array) config('hisabdali.used_phones.defaults'));
        $set = array_replace($start, array_intersect_key((array) (($business->settings ?? [])['used_phones'] ?? []), $start));
        [$least, $most] = self::get('paper_months_range');

        return ['ask_paper' => $set['ask_paper'] === null ? null : (bool) $set['ask_paper'], 'paper_months' => max($least, min($most, (int) $set['paper_months']))];
    }

    public static function get(string $key): mixed
    {
        return config('hisabdali.used_phones.'.$key, self::FIXED[$key] ?? null);
    }

    /** Does the shop keep who sold a phone to it? */
    public static function keepsPapers(Business $business): bool
    {
        return self::of($business)['ask_paper'] === true;
    }

    /** @param array<string, mixed> $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $old = self::of($row);
            $new = array_replace($old, array_intersect_key($values, $old));
            $row->forceFill(['settings' => ['used_phones' => $new] + (array) ($row->settings ?? [])])->save();
            $business->setRawAttributes($row->getAttributes(), true);
            $changes = Audit::compare($old, self::of($row));
            $changes === [] || Audit::record('commerce.phone_shop.used.settings', $row, summary: (string) __('used_phones.audit.settings', [], 'bn'), changes: $changes, business: $row);
        });
    }
}
