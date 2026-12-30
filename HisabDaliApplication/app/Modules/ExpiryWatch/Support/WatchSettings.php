<?php

namespace App\Modules\ExpiryWatch\Support;

use App\Models\Business;
use App\Modules\FeedGoods\Models\FeedGood;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M60.04 Days before the end at which a feed shop hears of a lot: the shop's
 * own (businesses.settings "expiry_watch") over config('hisabdali.expiry_watch')
 * over these. Added by hand (batch 37).
 */
final class WatchSettings
{
    public const KEY = 'expiry_watch';

    private const DEFAULTS = [
        // Days before the day on the packet, by kind of good.
        'days' => ['feed' => 15, 'medicine' => 60, 'vaccine' => 60, 'supplement' => 60],
        // One more word so many days before the end; 0 = none.
        'again_days' => 7,
        // The most days that can be typed.
        'days_max' => 365,
        // The tabs of the list: what ends within so many days.
        'within' => [30, 60, 90],
        // Lots on one page.
        'per_page' => 50,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.expiry_watch.'.$key, self::DEFAULTS[$key]);
    }

    /** @return array{days: array<string, int>, again_days: int} */
    public static function of(Business $business): array
    {
        $own = (array) data_get($business->settings, self::KEY, []);
        $days = [];

        foreach (FeedGood::EXPIRES as $kind) {
            $days[$kind] = max(0, (int) ($own['days'][$kind] ?? self::get('days')[$kind] ?? self::DEFAULTS['days'][$kind]));
        }

        return ['days' => $days, 'again_days' => max(0, (int) ($own['again_days'] ?? self::get('again_days')))];
    }

    /** @param array{days: array<string, int|string>, again_days: int|string} $values */
    public static function save(Business $business, array $values): void
    {
        DB::transaction(function () use ($business, $values) {
            $row = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings[self::KEY] = ['days' => array_map(intval(...), array_intersect_key($values['days'] + self::of($row)['days'], array_flip(FeedGood::EXPIRES))), 'again_days' => (int) $values['again_days']];
            $row->forceFill(['settings' => $settings])->save();
            $business->setRawAttributes($row->getAttributes(), true);
        });
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
