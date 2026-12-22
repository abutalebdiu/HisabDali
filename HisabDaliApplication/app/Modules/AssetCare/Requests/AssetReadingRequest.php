<?php

namespace App\Modules\AssetCare\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M33.03 What a meter shows today or on an earlier day. Added by hand (batch 21). */
class AssetReadingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['value'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['read_on' => is_string($this->input('read_on')) ? trim((string) BanglaInput::digits($this->input('read_on'))) : $this->input('read_on'), 'new_meter' => $this->boolean('new_meter')]);
    }

    public function rules(): array
    {
        [$min, $max] = (array) AssetCareSettings::get('reason');

        return [
            'asset_id' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(AssetReading::KINDS)],
            'read_on' => ['required', ...FieldRules::businessDate()],
            'value' => ['required', 'numeric', 'decimal:0,1', 'min:0', 'max:'.(int) AssetCareSettings::get('value_max')],
            'new_meter' => ['boolean'],
            'reason' => [$this->boolean('new_meter') ? 'required' : 'nullable', 'string', 'min:'.$min, 'max:'.$max],
        ];
    }

    public function attributes(): array
    {
        return (array) __('asset_care.fields');
    }
}
