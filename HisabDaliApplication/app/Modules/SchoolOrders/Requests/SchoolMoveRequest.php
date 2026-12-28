<?php

namespace App\Modules\SchoolOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M66.03 Goods of an order handed over, or billed: how many of each line. Empty and zero lines are left out. Written by hand (batch 39). */
class SchoolMoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*'];
    }

    protected function textFields(): array
    {
        return ['to_name', 'vehicle', 'note', 'override_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([
            'day' => is_string($this->input('day')) ? trim((string) BanglaInput::digits($this->input('day'))) : $this->input('day'),
            'lines' => array_filter(is_array($this->input('lines')) ? $this->input('lines') : [], fn (mixed $n) => is_array($n) || (is_numeric($n) ? (float) $n !== 0.0 : filled($n))),
        ]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'lines' => ['required', 'array'],
            'lines.*' => [...FieldRules::quantity()],
            'to_name' => $this->routeIs('panel.school_orders.deliver.store') ? ['required', 'string', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'vehicle' => ['nullable', ...FieldRules::shortText(100)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function messages(): array
    {
        return ['lines.required' => __('school_orders.errors.none')];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('school_orders.fields'));

        return $f + ['lines.*' => $f['qty']];
    }
}
