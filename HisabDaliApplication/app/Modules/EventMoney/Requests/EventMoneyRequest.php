<?php

namespace App\Modules\EventMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M68.03 Money for an event, its bill, calling it off, and money that is over. Added by hand (batch 40). */
class EventMoneyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['paid', 'keep', 'back'];
    }

    protected function textFields(): array
    {
        return ['reason', 'why', 'override_reason'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999999'];
        $words = ['nullable', ...FieldRules::shortText(200)];

        return ['form_key' => ['required', 'uuid'], 'paid' => $money, 'keep' => $money, 'back' => $money, 'billed_on' => ['nullable', 'date_format:Y-m-d'], 'reason' => $words, 'why' => $words, 'override_reason' => $words, 'stay' => ['nullable', 'boolean'],
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')]];
    }

    /** @return array<string, mixed> with keep_paisa and back_paisa */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (string $f) => filled($v[$f] ?? null) ? Money::toPaisa((string) $v[$f]) : 0;

        return $v + ['amount' => $v['paid'] ?? null, 'keep_paisa' => $paisa('keep'), 'back_paisa' => $paisa('back')];
    }

    public function attributes(): array
    {
        return (array) __('event_money.fields');
    }
}
