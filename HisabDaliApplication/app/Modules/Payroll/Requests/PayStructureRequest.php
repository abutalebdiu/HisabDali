<?php

namespace App\Modules\Payroll\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayStructure;
use App\Modules\Payroll\Support\PayrollSettings;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/** M79.04 The pay of one employee from a day on: taka and percent as typed, kept in paisa and hundredths. Added by hand (batch 19). */
class PayStructureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['basic', 'allow.*.value', 'piece.*', 'over_times', 'over_taka', 'commission_percent'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // Nothing typed is nothing, not a wrong number.
        $this->merge([
            'allow' => array_filter(array_map(fn ($a) => is_array($a) ? $a : [], (array) $this->input('allow')), fn ($a) => filled($a['value'] ?? null)),
            'piece' => array_filter((array) $this->input('piece'), fn ($v) => filled($v)),
        ]);
    }

    public function rules(): array
    {
        $most = 'max:'.(int) PayrollSettings::get('max_taka');
        $kind = (string) $this->input('kind');
        $needsBasic = in_array($kind, ['monthly', 'daily', 'hourly'], true);

        return [
            'starts_on' => ['required', ...FieldRules::planDate(), 'before_or_equal:'.Carbon::now('Asia/Dhaka')->addYear()->toDateString()],
            'kind' => ['required', ...FieldRules::oneOf(PayStructure::KINDS)],
            'basic' => [$needsBasic ? 'required' : 'nullable', ...($needsBasic ? FieldRules::money() : FieldRules::moneyOrZero()), $most],
            'allow' => ['array'],
            'allow.*.way' => ['required', ...FieldRules::oneOf(['taka', 'percent'])],
            'allow.*.value' => ['required', ...FieldRules::moneyOrZero(), $most],
            'piece' => ['array'],
            'piece.*' => [...FieldRules::moneyOrZero(), $most],
            'over_way' => ['required', ...FieldRules::oneOf(PayStructure::OVER_WAYS)],
            'over_times' => ['exclude_unless:over_way,times', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:5'],
            'over_taka' => ['exclude_unless:over_way,fixed', 'required', ...FieldRules::money(), $most],
            'commission_from' => ['exclude_unless:kind,commission', 'required', ...FieldRules::oneOf(['sales', 'hand', 'salon'])],
            'commission_percent' => ['exclude_unless:kind,commission', 'exclude_unless:commission_from,sales', 'required', ...FieldRules::percent(), 'min:0.01'],
            'absence_by' => ['nullable', ...FieldRules::oneOf(PayrollSettings::ABSENCE_BY)],
            'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ((array) $this->input('allow') as $key => $allowance) {
                if (($allowance['way'] ?? null) === 'percent' && is_numeric($allowance['value']) && $allowance['value'] > 100) {
                    $validator->errors()->add('allow.'.$key.'.value', __('payroll.errors.percent'));
                }
            }

            if ($this->input('kind') === 'piece' && $validator->errors()->isEmpty() && $this->pieces() === []) {
                $validator->errors()->add('piece', __('payroll.errors.no_rate'));
            }
        }];
    }

    /** As the table keeps it. @return array<string, mixed> */
    public function terms(): array
    {
        $data = $this->validated();
        $kind = (string) $data['kind'];

        return [
            'kind' => $kind, 'basic_paisa' => filled($data['basic'] ?? null) ? Money::toPaisa($data['basic']) : 0, 'allowances' => $this->allowances(), 'pieces' => $kind === 'piece' ? $this->pieces() : [],
            'over_way' => $data['over_way'], 'over_times' => isset($data['over_times']) ? Money::toPaisa($data['over_times']) : 0, 'over_paisa' => isset($data['over_taka']) ? Money::toPaisa($data['over_taka']) : 0,
            'commission_from' => $data['commission_from'] ?? 'hand', 'commission_bp' => isset($data['commission_percent']) ? Money::toPaisa($data['commission_percent']) : 0, 'absence_by' => $data['absence_by'] ?? null,
        ];
    }

    /** @return list<array{key: string, name: ?string, way: string, value: int}> */
    private function allowances(): array
    {
        $names = $this->names('allowance');
        $out = [];

        foreach ((array) $this->input('allow') as $key => $allowance) {
            $value = Money::toPaisa((string) $allowance['value']);

            // House rent and medical allowance have their name in both languages; the others are the business's own.
            if ($value > 0 && (in_array($key, ['house', 'medical'], true) || isset($names[$key]))) {
                $out[] = ['key' => (string) $key, 'name' => $names[$key]['name'] ?? null, 'way' => (string) $allowance['way'], 'value' => $value];
            }
        }

        return $out;
    }

    /** @return list<array{id: string, name: string, unit: ?string, rate_paisa: int}> */
    private function pieces(): array
    {
        $names = $this->names('piece');
        $out = [];

        foreach ((array) $this->input('piece') as $id => $rate) {
            if (isset($names[$id]) && ($paisa = Money::toPaisa((string) $rate)) > 0) {
                $out[] = ['id' => (string) $id, 'name' => $names[$id]['name'], 'unit' => $names[$id]['unit'], 'rate_paisa' => $paisa];
            }
        }

        return $out;
    }

    /** @return array<string, array{name: string, unit: ?string}> */
    private function names(string $kind): array
    {
        return PayItem::query()->where('kind', $kind)->get()->mapWithKeys(fn (PayItem $i) => [(string) $i->getKey() => ['name' => (string) $i->getAttribute('name'), 'unit' => $i->unit]])->all();
    }

    public function attributes(): array
    {
        return (array) __('payroll.fields') + ['allow.*.value' => __('payroll.fields.amount'), 'allow.*.way' => __('payroll.fields.way'), 'piece.*' => __('payroll.fields.rate')];
    }
}
