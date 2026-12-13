<?php

namespace App\Modules\NumberChange\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\Otp;
use App\Modules\NumberChange\Support\MobileChange;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

/**
 * M01.06 Change number (PG-A60, SRS M01.06 §2). Added by hand.
 * Path A (old_number_available = 1): password, code to the old number,
 * new number, code to the new number. Path B (0): password, new number,
 * code to the new number. Both codes are checked before either is used
 * up, so one wrong code does not waste the other (the controller calls
 * Otp::consume after the change).
 */
class MobileChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function numericFields(): array
    {
        return ['code_old', 'code_new'];
    }

    protected function mobileFields(): array
    {
        return ['new_mobile'];
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:64'],
            'old_number_available' => ['required', 'in:0,1'],
            'new_mobile' => ['required', ...FieldRules::mobile()],
            'code_old' => ['required_if:old_number_available,1', 'nullable', 'string'],
            'code_new' => ['required', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $user = $this->user();
                $new = (string) $this->input('new_mobile');

                if (! Hash::check((string) $this->input('password'), (string) $user->password)) {
                    $validator->errors()->add('password', __('number_change.msg.wrong_password'));

                    return;
                }

                if ($new === $user->mobile) {
                    $validator->errors()->add('new_mobile', __('number_change.msg.same_number'));

                    return;
                }

                if (MobileChange::inUse($new, $user)) {
                    $validator->errors()->add('new_mobile', __('number_change.msg.in_use'));

                    return;
                }

                if ($until = MobileChange::cooldownUntil($user)) {
                    $validator->errors()->add('new_mobile', __('number_change.msg.cooldown', ['date' => Display::date($until->timezone('Asia/Dhaka'))]));

                    return;
                }

                if ($this->oldSimInHand() && ($error = Otp::verify('change_mobile_old', $user->mobile, $this->input('code_old'), consume: false))) {
                    $validator->errors()->add('code_old', $error);

                    return;
                }

                if ($error = Otp::verify('change_mobile_new', $new, $this->input('code_new'), consume: false)) {
                    $validator->errors()->add('code_new', $error);
                }
            },
        ];
    }

    public function oldSimInHand(): bool
    {
        return (string) $this->input('old_number_available') === '1';
    }

    public function attributes(): array
    {
        return __('number_change.fields');
    }
}
