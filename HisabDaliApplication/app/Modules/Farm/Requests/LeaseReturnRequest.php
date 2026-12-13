<?php

namespace App\Modules\Farm\Requests;

use App\Http\Requests\FormRequest;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M05.03 "জমি ফেরত দিয়েছি" (FR-M05.03-07): the return date is between
 * lease_from and today. Added by hand.
 */
class LeaseReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('returned_on'))) {
            $this->merge(['returned_on' => BanglaInput::digits(trim($this->input('returned_on')))]);
        }
    }

    public function rules(): array
    {
        return [
            'returned_on' => ['required', ...FieldRules::businessDate()],
        ];
    }

    public function attributes(): array
    {
        return ['returned_on' => __('plots.lease.fields.returned_on')];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $from = (string) $this->route('plot')?->typeAttribute('lease_from', '');
                if ($from !== '' && ! $validator->errors()->has('returned_on') && (string) $this->input('returned_on') < $from) {
                    $validator->errors()->add('returned_on', __('plots.lease.return_before_start'));
                }
            },
        ];
    }
}
