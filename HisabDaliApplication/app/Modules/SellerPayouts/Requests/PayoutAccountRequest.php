<?php

namespace App\Modules\SellerPayouts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SellerPayouts\Models\SellerPayoutAccount;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M18.11 The account a seller wants the money in; with the password, so that an open screen is not enough. Added by hand (batch 16). */
class PayoutAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['holder_name', 'bank_name', 'branch_name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $plain = fn (string $key) => is_string($this->input($key)) ? preg_replace('/[\s\-]+/', '', (string) BanglaInput::digits($this->input($key))) : null;
        $number = $plain('number');

        // +8801… and 8801… are the same wallet as 01….
        $this->merge(['number' => $this->input('kind') === 'bank' ? $number : preg_replace('/^\+?88(?=01)/', '', (string) $number), 'routing_no' => $plain('routing_no')]);
    }

    public function rules(): array
    {
        $bank = $this->input('kind') === 'bank';

        return [
            'kind' => ['required', ...FieldRules::oneOf(SellerPayoutAccount::KINDS)],
            'holder_name' => ['required', ...FieldRules::shortText(120), 'min:3'],
            // Rocket numbers have a check digit after the mobile number.
            'number' => ['required', 'string', match (true) {
                $bank => 'regex:/^\d{8,20}$/', $this->input('kind') === 'rocket' => 'regex:/^01[3-9]\d{8,9}$/', default => 'regex:/^01[3-9]\d{8}$/'
            }],
            'bank_name' => [Rule::requiredIf($bank), 'nullable', ...FieldRules::shortText(120)],
            'branch_name' => [Rule::requiredIf($bank), 'nullable', ...FieldRules::shortText(120)],
            'routing_no' => [Rule::requiredIf($bank), 'nullable', 'string', 'regex:/^\d{9}$/'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v): void {
            if (! $v->errors()->has('password') && ! Hash::check((string) $this->input('password'), (string) $this->user()?->getAuthPassword())) {
                $v->errors()->add('password', __('seller_payout.errors.password'));
            }
        }];
    }

    public function messages(): array
    {
        return ['number.regex' => __('seller_payout.errors.number'), 'routing_no.regex' => __('seller_payout.errors.routing')];
    }

    /** @return array<string, ?string> */
    public function account(): array
    {
        return array_replace(array_fill_keys(['bank_name', 'branch_name', 'routing_no'], null), array_diff_key($this->validated(), ['password' => 1]));
    }

    public function attributes(): array
    {
        return (array) __('seller_payout.fields');
    }
}
