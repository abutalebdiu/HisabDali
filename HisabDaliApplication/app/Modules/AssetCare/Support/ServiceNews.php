<?php

namespace App\Modules\AssetCare\Support;

use App\Models\Business;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\Notifications\Support\Notify;
use Illuminate\Support\Facades\Log;

/**
 * M33.03 The daily job for km and hours: a service whose km are reached is
 * told once, though its day has not come. The days themselves are told by
 * the job of 07:00 (Operations\Support\ReminderJob), so nothing is said here
 * about them. Added by hand (batch 21).
 */
final class ServiceNews
{
    /** @return array{told: int, businesses: int} */
    public static function run(): array
    {
        $sum = ['told' => 0, 'businesses' => 0];

        AssetService::withoutGlobalScope('business')->active()->whereNotNull('next_total')
            ->where(fn ($q) => $q->whereNull('told_total')->orWhereColumn('told_total', '!=', 'next_total'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('asset_readings as r')->whereColumn('r.asset_id', 'asset_services.asset_id')->whereColumn('r.kind', 'asset_services.run_kind')
                ->whereNull('r.cancelled_at')->whereColumn('r.total', '>=', 'asset_services.next_total'))
            ->with('asset')->orderBy('business_id')->get()->groupBy('business_id')
            ->each(function ($services, string $businessId) use (&$sum) {
                // One business that fails does not hold up the others.
                try {
                    $told = self::tell($businessId, $services);
                    $sum['told'] += $told;
                    $sum['businesses'] += $told > 0 ? 1 : 0;
                } catch (\Throwable $e) {
                    report($e);
                    Log::warning('asset_care.news failed', ['business_id' => $businessId, 'error' => $e->getMessage()]);
                }
            });

        return $sum;
    }

    /** @param \Illuminate\Support\Collection<int, AssetService> $services */
    private static function tell(string $businessId, $services): int
    {
        $business = Business::query()->where('status', 'active')->find($businessId);

        if ($business === null) {
            return 0;
        }

        $meters = Readings::meters($services->pluck('asset_id')->map(fn ($id) => (string) $id)->unique()->values()->all());
        $told = 0;
        // Whole numbers are written without ".00".
        $plain = fn (float $n) => floor($n) === $n ? (int) $n : $n;

        foreach ($services as $service) {
            $meter = $meters[(string) $service->asset_id][$service->run_kind] ?? null;

            // A reading that was reached on an earlier meter only, or taken away since.
            if ($meter === null || $meter['total'] < $service->next_total) {
                continue;
            }

            Notify::send($business, null, 'asset.service_due', [
                'title_key' => 'schedules.news.service_title',
                'body_key' => 'asset_care.news.'.$service->run_kind,
                'who' => $service->asset->label(),
                'what' => $service->name,
                'now' => $plain($meter['value']),
                'next' => $plain(max(0.0, round($service->next_total - $meter['carried'], 1))),
                '_dedupe' => $service->getKey().':run:'.$service->next_total,
                '_push_dedupe' => $businessId.':asset.service_due:'.AssetCareSettings::today(),
                '_subject_type' => 'asset_service',
                '_subject_id' => (string) $service->getKey(),
            ], route('panel.asset_services.show', $service, false));
            $service->forceFill(['told_total' => $service->next_total])->save();
            $told++;
        }

        return $told;
    }
}
