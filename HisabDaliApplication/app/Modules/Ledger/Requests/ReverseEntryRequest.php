<?php

namespace App\Modules\Ledger\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\LedgerSettings;

/** Reason for reversing an entry, 10 to 250 characters (FR-M13.11-13, MSG-M13.11-06). */
class ReverseEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = LedgerSettings::range('reason');

        return [
            'reason' => ['required', 'string', 'min:'.$min, 'max:'.$max],
        ];
    }

    public function messages(): array
    {
        [$min, $max] = LedgerSettings::range('reason');
        $text = __('ledger.posting.reason_required', ['min' => $min, 'max' => $max]);

        return ['reason.required' => $text, 'reason.min' => $text, 'reason.max' => $text];
    }

    public function attributes(): array
    {
        return ['reason' => __('ledger.fields.reason')];
    }
}
