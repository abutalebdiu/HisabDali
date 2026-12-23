<?php

namespace App\Modules\CityBus\Requests;

use App\Modules\CityBus\Support\BusSettings;
use App\Support\FieldRules;

/** M40.03 How far back a sheet is written, and the morning notice. Added by hand (batch 26). */
class BusSettingsRequest extends BusForm
{
    protected function numericFields(): array
    {
        return ['back_days', 'notice_hour'];
    }

    public function rules(): array
    {
        return ['back_days' => ['required', ...FieldRules::count(0, (int) BusSettings::get('back_days_max'))], 'notice' => ['required', ...FieldRules::oneOf(['0', '1'])], 'notice_hour' => ['required', ...FieldRules::count(6, 22)]];
    }
}
