<?php

namespace App\Modules\StaffFunds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\StaffFunds\Support\FundSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M79.10 The rules of one part (tax, pf, gratuity). It can only be on with the name and day of who confirmed the rules. Added by hand (batch 26). */
class FundSettingsRequest extends FormRequest
{
    public const STEPS = 5;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['pf_own', 'pf_business', 'pf_min_months', 'vest_years.*', 'vest_percent.*', 'gratuity_days', 'gratuity_long_days', 'gratuity_long_after', 'gratuity_from_years'];
    }

    protected function textFields(): array
    {
        return ['by'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['on' => $this->boolean('on'), 'gratuity_round' => $this->boolean('gratuity_round')] + (is_string($this->input('day')) ? ['day' => trim((string) BanglaInput::digits($this->input('day')))] : []));
    }

    private function part(): string
    {
        return (string) $this->route('part');
    }

    public function rules(): array
    {
        return [
            'on' => ['boolean'],
            'by' => ['nullable', Rule::requiredIf($this->boolean('on')), 'min:3', ...FieldRules::shortText(120)],
            'day' => ['nullable', Rule::requiredIf($this->boolean('on')), ...FieldRules::businessDate()],
        ] + match ($this->part()) {
            'pf' => [
                'pf_own' => ['required', ...FieldRules::percent(), 'max:50'], 'pf_business' => ['required', ...FieldRules::percent(), 'max:50'], 'pf_min_months' => ['required', ...FieldRules::count(0, 120)],
                'vest_years' => ['array', 'max:'.self::STEPS], 'vest_years.*' => ['nullable', ...FieldRules::count(0, 40)], 'vest_percent' => ['array', 'max:'.self::STEPS], 'vest_percent.*' => ['nullable', ...FieldRules::count(0, 100)],
            ],
            'gratuity' => [
                'gratuity_days' => ['required', ...FieldRules::count(1, 366)], 'gratuity_long_days' => ['required', ...FieldRules::count(1, 366), 'gte:gratuity_days'], 'gratuity_long_after' => ['required', ...FieldRules::count(0, 60)], 'gratuity_round' => ['boolean'],
                'gratuity_from_years' => ['required', ...FieldRules::count(1, 40)], 'gratuity_allowances' => ['array', 'max:50'], 'gratuity_allowances.*' => ['string', 'max:40'],
            ],
            default => [],
        };
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->part() === 'pf' && $validator->errors()->isEmpty() && $this->steps() === null) {
                $validator->errors()->add('vest_years', __('staff_funds.errors.vesting'));
            }
        }];
    }

    /** Rising years with rising percents, or null when they are not. Empty: all of it from the first day. @return list<array{0: int, 1: int}>|null */
    private function steps(): ?array
    {
        $out = [];

        foreach ((array) $this->input('vest_percent') as $i => $percent) {
            $years = ((array) $this->input('vest_years'))[$i] ?? null;

            if (filled($percent) !== filled($years)) {
                return null;
            }

            if (filled($percent)) {
                $last = $out === [] ? [-1, -1] : end($out);

                if ((int) $years <= $last[0] || (int) $percent <= $last[1]) {
                    return null;
                }

                $out[] = [(int) $years, (int) $percent];
            }
        }

        return $out === [] ? [[0, 100]] : $out;
    }

    /** @return array<string, mixed> as FundSettings keeps them */
    public function settings(): array
    {
        $part = $this->part();
        $out = [$part.'_on' => $this->boolean('on') ? 1 : 0, $part.'_by' => $this->validated('by') ?: null, $part.'_day' => $this->validated('day') ?: null];

        if ($part === 'pf') {
            return $out + ['pf_own_bp' => Money::toPaisa((string) $this->validated('pf_own')), 'pf_business_bp' => Money::toPaisa((string) $this->validated('pf_business')), 'pf_min_months' => (int) $this->validated('pf_min_months'), 'pf_vesting' => $this->steps()];
        }

        return $part === 'gratuity' ? $out + ['gratuity_round' => $this->boolean('gratuity_round') ? 1 : 0, 'gratuity_allowances' => array_values((array) $this->validated('gratuity_allowances', []))]
            + array_map(intval(...), $this->safe()->only(['gratuity_days', 'gratuity_long_days', 'gratuity_long_after', 'gratuity_from_years'])) : $out;
    }

    public function attributes(): array
    {
        return (array) __('staff_funds.fields') + ['by' => __('staff_funds.fields.confirmed_by'), 'day' => __('staff_funds.fields.confirmed_on'), 'vest_years.*' => __('staff_funds.fields.vest_years'), 'vest_percent.*' => __('staff_funds.fields.vest_percent')];
    }
}
