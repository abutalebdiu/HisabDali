<?php

namespace App\Modules\DairyBreeding\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DairyBreeding\Support\BreedingSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Requests\RecordRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M58.03 One step of breeding; the rules of the step in the address. A calf without a sex and without "dead" is an empty row. Added by hand (batch 35). */
class BreedingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['cost'];
    }

    protected function textFields(): array
    {
        return ['semen', 'by_whom', 'note', 'calves.*.name', 'calves.*.tag'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['on', 'expected_on', 'dry_on', 'served_on'] as $day) {
            is_string($this->input($day)) && $this->merge([$day => trim((string) BanglaInput::digits($this->input($day)))]);
        }

        if ($this->route('step') === 'calve') {
            $this->merge(['calves' => array_filter((array) $this->input('calves', []), fn ($c) => is_array($c) && filled($c['how'] ?? null))]);
        }

        // Nothing typed as cost means no cost.
        $this->route('step') === 'serve' && $this->merge(['cost' => filled($this->input('cost')) ? $this->input('cost') : null]);
    }

    public function rules(): array
    {
        $step = (string) $this->route('step');
        $words = fn (int $most) => ['nullable', ...FieldRules::shortText($most)];
        $plan = ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.BreedingSettings::after(BreedingSettings::today(), -(int) BreedingSettings::get('expected_max')), 'before_or_equal:'.BreedingSettings::after(BreedingSettings::today(), (int) BreedingSettings::get('expected_max'))];
        $cost = $step === 'serve' && filled($this->input('cost')) && in_array('bought', RecordRequest::sources(), true);

        return ['form_key' => ['required', 'uuid']] + ($step === 'days' ? [] : ['on' => ['required', ...FieldRules::businessDate()], 'note' => $words(300)]) + match ($step) {
            'serve' => [
                'way' => ['required', ...FieldRules::oneOf(['ai', 'bull'])], 'semen' => $words(100), 'by_whom' => $words(100),
                'cost' => $cost ? ['required', ...FieldRules::money()] : ['exclude'],
                'pay' => $cost ? ['required', ...FieldRules::oneOf(['now', 'due'])] : ['exclude'],
                'payment_account_id' => $cost && $this->input('pay') !== 'due' ? ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
                'party_id' => $cost ? ['nullable', 'required_if:pay,due', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude'],
            ],
            'known' => ['served_on' => ['nullable', ...FieldRules::businessDate()], 'expected_on' => $plan],
            'check' => ['yes' => ['required', 'boolean'], 'expected_on' => $plan],
            'days' => ['expected_on' => $plan, 'dry_on' => $plan],
            'calve' => [
                'calves' => ['required', 'array', 'max:'.(int) BreedingSettings::get('calves_max')],
                'calves.*.how' => ['required', ...FieldRules::oneOf(['female', 'male', 'dead'])],
                'calves.*.name' => $words(100),
                'calves.*.tag' => $words(40),
            ],
            default => [],
        };
    }

    public function messages(): array
    {
        return ['calves.required' => __('dairy_breeding.errors.calves'), 'yes.required' => __('dairy_breeding.errors.yes')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('dairy_breeding.fields')) + ['calves.*.name' => __('dairy_breeding.fields.name'), 'calves.*.tag' => __('dairy_breeding.fields.tag'), 'calves.*.how' => __('dairy_breeding.fields.how')];
    }

    /** @return array<string, mixed> as the steps of Breeding take it */
    public function details(): array
    {
        $v = $this->validated();

        if (isset($v['cost'])) {
            $v += ['source' => 'bought', 'cost_paisa' => Money::toPaisa((string) $v['cost'])];
        }
        if (isset($v['calves'])) {
            $v['calves'] = array_values(array_map(fn (array $c) => ['alive' => $c['how'] !== 'dead', 'sex' => $c['how'] === 'dead' ? null : $c['how'], 'name' => $c['name'] ?? null, 'tag' => $c['tag'] ?? null], $v['calves']));
        }

        return ['form_key' => strtolower((string) $v['form_key'])] + $v;
    }
}
