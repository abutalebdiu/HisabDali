<?php

namespace App\Modules\DishUses\Support;

use App\Models\Business;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** M82.03 "রেসিপি ধরে কাঁচামাল কাটা": businesses.settings "rest_uses" => cut. On from the start, since without a recipe it does nothing. Added by hand (batch 46). */
final class CutSetting
{
    public static function on(Business $b): bool
    {
        return (bool) data_get($b->settings ?? [], 'rest_uses.cut', true);
    }

    /** Holds for bills from now on; what waits stays. */
    public static function set(Business $b, bool $on): void
    {
        DB::transaction(function () use ($b, $on) {
            $row = Business::query()->whereKey($b->getKey())->lockForUpdate()->firstOrFail();

            if (self::on($row) !== $on) {
                $row->forceFill(['settings' => ['rest_uses' => ['cut' => $on]] + (array) ($row->settings ?? [])])->save();
                Audit::record('service.restaurant.dish.setting', $row, summary: (string) __('dish_uses.audit.'.($on ? 'on' : 'off'), [], 'bn'), business: $row);
            }

            $b->setRawAttributes($row->getAttributes(), true);
        });
    }
}
