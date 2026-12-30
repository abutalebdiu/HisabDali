<?php

namespace App\Modules\Privacy\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\Privacy\Controllers\ConsentController;
use App\Modules\Privacy\Models\Consent;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * M26.04 Switch AI entry or offers and news on or off. Added by hand. A
 * minor switching one on also types the guardian's code (purpose
 * guardian_consent, to the guardian's number: on record, or the one given
 * when the code was asked for). Switching off never needs it (FR-M26.04-07).
 */
class OptionalConsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function numericFields(): array
    {
        return ['code'];
    }

    public function rules(): array
    {
        return [
            'type' => ['required', ...FieldRules::oneOf(Consent::OPTIONAL)],
            'on' => ['required', 'in:0,1'],
            'code' => [$this->needsGuardian() ? 'required' : 'nullable', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || ! $this->needsGuardian()) {
                    return;
                }

                $guardian = ConsentController::guardian($this);

                if ($guardian === null) {
                    $validator->errors()->add('code', __('consents.msg.guardian_needed'));

                    return;
                }

                if ($error = Otp::verify('guardian_consent', $guardian['mobile'], $this->input('code'))) {
                    $validator->errors()->add('code', $error);
                }
            },
        ];
    }

    public function turnOn(): bool
    {
        return is_scalar($on = $this->input('on')) && (string) $on === '1';
    }

    public function needsGuardian(): bool
    {
        return $this->turnOn() && (bool) $this->user()?->is_minor;
    }

    public function attributes(): array
    {
        return __('consents.fields');
    }
}
