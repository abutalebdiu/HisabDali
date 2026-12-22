<?php

namespace App\Modules\AreaMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AreaMessages\Support\AreaAudience;
use App\Modules\AreaMessages\Support\AreaSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M22.05 The rules of messages to a place. SMS cannot be switched on while the cost of a part is not known (M24.12). Added by hand (batch 18). */
class AreaSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(AreaSettings::RANGES);
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (AreaSettings::SWITCHES as $key) {
            $this->merge([$key => $this->boolean($key)]);
        }
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], AreaSettings::RANGES) + array_fill_keys(AreaSettings::SWITCHES, ['required', 'boolean']);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (AreaSettings::SWITCHES as $key) {
                if ($this->boolean($key) && AreaAudience::partCostE4() <= 0) {
                    $validator->errors()->add($key, __('area_messages.errors.no_cost'));
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();

        return array_map(intval(...), array_intersect_key($data, AreaSettings::RANGES)) + array_map(boolval(...), array_intersect_key($data, array_flip(AreaSettings::SWITCHES)));
    }

    public function attributes(): array
    {
        return __('area_messages.settings.fields');
    }
}
