<?php

namespace App\Modules\LaundryClaims\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M43.05 The laundry's own rule for what is proposed for clothes. Empty = no rule. Added by hand (batch 27). */
class ClaimRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['times', 'ages.*.months', 'ages.*.percent'];
    }

    public function rules(): array
    {
        return [
            'times' => ['nullable', ...FieldRules::count(1, (int) LaundrySettings::get('claim_times_max'))],
            'ages' => ['nullable', 'array', 'max:'.(int) LaundrySettings::get('claim_ages_max')],
            'ages.*.months' => ['nullable', 'required_with:ages.*.percent', ...FieldRules::count(1, 600)],
            'ages.*.percent' => ['nullable', 'required_with:ages.*.months', ...FieldRules::count(0, 100)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $months = array_column($this->ages(), 'months');

            if (count($months) !== count(array_unique($months))) {
                $v->errors()->add('ages', __('laundry_claims.errors.same_age'));
            }
        });
    }

    public function attributes(): array
    {
        return ['times' => __('laundry_claims.rules.times'), 'ages.*.months' => __('laundry_claims.rules.months'), 'ages.*.percent' => __('laundry_claims.rules.percent')];
    }

    /** @return list<array{months: int, percent: int}> */
    public function ages(): array
    {
        $rows = array_filter((array) $this->input('ages'), fn ($r) => is_array($r) && filled($r['months'] ?? null) && filled($r['percent'] ?? null));

        return array_values(array_map(fn ($r) => ['months' => (int) $r['months'], 'percent' => (int) $r['percent']], $rows));
    }
}
