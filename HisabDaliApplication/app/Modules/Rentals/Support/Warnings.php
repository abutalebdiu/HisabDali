<?php

namespace App\Modules\Rentals\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Models\Operation;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\DailyDeposits\Models\DailyDay;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Vehicles\Support\VehiclePapers;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M39.01 What to look at before a vehicle is rented out for a time: said,
 * never refused, because the person knows more than the books. A driver has
 * the vehicle on these days, it is on a trip, it is in repair or a service
 * falls due, a paper ends before it is back, the driver of the rental is
 * taken or his licence ends. Reads only. Added by hand (batch 24).
 */
final class Warnings
{
    /** Words for people, in the language of the page. @return list<string> */
    public static function of(Business $business, Asset $vehicle, CarbonImmutable $from, CarbonImmutable $to, ?Driver $driver = null, ?string $exceptId = null): array
    {
        $id = (string) $vehicle->getKey();
        [$first, $last] = [Rentals::day($from), Rentals::day($to)];
        $look = min($last, CarbonImmutable::parse($first)->addDays((int) RentalSettings::get('warn_days') - 1)->toDateString());

        return array_values(array_filter([
            self::duty($business, $id, $first, $look),
            self::trip($business, $id, $first, $last),
            ...self::repair($business, $id, $first, $last),
            ...self::papers($business, $vehicle, $last),
            ...($driver === null ? [] : self::driver($business, $driver, $from, $to, $last, $exceptId)),
        ]));
    }

    /** Who has the vehicle for the daily deposit on these days. */
    private static function duty(Business $business, string $id, string $first, string $last): ?string
    {
        $days = array_filter(array_map(fn ($duties) => $duties->where('asset_id', $id), Duties::week((string) $business->getKey(), $first, $last)), fn ($duties) => $duties->isNotEmpty());

        if ($days === []) {
            return null;
        }

        return (string) __(count($days) > 1 ? 'rentals.warnings.duties' : 'rentals.warnings.duty', [
            'name' => collect($days)->flatten(1)->map(fn (VehicleDuty $d) => $d->driver?->displayName())->filter()->unique()->implode(', '),
            'day' => Display::date(CarbonImmutable::parse((string) array_key_first($days))), 'count' => Display::number(count($days)),
        ]);
    }

    private static function trip(Business $business, string $id, string $first, string $last): ?string
    {
        $trip = Operation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('operation_type', Operation::TRIP)->where('asset_id', $id)->whereIn('status', ['planned', 'active'])
            ->where('starts_on', '<=', $last)->where(fn ($q) => $q->whereRaw('coalesce(ends_on, planned_end_on, starts_on) >= ?', [$first])->orWhere('status', 'active'))->orderBy('starts_on')->first();

        return $trip === null ? null : (string) __('rentals.warnings.trip', ['code' => Display::digits($trip->code), 'day' => Display::date($trip->starts_on)]);
    }

    /** It stands for repair (written on the page of daily deposits), or a planned service falls due before it is back. @return list<string> */
    private static function repair(Business $business, string $id, string $first, string $last): array
    {
        $today = RentalSettings::today();
        $stands = $first <= $today && DailyDay::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('asset_id', $id)->where('day', $today)->where('state', DailyDay::STOOD)->where('reason', 'repair')->exists();
        $service = AssetService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('asset_id', $id)->where('state', AssetService::ACTIVE)->whereNotNull('next_on')->where('next_on', '<=', $last)->orderBy('next_on')->first();

        return array_values(array_filter([
            $stands ? (string) __('rentals.warnings.repair') : null,
            $service === null ? null : (string) __('rentals.warnings.service', ['name' => $service->name, 'day' => Display::date($service->next_on)]),
        ]));
    }

    /** Papers as they stand on the last day. @return list<string> */
    private static function papers(Business $business, Asset $vehicle, string $last): array
    {
        $papers = VehiclePapers::states($business, [$vehicle], $last)[(string) $vehicle->getKey()] ?? [];
        $out = [];

        foreach ($papers as $type => $paper) {
            if ($paper['state'] === 'over') {
                $out[] = (string) __('rentals.warnings.paper', ['paper' => Document::kindLabel($type), 'day' => Display::date($paper['document']?->expires_on)]);
            } elseif ($paper['state'] === 'missing') {
                $out[] = (string) __('rentals.warnings.paper_missing', ['paper' => Document::kindLabel($type)]);
            }
        }

        return $out;
    }

    /** @return list<string> */
    private static function driver(Business $business, Driver $driver, CarbonImmutable $from, CarbonImmutable $to, string $last, ?string $exceptId): array
    {
        $other = Rental::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('driver_id', $driver->getKey())->whereIn('state', Rental::HOLDS)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->where('from_at', '<', $to)->where('to_at', '>', $from)->with('operation')->first();

        return array_values(array_filter([
            $other === null ? null : (string) __('rentals.warnings.driver_taken', ['name' => $driver->displayName(), 'code' => Display::digits($other->code()), 'time' => RentalWords::span($other->from_at, $other->to_at)]),
            $driver->licence_ends_on !== null && $driver->licence_ends_on->toDateString() < $last ? (string) __('rentals.warnings.licence', ['name' => $driver->displayName(), 'day' => Display::date($driver->licence_ends_on)]) : null,
        ]));
    }
}
