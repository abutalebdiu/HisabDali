<?php

namespace App\Modules\PoultryDaily\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M57.02 Birds that died, with the cause in the farmer's words. Added by hand (batch 35). */
class DeathRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['heads'];
    }

    protected function textFields(): array
    {
        return ['cause', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : null]);
    }

    public function rules(): array
    {
        return ['form_key' => ['required', 'uuid'], 'batch' => ['required', 'uuid'], 'done_on' => ['required', ...FieldRules::businessDate()], 'heads' => ['required', ...FieldRules::count(1, (int) LivestockSettings::get('heads_max'))], 'lost' => ['nullable', 'boolean'],
            'cause' => ['nullable', ...FieldRules::shortText(200)], 'note' => ['nullable', ...FieldRules::longText(300)]];
    }

    public function attributes(): array
    {
        return (array) __('poultry_daily.fields');
    }
}
