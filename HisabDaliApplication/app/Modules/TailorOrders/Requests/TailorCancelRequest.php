<?php

namespace App\Modules\TailorOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M62.03 An order is called off, or money that is over is settled. Added by hand (batch 37). */
class TailorCancelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['charge', 'back'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'];

        return ['form_key' => ['required', 'uuid'], 'reason' => ['nullable', ...FieldRules::shortText(200)], 'cloth_back' => ['nullable', 'boolean'], 'charge' => $money, 'back' => $money, 'keep' => ['nullable', 'boolean'], 'override_reason' => ['nullable', ...FieldRules::shortText(200)],
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')]];
    }

    /** As Orders::cancel() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $paisa = fn (string $f) => filled($v[$f] ?? null) ? Money::toPaisa((string) $v[$f]) : 0;

        return ['form_key' => $v['form_key'], 'reason' => $v['reason'] ?? null, 'cloth_back' => ! empty($v['cloth_back']), 'charge_paisa' => $paisa('charge'), 'back_paisa' => $paisa('back'), 'rest' => empty($v['keep']) ? 'later' : 'keep', 'account_id' => $v['account_id'] ?? null, 'override_reason' => $v['override_reason'] ?? null];
    }

    public function attributes(): array
    {
        return (array) __('tailor_orders.fields');
    }
}
