<?php

namespace App\Modules\QrMessages\Support;

use App\Models\Business;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;

/**
 * M35.04 Who was to drive the vehicle on the day a complaint is about
 * (M37.03), for people who may see duties. A night shift belongs to the day
 * it began on, so the night before is there too. It says who was on duty,
 * not who did it. Added by hand (batch 23).
 */
final class QrMessageDuties
{
    /** @return list<array{name: string, shift: string, night_before: bool, url: ?string}>|null null when there is nothing to show here */
    public static function of(QrMessage $message, Business $business): ?array
    {
        if ($message->topic !== 'complaint' || $message->kind !== QrCode::ASSET || $message->happened_on === null
            || ! ModuleSwitch::on($business, 'transport.vehicle') || ! Access::allows('transport.vehicle.duty.view')) {
            return null;
        }

        $day = $message->happened_on->toDateString();
        $before = $message->happened_on->copy()->subDay()->toDateString();
        $mine = fn (VehicleDuty $d) => (string) $d->asset_id === (string) $message->subject_id;
        $week = Duties::week((string) $business->getKey(), $before, $day);
        $people = Access::allows('transport.vehicle.driver.view');
        $row = fn (VehicleDuty $d, bool $early) => ['name' => (string) $d->driver?->displayName(), 'shift' => (string) __('vehicle_duties.shifts.'.$d->shift), 'night_before' => $early,
            'url' => $people && $d->driver !== null ? route('panel.drivers.show', $d->driver) : null];

        return [
            ...$week[$before]->filter(fn (VehicleDuty $d) => $mine($d) && $d->shift === VehicleDuty::NIGHT)->map(fn (VehicleDuty $d) => $row($d, true))->values()->all(),
            ...$week[$day]->filter($mine)->map(fn (VehicleDuty $d) => $row($d, false))->values()->all(),
        ];
    }
}
