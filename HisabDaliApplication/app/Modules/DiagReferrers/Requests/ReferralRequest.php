<?php

namespace App\Modules\DiagReferrers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M77.03 A rate, a reckoning, money given, or taking one back. Added by hand (batch 45). */
class ReferralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['percent', 'each', 'amount'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['starts_on', 'until', 'day'] as $day) {
            is_string($this->input($day)) && $this->merge([$day => trim((string) BanglaInput::digits($this->input($day)))]);
        }
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');

        return match (true) {
            $this->routeIs('panel.diag_referrers.rates.add') => ['referrer_id' => ['nullable', 'string', 'uuid'], 'tests' => ['nullable', 'string', 'max:40', 'regex:/^(k:[a-z_]+|[0-9a-f-]{36})$/'], 'how' => ['required', ...FieldRules::oneOf(['percent', 'each'])],
                'percent' => ['nullable', 'required_if:how,percent', ...FieldRules::percent()], 'each' => ['nullable', 'required_if:how,each', ...FieldRules::moneyOrZero()], 'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-01-01']],
            $this->routeIs('panel.diag_referrers.reckon') => ['until' => ['required', ...FieldRules::businessDate()], 'seen' => ['required', 'integer'], 'form_key' => ['required', 'string', 'uuid']],
            $this->routeIs('panel.diag_referrers.give') => ['amount' => ['required', ...FieldRules::money()], 'account_id' => ['required', 'string', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'form_key' => ['required', 'string', 'uuid']],
            default => ['reason' => ['required', 'string', 'min:'.$min, 'max:'.min($max, 200)]],
        };
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('diag_referrers.fields'));
    }

    public function messages(): array
    {
        return ['percent.required_if' => __('diag_referrers.errors.rate'), 'each.required_if' => __('diag_referrers.errors.rate')];
    }
}
