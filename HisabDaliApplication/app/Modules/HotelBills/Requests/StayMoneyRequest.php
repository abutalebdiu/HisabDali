<?php

namespace App\Modules\HotelBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Requests\HotelStayRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M69.04 Money for a stay, the bill of rooms so far, check-out and taking it back, calling off, and money that is over. Added by hand (batch 41). */
class StayMoneyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['paid', 'keep', 'back', 'agent', 'discount_value', 'seen'];
    }

    protected function textFields(): array
    {
        return ['reason', 'why', 'override_reason'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999999'];
        $words = ['nullable', ...HotelStayRequest::noNumber(), ...FieldRules::shortText(200)];

        return ['form_key' => ['required', 'uuid'], 'paid' => $money, 'keep' => $money, 'back' => $money, 'agent' => $money, 'reason' => $words, 'why' => $words, 'override_reason' => $words, 'stay' => ['nullable', 'boolean'],
            'day' => ['nullable', 'date_format:Y-m-d'], 'rest' => ['nullable', 'boolean'], 'seen' => ['nullable', 'integer', 'min:0'], 'state' => ['nullable', ...FieldRules::oneOf([HotelStay::CANCELLED, HotelStay::NO_SHOW])],
            'discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])], 'discount_value' => $this->input('discount_type') === 'percent' ? ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'] : $money,
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')]];
    }

    /** @return array<string, mixed> as StayMoney takes it */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (string $f) => filled($v[$f] ?? null) ? Money::toPaisa((string) $v[$f]) : 0;

        return $v + ['amount' => $v['paid'] ?? null, 'keep_paisa' => $paisa('keep'), 'back_paisa' => $paisa('back'), 'bill_rest' => ! empty($v['rest']), 'seen_paisa' => filled($v['seen'] ?? null) ? (int) $v['seen'] : null];
    }

    public function messages(): array
    {
        return array_fill_keys(['reason.not_regex', 'why.not_regex', 'override_reason.not_regex'], __('hotel_stays.errors.number_in_words'));
    }

    public function attributes(): array
    {
        return (array) __('hotel_bills.fields');
    }
}
