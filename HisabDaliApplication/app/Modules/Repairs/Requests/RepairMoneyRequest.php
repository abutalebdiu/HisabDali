<?php

namespace App\Modules\Repairs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Repairs\Support\RepairSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M63.03 The forms with money of a ticket: money taken, the price, handing back, calling off, what is over. Added by hand (batch 38). */
class RepairMoneyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['price', 'paid', 'work', 'rates.*', 'discount_value'];
    }

    protected function textFields(): array
    {
        return ['reason', 'why', 'override_reason'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.RepairSettings::get('price_max_taka')];

        return [
            'form_key' => ['nullable', 'uuid'], 'price' => $money, 'paid' => $money, 'work' => $money, 'rates' => ['nullable', 'array', 'max:'.RepairSettings::get('parts_max')], 'rates.*' => $money,
            'discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])], 'discount_value' => $money,
            'agreed_on' => ['nullable', 'date_format:Y-m-d'], 'agreed_how' => ['nullable', 'string', 'in:phone,shop'], 'yes' => ['nullable', 'boolean'], 'why' => ['nullable', ...FieldRules::shortText(200)],
            'rest' => ['nullable', 'string', 'in:back,later,keep'], 'reason' => ['nullable', ...FieldRules::shortText(200)], 'override_reason' => ['nullable', ...FieldRules::shortText(200)],
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
        ];
    }

    public function paisa(string $field): int
    {
        return filled($this->validated($field)) ? Money::toPaisa((string) $this->validated($field)) : 0;
    }

    /** What happens to money that is over; keeping it needs repair.manage. */
    public function rest(): string
    {
        $rest = (string) ($this->validated('rest') ?? 'later');

        return $rest === 'keep' && ! Access::allows('commerce.phone_shop.repair.manage') ? 'later' : $rest;
    }

    /** As RepairMoney::handBack() takes it. @return array<string, mixed> */
    public function handing(): array
    {
        $v = $this->validated();

        return ['form_key' => $v['form_key'] ?? null, 'work_paisa' => $this->paisa('work'), 'rates' => array_map(fn ($taka) => Money::toPaisa((string) $taka), array_filter((array) ($v['rates'] ?? []), filled(...))), 'discount_type' => $v['discount_type'] ?? 'amount', 'discount_value' => $v['discount_value'] ?? null,
            'amount' => $v['paid'] ?? null, 'account_id' => $v['account_id'] ?? null, 'rest' => $this->rest(), 'override_reason' => $v['override_reason'] ?? null];
    }

    public function attributes(): array
    {
        $words = (array) __('repairs.fields');

        return $words + ['rates.*' => $words['rate']];
    }
}
