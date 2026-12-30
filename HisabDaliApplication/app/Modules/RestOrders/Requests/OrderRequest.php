<?php

namespace App\Modules\RestOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Support\OrderSettings;
use App\Support\FieldRules;

/**
 * M82.02 A new order, more food on one, or who sits there. Food comes as
 * q[item id] = how many and n[item id] = note, so the form is a plain page
 * with number fields. What the menu allows is checked by Support\Orders.
 * Added by hand (batch 46).
 */
class OrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['q.*', 'guests'];
    }

    protected function mobileFields(): array
    {
        return ['customer_mobile'];
    }

    protected function textFields(): array
    {
        return ['n.*', 'note', 'goes_to', 'customer_name'];
    }

    public function rules(): array
    {
        $new = $this->routeIs('panel.rest_orders.store');

        return [
            'form_key' => [$this->routeIs('panel.rest_orders.details') ? 'nullable' : 'required', 'uuid'],
            'kind' => [$new ? 'required' : 'exclude', 'string', 'in:'.implode(',', RestOrder::KINDS)],
            'table_id' => [$new ? 'nullable' : 'exclude', 'uuid'],
            'waiter_id' => ['nullable', 'uuid'],
            'guests' => ['nullable', ...FieldRules::count(1, (int) OrderSettings::get('guests_max'))],
            'party_id' => ['nullable', 'uuid'],
            'customer_name' => ['nullable', ...FieldRules::shortText(100)],
            'customer_mobile' => ['nullable', ...FieldRules::mobile()],
            'goes_to' => ['nullable', ...FieldRules::shortText(120)],
            'note' => ['nullable', ...FieldRules::shortText(300)],
            'q' => ['nullable', 'array', 'max:1000'],
            'q.*' => ['nullable', ...FieldRules::count(0, (int) OrderSettings::get('qty_max'))],
            'n' => ['nullable', 'array', 'max:1000'],
            'n.*' => ['nullable', ...FieldRules::shortText(200)],
            'send' => ['nullable', 'boolean'],
        ];
    }

    /** @return list<array{item_id: string, qty: int, note: ?string}> */
    public function food(): array
    {
        $notes = (array) $this->validated('n', []);

        return collect((array) $this->validated('q', []))->filter(fn ($n) => (int) $n > 0)->map(fn ($n, $id) => ['item_id' => (string) $id, 'qty' => (int) $n, 'note' => $notes[$id] ?? null])->values()->all();
    }

    public function attributes(): array
    {
        return ['q.*' => __('rest_orders.fields.qty'), 'n.*' => __('rest_orders.fields.line_note')] + (array) __('rest_orders.fields');
    }
}
