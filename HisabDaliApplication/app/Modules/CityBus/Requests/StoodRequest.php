<?php

namespace App\Modules\CityBus\Requests;

use App\Modules\CityBus\Support\BusSettings;
use App\Support\FieldRules;

/** M40.03 A bus did not run on a day. Added by hand (batch 26). */
class StoodRequest extends BusForm
{
    protected function textFields(): array
    {
        return ['stood_note'];
    }

    public function rules(): array
    {
        return SheetRequest::newRules() + ['stood_reason' => ['required', ...FieldRules::oneOf(BusSettings::REASONS)], 'stood_note' => ['nullable', ...FieldRules::shortText(300)]];
    }

    /** @return array{key: string, asset_id: string, day: string, shift: string, stood_reason: string, note: ?string} */
    public function values(): array
    {
        $v = $this->validated();

        return ['note' => $v['stood_note'] ?? null] + array_diff_key($v, ['stood_note' => 1]);
    }
}
