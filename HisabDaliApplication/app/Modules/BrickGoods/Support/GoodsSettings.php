<?php

namespace App\Modules\BrickGoods\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M72.04 Numbers of the pages of sorted bricks (config hisabdali.brick_goods) and what a kiln reckons a thousand good bricks at. No price and no worth is proposed. Added by hand (batch 43). */
final class GoodsSettings
{
    private const FIXED = [
        // Sortings on a page of the list.
        'per_page' => 30,
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.brick_goods.'.$key) ?? self::FIXED[$key];
    }

    /** Paisa for a thousand good bricks that the kiln typed itself, or null: then the cost report of the season says it. */
    public static function ownWorth(Business $b): ?int
    {
        $paisa = data_get($b->settings, 'brick.worth_paisa');

        return is_int($paisa) && $paisa > 0 ? $paisa : null;
    }

    public static function setWorth(Business $b, ?int $paisa): void
    {
        DB::transaction(function () use ($b, $paisa) {
            $row = Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($row->settings) ? $row->settings : [];
            $settings['brick'] = ['worth_paisa' => $paisa] + (array) ($settings['brick'] ?? []);
            $row->forceFill(['settings' => $settings])->save();
            $b->setRawAttributes($row->getAttributes(), true);
            // The sum stays out: what a brick costs is not for everybody who may read the log.
            Audit::record('commerce.brick.stock.worth_set', $b, summary: (string) __('brick_goods.audit.'.($paisa === null ? 'worth_report' : 'worth_own'), [], 'bn'), business: $b);
        });
    }
}
