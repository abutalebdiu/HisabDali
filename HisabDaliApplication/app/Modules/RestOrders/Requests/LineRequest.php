<?php

namespace App\Modules\RestOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\RestOrders\Support\OrderSettings;
use App\Support\FieldRules;

/** M82.02 One line of an order: another number and note, or so many called off with a reason; the reason alone for a whole order. Added by hand (batch 46). */
class LineRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty'];
    }

    protected function textFields(): array
    {
        return ['note', 'reason'];
    }

    public function rules(): array
    {
        $change = $this->routeIs('panel.rest_orders.lines.change');
        $whole = $this->routeIs('panel.rest_orders.cancel');

        return [
            'qty' => [$whole ? 'exclude' : 'required', ...FieldRules::count($change ? 0 : 1, (int) OrderSettings::get('qty_max'))],
            'note' => [$change ? 'nullable' : 'exclude', ...FieldRules::shortText(200)],
            'reason' => [$change ? 'exclude' : 'required', ...FieldRules::shortText(200)],
            'cooked' => ['nullable', 'boolean'],
            'form_key' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('rest_orders.fields');
    }
}
