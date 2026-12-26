<?php

namespace App\Modules\Warranties\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PhoneGoods\Models\PhoneGood;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M63.02 The terms of one warranty changed, always with a word. Added by hand (batch 38). */
class WarrantyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route asks for the key
    }

    protected function textFields(): array
    {
        return ['words', 'note'];
    }

    public function rules(): array
    {
        $from = $this->route('warranty') ? \App\Modules\Warranties\Models\Warranty::query()->whereKey($this->route('warranty'))->value('starts_on')?->toDateString() : null;

        return [
            'given_by' => ['required', ...FieldRules::oneOf(array_diff(PhoneGood::WARRANTY_BY, ['none']))],
            'ends_on' => ['required', 'date_format:Y-m-d', 'before:2100-01-01', ...($from === null ? [] : ['after_or_equal:'.$from])],
            'replace_until' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:ends_on'],
            'service_center_id' => ['nullable', 'uuid', Rule::exists('service_centers', 'id')->where('business_id', CurrentBusiness::id())],
            'words' => ['nullable', ...FieldRules::longText(500)],
            'note' => ['required', 'string', 'min:5', ...FieldRules::shortText(200)],
        ];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('warranties.fields'));
    }
}
