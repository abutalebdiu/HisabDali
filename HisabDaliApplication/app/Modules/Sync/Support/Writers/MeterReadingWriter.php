<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\User;
use App\Modules\Meters\Models\Meter;
use App\Modules\Meters\Models\MeterReading;
use App\Modules\Meters\Requests\MeterReadingRequest;
use App\Modules\Meters\Support\MeterReadings;
use App\Modules\Sync\Support\FormRunner;
use App\Modules\Sync\Support\SyncWriteException;
use Illuminate\Database\Eloquent\Model;

/**
 * Meter reading (M28 meters): create and delete. The payload is the
 * reading form plus meter_id; MeterReadings::record checks the order of
 * readings and works out use, as the web does. Its warnings (sub meter
 * over main, bill estimate) are not sent back. delete removes only the
 * newest reading of a meter (MeterException only_last → VALIDATION_FAILED).
 * Recharges are vouchers and are not pushed here.
 * Added by hand.
 */
class MeterReadingWriter extends BaseWriter
{
    protected function entity(): string
    {
        return 'meter_reading';
    }

    protected function model(): string
    {
        return MeterReading::class;
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        $meter = Meter::query()->withoutGlobalScopes()->where('business_id', $b->getKey())->find($data['meter_id'] ?? null);

        if (! $meter) {
            throw SyncWriteException::invalid(['meter_id' => __('validation.exists', ['attribute' => 'meter_id'])]);
        }

        /** @var MeterReadingRequest $request */
        $request = FormRunner::run(MeterReadingRequest::class, $data, 'POST', ['meter' => $meter], $u);
        [$reading, $warnings] = MeterReadings::record($b, $meter, $request->serviceData(), (string) $u->getKey());
        // The warnings (sub_over_main, bill_estimate) show on the web; the phone works them out itself.
        unset($warnings);

        return $this->keepClientId($reading, $clientUuid);
    }

    protected function deleteRecord(Business $b, User $u, Model $record, array $data): void
    {
        /** @var MeterReading $record */
        MeterReadings::delete($record, (string) $u->getKey());
    }
}
