<?php

namespace App\Modules\StaffMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\StaffMoney\Requests\Concerns\TakaAndMonths;
use App\Modules\StaffMoney\Support\StaffMoneySettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M79.09 Paying one employee, or the ticked ones of a list. Added by hand (batch 19). */
class StaffPaymentRequest extends FormRequest
{
    use TakaAndMonths;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amounts.*', 'months'];
    }

    protected function textFields(): array
    {
        return ['reference', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->digitsIn(['day', 'first_month']);
        // Only the ticked ones; what stands beside the others is not looked at.
        $people = array_values(array_unique(array_filter((array) $this->input('people'), is_string(...))));
        $this->merge(['people' => $people, 'amounts' => array_intersect_key((array) $this->input('amounts'), array_flip($people)), 'more' => $this->boolean('more')]);
    }

    public function rules(): array
    {
        return [
            'people' => ['required', 'array', 'min:1', 'max:'.(int) StaffMoneySettings::get('people_max')],
            'people.*' => ['uuid'],
            'amounts' => ['array'],
            'amounts.*' => ['required', ...FieldRules::money()],
            'account_id' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'run_id' => ['nullable', 'uuid'],
            'reference' => ['nullable', ...FieldRules::shortText(60)],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'key' => ['required', 'uuid'],
            'more' => ['boolean'],
            'months' => ['nullable', Rule::requiredIf($this->boolean('more')), ...FieldRules::count(1, (int) StaffMoneySettings::get('months_max'))],
            'first_month' => ['nullable', Rule::requiredIf($this->boolean('more')), 'date_format:Y-m'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ((array) $this->input('people') as $id) {
                if (! array_key_exists($id, (array) $this->input('amounts'))) {
                    $validator->errors()->add('amounts.'.$id, __('staff_payments.errors.amount'));
                }
            }

            $this->boolean('more') && $this->checkMonth($validator, 'first_month');
        }];
    }

    /** @return array<string, int> employee id => paisa */
    public function amounts(): array
    {
        return array_map(fn ($v) => $this->paisa($v), (array) $this->validated('amounts'));
    }

    /** @return array{account_id: string, day: string, key: string, run_id: ?string, reference: ?string, note: ?string} */
    public function details(): array
    {
        return ['account_id' => (string) $this->validated('account_id'), 'day' => (string) $this->validated('day'), 'key' => (string) $this->validated('key'), 'run_id' => $this->validated('run_id') ?: null, 'reference' => $this->validated('reference') ?: null, 'note' => $this->validated('note') ?: null];
    }

    public function attributes(): array
    {
        return (array) __('staff_payments.fields') + ['amounts.*' => __('staff_payments.fields.amount')];
    }
}
