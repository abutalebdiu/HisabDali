<?php

namespace App\Modules\CodRemits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CodRemits\Support\CodRemitSettings;
use App\Support\FieldRules;

/** M18.07 After how many days money with a carrier is late, by kind of carrier. Added by hand (batch 16). */
class RemitSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return array_keys(CodRemitSettings::EDITABLE);
    }

    public function rules(): array
    {
        return array_map(fn () => ['required', ...FieldRules::count(...CodRemitSettings::RANGE)], CodRemitSettings::EDITABLE);
    }

    /** @return array<string, int> */
    public function values(): array
    {
        return array_map(intval(...), $this->validated());
    }

    public function attributes(): array
    {
        return (array) __('cod_remit.settings.fields');
    }
}
