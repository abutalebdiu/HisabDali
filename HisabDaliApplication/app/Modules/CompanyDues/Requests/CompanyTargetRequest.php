<?php

namespace App\Modules\CompanyDues\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CompanyDues\Models\CompanyTarget;
use App\Modules\CompanyDues\Support\CompanySettings;
use App\Modules\CompanyDues\Support\Targets;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

/** M60.03 A target of a company: a month, quarter or year in one tap, or own days. Added by hand (batch 36). */
class CompanyTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['target', 'reward_percent', 'reward_rate'];
    }

    protected function textFields(): array
    {
        return ['reward'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $span = is_string($this->input('span')) ? $this->input('span') : '';
        $days = Targets::spans()[$span] ?? null;
        $day = fn (string $key) => is_string($this->input($key)) ? trim((string) BanglaInput::digits($this->input($key))) : $this->input($key);
        $this->merge(['from_on' => $days[0] ?? $day('from_on'), 'to_on' => $days[1] ?? $day('to_on')]);
    }

    public function rules(): array
    {
        return [
            'form_key' => $this->isMethod('POST') ? ['required', 'uuid'] : ['exclude'],
            'span' => ['required', ...FieldRules::oneOf([...array_keys(Targets::spans()), 'own'])],
            'from_on' => ['required', 'date_format:Y-m-d'],
            'to_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_on'],
            'measure' => ['required', ...FieldRules::oneOf(CompanyTarget::measures())],
            'target' => ['required', ...($this->input('measure') === 'money' ? FieldRules::money() : [...FieldRules::quantity(), 'gt:0'])],
            'reward' => ['nullable', ...FieldRules::shortText(200)],
            'reward_percent' => ['nullable', ...FieldRules::percent()],
            'reward_rate' => ['nullable', ...FieldRules::money()],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->hasAny(['from_on', 'to_on', 'reward_percent', 'reward_rate', 'measure'])) {
                return;
            }

            $most = (int) CompanySettings::get('target_days_max');
            CarbonImmutable::parse($this->input('from_on'))->diffInDays(CarbonImmutable::parse($this->input('to_on'))) >= $most && $v->errors()->add('to_on', __('company_dues.errors.too_long', ['n' => \App\Support\Display::number($most)]));

            if ((float) $this->input('reward_rate') > 0) {
                (float) $this->input('reward_percent') > 0 && $v->errors()->add('reward_rate', __('company_dues.errors.one_reward'));
                $this->input('measure') === 'money' && $v->errors()->add('reward_rate', __('company_dues.errors.rate_money'));
            }
        }];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('company_dues.target.fields'));
    }
}
