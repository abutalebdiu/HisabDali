<?php

namespace App\Modules\PettyCash\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\PettyCash\Support\PettySettings;
use App\Modules\Stock\Support\Num;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * Validation for topping up a M13.17 petty cash box (an account_transfer
 * voucher with the box as the receiving account). Added by hand. "Already
 * full" (MSG-M13.17-03), the same account and the from-account's balance
 * are checked by PettyBoxes::topUp.
 */
class TopUpRequest extends FormRequest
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
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'from_account_id' => ['required', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())
                ->where('status', 'active')->where('is_payment_account', true)->where('is_hidden', false)],
            'amount' => ['required', ...FieldRules::money()],
            'date' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText((int) PettySettings::get('note_max'))],
        ];
    }

    public function attributes(): array
    {
        return [
            'from_account_id' => __('petty_cash.top_up.from_account_id'),
            'amount' => __('petty_cash.top_up.amount'),
            'date' => __('petty_cash.top_up.date'),
            'note' => __('petty_cash.top_up.note'),
        ];
    }

    public function serviceData(): array
    {
        $v = $this->validated();

        return [
            'from_account_id' => (string) $v['from_account_id'],
            'amount_paisa' => Num::parse((string) $v['amount'], 2),
            'date' => (string) $v['date'],
            'note' => $v['note'] ?? null,
        ];
    }
}
