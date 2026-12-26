<?php

namespace App\Modules\Repairs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Repairs\Support\RepairSettings;
use App\Support\FieldRules;

/** M63.03 What the technician writes: the step he saw, why it could not be done, who does it, what was found, a part. Added by hand (batch 38). */
class RepairWorkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'rate'];
    }

    protected function textFields(): array
    {
        return ['why', 'worker', 'found', 'name'];
    }

    public function rules(): array
    {
        return [
            'step' => ['nullable', 'string', 'max:10'], 'wait' => ['nullable', 'boolean'], 'why' => ['nullable', ...FieldRules::shortText(200)], 'worker' => ['nullable', ...FieldRules::shortText(60)], 'found' => ['nullable', 'string', 'max:500'],
            'item_id' => ['nullable', 'uuid'], 'name' => ['nullable', ...FieldRules::shortText(120)], 'qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999'], 'rate' => ['nullable', ...FieldRules::moneyOrZero(), 'max:'.RepairSettings::get('price_max_taka')],
        ];
    }

    public function attributes(): array
    {
        return (array) __('repairs.fields');
    }
}
