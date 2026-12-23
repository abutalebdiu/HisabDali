<?php

namespace App\Modules\SalonSupplies\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonSupplies\Support\SupplySettings;
use App\Support\FieldRules;

/** M42.05 Yes, this was used: quantity by line; 0 = not used. Added by hand (batch 26). */
class ConfirmUseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty.*'];
    }

    public function rules(): array
    {
        return ['qty' => ['nullable', 'array', 'max:200'], 'qty.*' => ['nullable', ...FieldRules::quantity(), 'max:'.(int) SupplySettings::get('qty_max')]];
    }

    /** @return array<string, string> line id => quantity; an emptied field is nothing used */
    public function qtys(): array
    {
        return array_map(fn ($q) => blank($q) ? '0' : (string) $q, (array) ($this->validated('qty') ?? []));
    }

    public function attributes(): array
    {
        return ['qty.*' => __('salon_supplies.fields.qty')];
    }
}
