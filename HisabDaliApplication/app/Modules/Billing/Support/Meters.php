<?php

namespace App\Modules\Billing\Support;

use App\Models\Business;
use App\Modules\Billing\Models\BillingMeter;
use App\Modules\Billing\Models\BillingMeterCount;
use App\Modules\Billing\Models\BillingPlan;
use App\Modules\Billing\Models\BusinessSubscription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M32.02 Add-ons by use: the daily count and what a month comes to. Added
 * by hand.
 *
 *  - snapshot(): once a day (23:45) writes how many people, outlets and
 *    vehicles every billed business has, zeros too, so a month can be
 *    charged by its highest number or by its days;
 *  - usage(): the units of one add-on to charge for one month: above the
 *    free number of the plan (or of the add-on), and only for days after the
 *    trial;
 *  - preview(): the same for the running month, for the owner's page.
 * Nothing is counted while the fee system or the add-on is off.
 */
final class Meters
{
    /** @return Collection<int, BillingMeter> */
    public static function enabled(): Collection
    {
        return FeeSettings::enabled() ? BillingMeter::query()->enabled()->orderBy('sort')->get() : new Collection;
    }

    /** Write today's numbers. Running it again the same day replaces them. Returns how many rows. */
    public static function snapshot(?CarbonInterface $day = null): int
    {
        $meters = self::enabled();

        if ($meters->isEmpty()) {
            return 0;
        }

        $day = ($day ?? BillingSettings::today())->toDateString();
        $written = 0;

        BusinessSubscription::query()
            ->where('status', '!=', BusinessSubscription::CLOSED)
            ->with('business:id,type')
            ->chunkById(500, function ($rows) use ($meters, $day, &$written) {
                foreach ($meters as $meter) {
                    $ids = $rows->filter(fn ($r) => $r->business && $meter->countsFor($r->business->type))
                        ->map(fn ($r) => (string) $r->business_id)->values()->all();
                    $counts = MeterCounters::counts($meter->key, $ids);
                    $now = now();

                    $insert = array_map(fn (string $id) => [
                        'id' => (string) Str::uuid7(), 'business_id' => $id, 'meter_key' => $meter->key, 'day' => $day,
                        'units' => $counts[$id] ?? 0, 'created_at' => $now, 'updated_at' => $now,
                    ], $ids);

                    if ($insert !== []) {
                        DB::table('billing_meter_counts')->upsert($insert, ['business_id', 'meter_key', 'day'], ['units', 'updated_at']);
                        $written += count($insert);
                    }
                }
            });

        return $written;
    }

    /** Free units of this add-on for a business on this plan. */
    public static function free(BillingMeter $meter, ?BillingPlan $plan): int
    {
        $included = (array) ($plan?->included ?? []);

        return (int) ($included[$meter->key] ?? $meter->free_units);
    }

    /** Units to charge for the calendar month that $month is in. */
    public static function usage(BusinessSubscription $row, BillingMeter $meter, ?BillingPlan $plan, CarbonImmutable $month): float
    {
        $start = $month->startOfMonth();
        $trialEnd = $row->trial_ends_on?->toDateString();

        $daily = BillingMeterCount::query()
            ->where('business_id', $row->business_id)
            ->where('meter_key', $meter->key)
            ->whereBetween('day', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            // The trial is free, add-ons too.
            ->when($trialEnd !== null, fn ($q) => $q->where('day', '>', $trialEnd))
            ->orderBy('day')
            ->get()
            ->mapWithKeys(fn (BillingMeterCount $c) => [$c->day->toDateString() => $c->units])
            ->all();

        return InvoiceMath::units($daily, self::free($meter, $plan), $meter->basis, $start->toDateString());
    }

    /**
     * The add-ons of one business as they stand now, for the owner's page.
     *
     * @return list<array{meter: BillingMeter, now: int, free: int, extra: int}>
     */
    public static function preview(Business $business, ?BillingPlan $plan): array
    {
        return self::enabled()
            ->filter(fn (BillingMeter $m) => $m->countsFor($business->type))
            ->map(function (BillingMeter $m) use ($business, $plan) {
                $now = MeterCounters::count($m->key, (string) $business->getKey());
                $free = self::free($m, $plan);

                return ['meter' => $m, 'now' => $now, 'free' => $free, 'extra' => max(0, $now - $free)];
            })->values()->all();
    }
}
