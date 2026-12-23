<?php

namespace App\Modules\Depreciation\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\YearClose\Support\FiscalYear;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;

/** M33.05 The rules of the business about depreciation. Added by hand (batch 25). */
class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['remind' => $this->boolean('remind')]);
    }

    public function rules(): array
    {
        return ['period' => ['required', ...FieldRules::oneOf([DepreciationSettings::YEAR, DepreciationSettings::MONTH])], 'start_on' => ['required', ...FieldRules::businessDate()], 'remind' => ['boolean']];
    }

    /** @return array{period: string, start_on: string, remind: int} */
    public function values(): array
    {
        return ['period' => (string) $this->validated('period'), 'start_on' => FiscalYear::start((string) $this->validated('start_on'), CurrentBusiness::get()), 'remind' => (int) $this->validated('remind')];
    }

    public function attributes(): array
    {
        return (array) __('depreciation.fields');
    }
}
