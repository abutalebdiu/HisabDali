<?php

namespace App\Modules\NumberChange\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\Otp;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M01.06 Number release by the new holder of a recycled number (PG-A07,
 * PG-A09). Added by hand: the number is proved with an OTP (purpose
 * number_release) before any request is made (FR-M01.06-04).
 */
class ReleaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['code'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['claim_note'];
    }

    public function rules(): array
    {
        $max = (int) config('hisabdali.number_change.claim_note_max', 500);

        return [
            'mobile' => ['required', ...FieldRules::mobile()],
            'code' => ['required', 'string'],
            'claim_note' => ['nullable', ...FieldRules::longText($max)],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($error = Otp::verify('number_release', $this->input('mobile'), $this->input('code'))) {
                    $validator->errors()->add('code', $error);
                }
            },
        ];
    }

    public function attributes(): array
    {
        return __('number_change.fields');
    }
}
