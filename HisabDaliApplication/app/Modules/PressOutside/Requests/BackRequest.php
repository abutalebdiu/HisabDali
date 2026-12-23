<?php

namespace App\Modules\PressOutside\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\FieldRules;

/** M46.05 What came back: good and spoilt of each row. Added by hand (batch 29). */
class BackRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.good', 'rows.*.spoilt'];
    }

    protected function textFields(): array
    {
        return ['back_note'];
    }

    public function rules(): array
    {
        $count = FieldRules::count(0, (int) PressSettings::get('quantity_max'));

        return ['form_key' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'back_note' => ['nullable', ...FieldRules::shortText(200)], 'rows' => ['required', 'array', 'max:50'], 'rows.*.good' => ['nullable', ...$count], 'rows.*.spoilt' => ['nullable', ...$count]];
    }

    public function attributes(): array
    {
        $f = (array) __('press_outside.fields');

        return $f + ['back_note' => $f['note'], 'rows.*.good' => $f['good'], 'rows.*.spoilt' => $f['spoilt']];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => strtolower((string) $v['form_key']), 'day' => (string) $v['day'], 'note' => $v['back_note'] ?? null, 'rows' => $v['rows']];
    }
}
