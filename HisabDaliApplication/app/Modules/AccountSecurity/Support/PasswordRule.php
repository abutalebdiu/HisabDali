<?php

namespace App\Modules\AccountSecurity\Support;

use App\Support\BanglaInput;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * BR-M01.01-08 A password that is easy to guess is not taken: the person's
 * own mobile number, one character repeated, or one of the well-known ones
 * (config hisabdali.account_security.weak_passwords; a short list, not the
 * 10,000 of the SRS). Added by hand (batch 19).
 */
final class PasswordRule implements ValidationRule
{
    public function __construct(private readonly ?string $mobile = null) {}

    /** The rules of a new password. @return list<mixed> */
    public static function rules(?string $mobile): array
    {
        return ['required', 'string', 'min:8', 'max:64', 'confirmed', new self($mobile)];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;
        $digits = (string) BanglaInput::digits($value);
        $own = Mobile::local(Mobile::normalize($this->mobile) ?? '');

        if (preg_match('/^(.)\1*$/us', $value) === 1
            || in_array(mb_strtolower($digits), (array) config('hisabdali.account_security.weak_passwords'), true)
            || ($own !== '' && in_array($digits, [$own, '88'.$own, '+88'.$own, substr($own, 1)], true))) {
            $fail(__('account_otp.weak_password'));
        }
    }
}
