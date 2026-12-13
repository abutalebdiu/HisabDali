<?php

namespace App\Modules\PettyCash\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Parties\Models\Party;
use App\Modules\PettyCash\Support\PettySettings;
use App\Modules\PettyCash\Support\StaffCash;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation for a M13.17 staff advance (SV), SRS §7.6 "Staff advance".
 * Added by hand. Amount "২,০০০" = 2000.00 (edge case "Mixed digits"); a
 * party who is not staff (no worker role) gets validation.exists (edge
 * case "No worker role").
 */
class StaffAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['purpose'];
    }

    public function rules(): array
    {
        $business = CurrentBusiness::id();
        [$min, $max] = PettySettings::range('purpose');

        return [
            'party_id' => ['required', 'uuid', Rule::exists('parties', 'id')->where('business_id', $business)->where('status', Party::ACTIVE)],
            'amount' => ['required', ...FieldRules::money()],
            'from_account_id' => ['required', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $business)
                ->where('status', 'active')->where('is_payment_account', true)->where('is_hidden', false)],
            'given_on' => ['required', ...FieldRules::businessDate()],
            'purpose' => ['required', 'string', "min:{$min}", "max:{$max}"],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if (! $v->errors()->has('party_id') && $this->filled('party_id')
                && StaffCash::staffParty((string) CurrentBusiness::id(), (string) $this->input('party_id')) === null) {
                $v->errors()->add('party_id', __('validation.exists', ['attribute' => __('petty_cash.advance.party_id')]));
            }
        });
    }

    public function attributes(): array
    {
        return [
            'party_id' => __('petty_cash.advance.party_id'),
            'amount' => __('petty_cash.advance.amount'),
            'from_account_id' => __('petty_cash.advance.from_account_id'),
            'given_on' => __('petty_cash.advance.given_on'),
            'purpose' => __('petty_cash.advance.purpose'),
        ];
    }

    public function serviceData(): array
    {
        $v = $this->validated();

        return [
            'party_id' => (string) $v['party_id'],
            'amount_paisa' => Num::parse((string) $v['amount'], 2),
            'from_account_id' => (string) $v['from_account_id'],
            'given_on' => (string) $v['given_on'],
            'purpose' => trim((string) $v['purpose']),
        ];
    }
}
