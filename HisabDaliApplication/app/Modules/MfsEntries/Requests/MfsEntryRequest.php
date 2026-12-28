<?php

namespace App\Modules\MfsEntries\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\MfsEntries\Models\MfsEntry;
use App\Support\FieldRules;

/** M65.02 One cash in or cash out: company, which of the two, and the sum. No field for anything of a customer. Added by hand (batch 39). */
class MfsEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    public function rules(): array
    {
        return [
            'float_id' => ['required', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf([MfsEntry::IN, MfsEntry::OUT])],
            'amount' => ['required', ...FieldRules::money()],
            'form_key' => ['required', 'uuid'],
            'sure' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['float_id.required' => __('mfs_entries.errors.float'), 'kind.required' => __('mfs_entries.errors.kind'), 'amount.required' => __('mfs_entries.errors.amount')];
    }

    public function attributes(): array
    {
        return ['float_id' => __('mfs_entries.fields.float'), 'kind' => __('mfs_entries.fields.kind'), 'amount' => __('mfs_entries.fields.amount')];
    }
}
