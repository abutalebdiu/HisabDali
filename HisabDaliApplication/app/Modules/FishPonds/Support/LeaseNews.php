<?php

namespace App\Modules\FishPonds\Support;

use App\Models\Business;
use App\Modules\FishPonds\Models\FishLease;
use App\Modules\Notifications\Support\Notify;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** M85.01 A word in the app when the lease of a pond ends within 30 days, once for each lease. No sum and no name of the owner in it. Added by hand (batch 47). */
final class LeaseNews
{
    public const TYPE = 'fish.lease_end';

    /** @return int leases told */
    public static function run(?string $today = null): int
    {
        $today ??= PondSettings::today();
        $told = 0;

        FishLease::query()->withoutGlobalScope('business')->running()->whereNull('end_told_on')->whereBetween('to_on', [$today, CarbonImmutable::parse($today)->addDays((int) PondSettings::get('end_days'))->toDateString()])->with('ponds.unit.asset')->orderBy('id')->chunkById(100, function ($leases) use (&$told, $today) {
            $businesses = Business::query()->whereIn('id', $leases->pluck('business_id'))->whereNotIn('status', ['suspended', 'closed'])->get()->keyBy('id');

            foreach ($leases as $lease) {
                $business = $businesses[$lease->business_id] ?? null;

                if ($business === null) {
                    continue;
                }

                try {
                    DB::transaction(function () use ($business, $lease, $today, &$told) {
                        Notify::send($business, null, self::TYPE, ['title_key' => 'fish_leases.news.title', 'body_key' => 'fish_leases.news.body', 'ponds' => $lease->pondNames(), 'date' => CarbonImmutable::parse($lease->to_on->toDateString()), '_dedupe' => $lease->getKey().':end'], route('panel.fish_leases.show', $lease, false));
                        $lease->forceFill(['end_told_on' => $today])->save();
                        $told++;
                    });
                } catch (Throwable $e) {
                    report($e);
                }
            }
        });

        return $told;
    }
}
