<?php

namespace App\Modules\AssetCare\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M33.03 A service plan: what, for which asset, how often by day and/or by km or hours. Added by hand (batch 21). */
class AssetServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['every_n', 'every_run', 'start_value', 'now_value', 'remind_days', 'remind_run', 'expected'];
    }

    protected function textFields(): array
    {
        return ['name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['start_on' => is_string($this->input('start_on')) ? trim((string) BanglaInput::digits($this->input('start_on'))) : $this->input('start_on')]);

        // The boxes of units always send something; they only count next to a number.
        $this->merge(['every_unit' => filled($this->input('every_n')) ? $this->input('every_unit') : null, 'run_kind' => filled($this->input('every_run')) ? $this->input('run_kind') : null]);
    }

    public function rules(): array
    {
        $unit = in_array($this->input('every_unit'), AssetService::UNITS, true) ? (string) $this->input('every_unit') : 'day';
        $value = ['numeric', 'decimal:0,1', 'min:0', 'max:'.(int) AssetCareSettings::get('value_max')];

        return [
            'asset_id' => $this->isMethod('POST') ? ['required', 'uuid'] : ['exclude'],
            'name' => ['required', 'min:2', ...FieldRules::shortText(100)],
            'every_n' => ['nullable', 'required_without:every_run', ...FieldRules::count(1, (int) ((array) AssetCareSettings::get('every_max'))[$unit])],
            'every_unit' => ['nullable', 'required_with:every_n', ...FieldRules::oneOf(AssetService::UNITS)],
            'every_run' => ['nullable', 'numeric', 'decimal:0,1', 'min:1', 'max:'.(int) AssetCareSettings::get('run_max')],
            'run_kind' => ['nullable', 'required_with:every_run', ...FieldRules::oneOf(AssetReading::KINDS)],
            'start_on' => ['required', ...FieldRules::businessDate()],
            'start_value' => ['nullable', 'required_with:every_run', ...$value],
            'now_value' => ['nullable', ...$value],
            'remind_days' => ['nullable', ...FieldRules::count(0, (int) AssetCareSettings::get('remind_days_max'))],
            'remind_run' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:'.(int) AssetCareSettings::get('run_max')],
            'expected' => ['nullable', ...FieldRules::moneyOrZero()],
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'note' => ['nullable', ...FieldRules::longText(500)],
        ];
    }

    /** @return array<string, mixed> as AssetServices::create() takes it */
    public function details(): array
    {
        $v = fn (string $key) => ($x = $this->validated($key)) === '' ? null : $x;
        $n = fn (string $key) => $v($key) === null ? null : (float) $v($key);

        return [
            'name' => (string) $v('name'), 'every_n' => $v('every_n') === null ? null : (int) $v('every_n'), 'every_unit' => $v('every_unit'), 'every_run' => $n('every_run'), 'run_kind' => $v('run_kind'),
            'start_on' => (string) $v('start_on'), 'start_value' => $n('start_value'), 'now_value' => $n('now_value'), 'remind_days' => (int) ($v('remind_days') ?? 0), 'remind_run' => $n('remind_run'),
            'expected_paisa' => $v('expected') === null ? null : Money::toPaisa((string) $v('expected')), 'party_id' => $v('party_id'), 'note' => $v('note'),
        ];
    }

    public function messages(): array
    {
        return ['every_n.required_without' => __('asset_care.errors.no_interval')];
    }

    public function attributes(): array
    {
        return (array) __('asset_care.fields');
    }
}
