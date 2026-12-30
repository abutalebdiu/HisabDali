<?php

namespace App\Modules\FishCycles\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FishCycles\Support\CycleSettings;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M85.02 Fish moved to another pond. Added by hand (batch 47). */
class MoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.heads', 'rows.*.kg'];
    }

    protected function textFields(): array
    {
        return ['title', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('done_on')) && $this->merge(['done_on' => trim((string) BanglaInput::digits($this->input('done_on')))]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'to_unit_id' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'title' => ['nullable', ...FieldRules::shortText(100)],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'rows' => ['required', 'array', 'max:30'],
            'rows.*.kind_id' => ['nullable', 'uuid'],
            'rows.*.heads' => ['nullable', ...FieldRules::count(0, (int) LivestockSettings::get('heads_max'))],
            'rows.*.kg' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:'.(int) CycleSettings::get('kg_max')],
        ];
    }

    public function attributes(): array
    {
        $f = (array) __('fish_cycles.fields');

        return $f + ['rows.*.heads' => $f['row_heads'], 'rows.*.kg' => $f['row_kg']];
    }
}
