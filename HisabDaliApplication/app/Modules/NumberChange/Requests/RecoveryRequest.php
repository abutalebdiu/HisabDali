<?php

namespace App\Modules\NumberChange\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\Otp;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M01.06 "সাহায্য চাই": account recovery when the old SIM is gone and the
 * password is forgotten, or the account is dormant. Added by hand. The
 * person proves the number they hold now with a code (FR-M01.06-04) and
 * answers the BR-M01.06-04 questions for the reviewer (OI-33 stand-in).
 */
class RecoveryRequest extends FormRequest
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
        return ['account_mobile', 'new_mobile', 'answers.staff_contact'];
    }

    protected function textFields(): array
    {
        return ['answers.business_name', 'answers.place', 'answers.party_or_plot', 'claim_note'];
    }

    public function rules(): array
    {
        $max = (int) config('hisabdali.number_change.claim_note_max', 500);

        return [
            'account_mobile' => ['required', ...FieldRules::mobile()],
            'new_mobile' => ['required', ...FieldRules::mobile(), 'different:account_mobile'],
            'code' => ['required', 'string'],
            'answers' => ['required', 'array'],
            'answers.business_name' => ['required', ...FieldRules::shortText(100)],
            'answers.place' => ['required', ...FieldRules::shortText(100)],
            'answers.party_or_plot' => ['required', ...FieldRules::shortText(100)],
            'answers.staff_contact' => ['nullable', ...FieldRules::mobile()],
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

                if ($error = Otp::verify('change_mobile_new', $this->input('new_mobile'), $this->input('code'))) {
                    $validator->errors()->add('code', $error);
                }
            },
        ];
    }

    public function attributes(): array
    {
        return __('number_change.fields') + collect(__('number_change.answers'))->mapWithKeys(fn ($v, $k) => ['answers.'.$k => $v])->all();
    }
}
