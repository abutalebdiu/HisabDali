<?php

namespace App\Modules\Challans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Challans\Support\ChallanSettings;
use App\Support\FieldRules;

/**
 * M12.09 "Delivered" (or adding the proof later): who received it and,
 * optionally, their signature or a photo (jpg, png, webp or pdf, at most
 * challans.proof_max_kb). Added by hand.
 */
class ChallanDeliverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['received_by'];
    }

    public function rules(): array
    {
        return [
            'received_by' => ['nullable', ...FieldRules::shortText((int) ChallanSettings::get('name_max'))],
            'proof' => [$this->routeIs('panel.challans.proof_store') ? 'required' : 'nullable', 'file',
                'mimes:'.implode(',', (array) ChallanSettings::get('proof_mimes')),
                'max:'.(int) ChallanSettings::get('proof_max_kb')],
        ];
    }

    public function attributes(): array
    {
        return [
            'received_by' => __('challans.received_by'),
            'proof' => __('challans.proof'),
        ];
    }
}
