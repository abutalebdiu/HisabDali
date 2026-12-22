<?php

namespace App\Modules\OnlinePayments\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M18.03 One gateway's keys, agreement, limits and switch. A key field left empty keeps the saved one. Added by hand (batch 15). */
class GatewayRequest extends FormRequest
{
    public const SWITCHES = ['enabled', 'fees_enabled', 'sandbox', 'holds_money', 'seller_pays_fee', 'refunds_by_api', 'refunds_auto'];

    public function authorize(): bool
    {
        abort_unless(in_array($this->route('gateway'), Gateways::keys(), true), 404);

        return true;
    }

    protected function numericFields(): array
    {
        return ['min_taka', 'max_taka', 'fee_percent'];
    }

    protected function textFields(): array
    {
        return ['agreement_no', 'legal_no', 'change_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(array_map(fn (string $k) => $this->boolean($k), array_combine(self::SWITCHES, self::SWITCHES)));
    }

    public function rules(): array
    {
        $rules = [
            ...array_fill_keys(self::SWITCHES, ['required', 'boolean']),
            // Older forms do not send it: then it stays as it is.
            'settle_mode' => ['nullable', ...FieldRules::oneOf([Gateways::PROVIDER, Gateways::PLATFORM])],
            'legal_no' => ['nullable', ...FieldRules::shortText(100)],
            'legal_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'agreement_no' => ['nullable', ...FieldRules::shortText(100)],
            'agreement_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dhaka')->toDateString()],
            'min_taka' => ['required', ...FieldRules::count(0, 1000000)],
            'max_taka' => ['required', ...FieldRules::count(0, 10000000)],
            'fee_percent' => ['required', ...FieldRules::percent()],
            'change_reason' => ['required', ...FieldRules::shortText(200), 'min:3'],
            'keys' => ['nullable', 'array'],
        ];

        foreach ((Gateways::DRIVERS[$this->route('gateway')])::fields() as $field => $long) {
            $rules['keys.'.$field] = ['nullable', 'string', 'max:'.($long ? 6000 : 200)];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $v): void {
            if ((int) $this->input('max_taka') > 0 && (int) $this->input('max_taka') < (int) $this->input('min_taka')) {
                $v->errors()->add('max_taka', __('online_payment.errors.limits'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function columns(): array
    {
        return [
            ...array_combine(self::SWITCHES, array_map(fn (string $k) => $this->boolean($k), self::SWITCHES)),
            // By itself only where it may be asked at all.
            'refunds_auto' => $this->boolean('refunds_auto') && $this->boolean('refunds_by_api'),
            ...($this->validated('settle_mode') ? ['settle_mode' => $this->validated('settle_mode')] : []),
            'legal_no' => $this->validated('legal_no') ?: null, 'legal_on' => $this->validated('legal_on') ?: null,
            'agreement_no' => $this->validated('agreement_no') ?: null, 'agreement_on' => $this->validated('agreement_on') ?: null,
            'min_paisa' => (int) $this->validated('min_taka') * 100, 'max_paisa' => (int) $this->validated('max_taka') * 100,
            // "1.85" percent is 185 hundredths.
            'fee_bp' => Money::toPaisa((string) $this->validated('fee_percent')),
        ];
    }

    /** Typed keys. @return array<string, string> */
    public function typedKeys(): array
    {
        return array_map(fn ($v) => trim((string) $v), array_filter((array) $this->validated('keys'), filled(...)));
    }

    public function attributes(): array
    {
        return (array) __('online_payment.gateways.fields') + collect((array) __('online_payment.gateways.keys'))->mapWithKeys(fn ($v, $k) => ['keys.'.$k => $v])->all();
    }
}
