<?php

namespace App\Modules\VehicleIncidents\Support;

use App\Models\Business;
use App\Modules\Notifications\Support\Notify;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M37.06 The last day to pay a fine comes near: a notice in the app some
 * days before, on the day, and once when it is over. The steps are days
 * left, not dates of the job, so a day the server was off is made up for,
 * and each step is told once. A fine that is settled, or whose sum is
 * written as paid or due, is not told about. Added by hand (batch 24).
 */
final class FineNews
{
    /** @return int fines told about */
    public static function run(): int
    {
        $steps = array_map('intval', (array) IncidentSettings::get('remind_days'));
        $today = CarbonImmutable::parse(IncidentSettings::today());

        if ($steps === []) {
            return 0;
        }

        $told = 0;
        $fines = VehicleIncident::query()->withoutGlobalScope('business')->where('state', VehicleIncident::OPEN)
            ->whereBetween('deadline_on', [$today->subDays((int) IncidentSettings::get('remind_over_days'))->toDateString(), $today->addDays(max(0, max($steps)))->toDateString()])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('business_modules')->whereColumn('business_modules.business_id', 'vehicle_incidents.business_id')->where('module', 'M37')->where('enabled', true))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vehicle_incident_money as m')->join('vouchers as v', 'v.id', '=', 'm.voucher_id')->whereColumn('m.vehicle_incident_id', 'vehicle_incidents.id')->where('m.kind', VehicleIncidentMoney::COST)->where('m.what', 'fine')->where('v.status', 'posted'));

        foreach ($fines->with('vehicle')->lazyById(200) as $fine) {
            $left = (int) $today->diffInDays(CarbonImmutable::parse($fine->deadline_on->toDateString()), false);
            $reached = array_filter($steps, fn (int $step) => $left <= $step);

            if ($reached === []) {
                continue;
            }

            try {
                $told += DB::transaction(fn () => self::tell($fine, $left, min($reached))) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }

    private static function tell(VehicleIncident $fine, int $left, int $step): bool
    {
        $business = Business::query()->whereNotIn('status', ['suspended', 'closed'])->find($fine->business_id);

        if ($business === null) {
            return false;
        }

        $key = $left < 0 ? 'fine_over' : ($left === 0 ? 'fine_today' : 'fine_soon');
        $texts = [];

        foreach (['bn', 'en'] as $locale) {
            $texts['title'][$locale] = __('vehicle_incidents.news.fine_title', [], $locale);
            $texts['body'][$locale] = DriverNews::in($locale, fn () => __('vehicle_incidents.news.'.$key, ['what' => Incidents::label($fine), 'day' => Display::date($fine->deadline_on), 'left' => Display::number($left)]));
        }

        return Notify::send($business, null, 'transport.fine', $texts + ['_dedupe' => $fine->getKey().':'.$fine->deadline_on->toDateString().':'.$step], route('panel.vehicle_incidents.show', $fine, absolute: false)) > 0;
    }
}
