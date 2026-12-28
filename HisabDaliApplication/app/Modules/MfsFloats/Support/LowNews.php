<?php

namespace App\Modules\MfsFloats\Support;

use App\Models\Business;
use App\Modules\MfsFloats\Models\MfsFloat;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Reports\Support\ModuleSwitch;
use Illuminate\Support\Facades\DB;

/**
 * M65.05 One notice in the app when a float or the drawer falls below its
 * limit, without the sum, and not again until it was above it once. No SMS.
 * Added by hand (batch 39).
 */
final class LowNews
{
    /** Quick to say no: a business without a drawer row is no agent. */
    public static function watched(string $businessId): bool
    {
        return DB::table('mfs_drawers')->where('business_id', $businessId)->exists();
    }

    /** How many notices went out. */
    public static function look(string $businessId): int
    {
        $business = Business::query()->find($businessId);
        $low = $business === null || ! ModuleSwitch::on($business, 'M65') ? [] : DB::transaction(function () use ($business) {
            $drawer = Drawer::of($business, lock: true);
            $rows = [$drawer, ...MfsFloat::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', MfsFloat::OPEN)->orderBy('id')->lockForUpdate()->get()->all()];
            $sums = FloatBook::balances((string) $business->getKey(), array_map(fn ($r) => (string) $r->account_id, $rows));
            $new = [];

            foreach ($rows as $row) {
                $isLow = $row->low_paisa !== null && $sums[(string) $row->account_id] < $row->low_paisa;

                if ($isLow && $row->told_at === null) {
                    $row->forceFill(['told_at' => now()])->save();
                    $new[] = $row;
                } elseif (! $isLow && $row->told_at !== null) {
                    $row->forceFill(['told_at' => null])->save();
                }
            }

            return $new;
        });

        foreach ($low as $row) {
            $name = fn (string $locale) => $row instanceof MfsFloat ? (string) $row->name : (string) __('mfs_floats.drawer', [], $locale);
            $texts = []; // told_at under the lock is what keeps it at one

            foreach (['bn', 'en'] as $locale) {
                $texts['title'][$locale] = __('mfs_floats.notice.title', ['name' => $name($locale)], $locale);
                $texts['body'][$locale] = __('mfs_floats.notice.body', [], $locale);
            }

            Notify::send($business, null, 'mfs.low', $texts, route('panel.mfs_floats.index', absolute: false));
        }

        return count($low);
    }
}
