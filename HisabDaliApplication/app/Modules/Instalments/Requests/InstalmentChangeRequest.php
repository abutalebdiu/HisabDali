<?php

namespace App\Modules\Instalments\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Instalments\Support\InstalmentSettings;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M13.10 New terms for what is left of a plan: how many instalments, or how much each; the days; the interest that is left. Added by hand (batch 21). */
class InstalmentChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['charge_left', 'instalment', 'every', 'count', 'remind_before_days', 'version'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = InstalmentSettings::range('reason');

        return [
            ...InstalmentPlanRequest::termRules(),
            'count' => ['nullable', 'required_without:instalment', ...FieldRules::count(1, (int) InstalmentSettings::get('max_count'))],
            'instalment' => ['nullable', ...FieldRules::money()],
            'charge_left' => ['nullable', ...FieldRules::moneyOrZero()],
            'reason' => ['required', ...FieldRules::shortText($max), "min:{$min}"],
            'version' => ['required', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => InstalmentPlanRequest::checkEvery($v, $this));
    }

    public function attributes(): array
    {
        return (array) __('instalments.fields');
    }

    /** @return array<string, mixed> */
    public function serviceData(): array
    {
        $v = $this->validated();
        $paisa = fn (string $key) => ($v[$key] ?? '') === '' ? null : Num::parse(ltrim((string) $v[$key], '+'), 2);

        return [
            'first_due_on' => $v['first_due_on'], 'freq' => $v['freq'], 'every' => (int) (($v['every'] ?? null) ?: 1),
            'count' => (int) ($v['count'] ?? 0), 'instalment_paisa' => $paisa('instalment'), 'charge_left_paisa' => $paisa('charge_left'),
            'remind_before_days' => ($v['remind_before_days'] ?? '') === '' ? null : (int) $v['remind_before_days'],
            'reason' => $v['reason'], 'version' => (int) $v['version'],
        ];
    }
}
