<?php

namespace App\Modules\ChargingGarage\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ChargingGarage\Support\ChargingSettings;
use App\Modules\Meters\Models\Meter;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M40.04 The rules of the garage. Added by hand (batch 26). */
class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['back_days', 'turn_hour', 'notice_day'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['notice' => $this->boolean('notice')]);
    }

    public function rules(): array
    {
        return [
            'back_days' => ['required', ...FieldRules::count(0, (int) ChargingSettings::get('back_days_max'))], 'turn_hour' => ['required', ...FieldRules::count(0, 23)], 'paper' => ['required', ...FieldRules::oneOf(ChargingSettings::PAPERS)],
            'meter_id' => ['nullable', 'uuid', Rule::in(array_unique([...array_keys(Meter::options('electricity')), (string) ChargingSettings::of(CurrentBusiness::get())['meter_id']]))],
            'notice' => ['boolean'], 'notice_day' => ['required', ...FieldRules::count(1, 28)],
        ];
    }

    /** @return array<string, int|string|null> */
    public function values(): array
    {
        $v = $this->validated();

        return ['back_days' => (int) $v['back_days'], 'turn_hour' => (int) $v['turn_hour'], 'paper' => $v['paper'], 'meter_id' => ($v['meter_id'] ?? null) ?: null, 'notice' => (int) $v['notice'], 'notice_day' => (int) $v['notice_day']];
    }

    public function attributes(): array
    {
        return (array) __('charging.fields');
    }
}
