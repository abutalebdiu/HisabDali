<?php

namespace App\Modules\GarageReminders\Support;

use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageReminders\Models\GarageMessage;
use App\Modules\GarageReminders\Models\GarageReminder;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\Parties\Models\Party;

/** M84.05 Somebody to be told: his vehicle is ready ($job), or a service comes ($reminder); $told what was done about it already, $noSms why no SMS can go (or null). Added by hand (batch 47). */
final class SmsItem
{
    public function __construct(
        public readonly string $kind,
        public readonly Party $party,
        public readonly GarageVehicle $vehicle,
        public readonly ?GarageJob $job,
        public readonly ?GarageReminder $reminder,
        public readonly ?GarageMessage $told,
        /** true yes, false no, null never asked */
        public readonly ?bool $agreed,
        /** no_mobile, archived, opted_out, not_agreed */
        public readonly ?string $noSms,
    ) {}

    /** An SMS went (or is on its way), or a person told him. */
    public function isTold(): bool
    {
        return $this->told !== null && $this->told->state !== GarageMessage::FAILED;
    }

    public function mobile(): ?string
    {
        return $this->party->mobile ?: null;
    }

    /** The number, or what kind of vehicle it is. The name in own words may hold somebody's name, so it does not go into an SMS. */
    public function vehicleText(?string $locale = null): string
    {
        return (string) ($this->vehicle->reg_no ?? $this->vehicle->about($locale));
    }

    /** The column of garage_messages and its value. @return array{0: string, 1: string} */
    public function ref(): array
    {
        return $this->kind === GarageMessage::READY ? ['job_id', (string) $this->job->getKey()] : ['reminder_id', (string) $this->reminder->getKey()];
    }
}
