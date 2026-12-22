<?php

namespace App\Modules\Hr\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Hr\Support\HrSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** M79.01 Adding or changing an employee; the pay itself is not asked (M79.04). Added by hand (batch 18). */
class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['nid'];
    }

    protected function mobileFields(): array
    {
        return ['mobile', 'emergency_mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'new_post', 'new_section', 'emergency_name', 'emergency_relation', 'note'];
    }

    protected function prepareForValidation(): void
    {
        // Dashes and spaces in a typed number are only for reading.
        if (is_string($this->input('nid'))) {
            $this->merge(['nid' => str_replace(['-', '.', ' '], '', $this->input('nid'))]);
        }

        parent::prepareForValidation();
        $this->merge(['same_person' => $this->boolean('same_person'), 'remove_nid' => $this->boolean('remove_nid')]);
    }

    public function rules(): array
    {
        $employee = $this->employee();
        $lengths = implode('|', array_map(fn ($n) => '\d{'.(int) $n.'}', (array) HrSettings::get('nid_lengths')));
        $logins = array_map('strval', array_keys(Employees::freeLogins(CurrentBusiness::get(), $employee?->membership_id)));

        return [
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['boolean'],
            'post_id' => ['nullable', 'uuid', $this->listed('hr_posts', $employee?->post_id)->where('kind', 'post')],
            'new_post' => ['nullable', ...FieldRules::shortText(60)],
            'section_id' => ['nullable', 'uuid', $this->listed('hr_posts', $employee?->section_id)->where('kind', 'section')],
            'new_section' => ['nullable', ...FieldRules::shortText(60)],
            'shift_id' => ['nullable', 'uuid', $this->listed('hr_shifts', $employee?->shift_id)],
            'joined_on' => ['required', ...FieldRules::businessDate()],
            'pay_kind' => ['required', ...FieldRules::oneOf(Employee::PAY_KINDS)],
            'membership_id' => ['nullable', 'uuid', Rule::in($logins)],
            'emergency_name' => ['nullable', 'required_with:emergency_mobile', ...FieldRules::personName()],
            'emergency_relation' => ['nullable', ...FieldRules::shortText(40)],
            'emergency_mobile' => ['nullable', 'required_with:emergency_name', ...FieldRules::mobile()],
            'nid' => ['nullable', 'string', 'regex:/^(?:'.$lengths.')$/'],
            'remove_nid' => ['boolean'],
            'photo' => ['nullable', 'file', 'image', 'mimes:'.implode(',', (array) HrSettings::get('photo_mimes')), 'max:'.(int) HrSettings::get('photo_kb')],
            'note' => ['nullable', ...FieldRules::shortText(500)],
        ];
    }

    /**
     * As Employees::create() and change() take it: an NID left empty stays as it was, unless it is to be taken away.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $data = collect(['name', 'mobile', 'post_id', 'section_id', 'shift_id', 'joined_on', 'pay_kind', 'membership_id', 'emergency_name', 'emergency_relation', 'emergency_mobile', 'note'])
            ->mapWithKeys(fn (string $key) => [$key => $this->validated($key) ?: null])->all();

        if (filled($this->validated('nid'))) {
            $data['nid'] = $this->validated('nid');
        } elseif ($this->validated('remove_nid')) {
            $data['nid'] = null;
        }

        return $data;
    }

    public function messages(): array
    {
        return ['nid.regex' => __('hr.errors.nid', ['lengths' => Display::digits(implode(', ', (array) HrSettings::get('nid_lengths')))])];
    }

    public function attributes(): array
    {
        return (array) __('hr.fields');
    }

    private function employee(): ?Employee
    {
        return $this->route('employee');
    }

    /** One of this business's list that is on, or the one the employee has now. */
    private function listed(string $table, ?string $keep): Exists
    {
        return Rule::exists($table, 'id')->where('business_id', CurrentBusiness::id())->where(fn ($q) => $q->where('active', true)->when($keep, fn ($k) => $k->orWhere('id', $keep)));
    }
}
