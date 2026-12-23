<?php

namespace App\Modules\ConProjects\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;

/** M45.01 A project; an empty contract sum means it is not agreed yet. Added by hand (batch 28). */
class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['contract', 'retention', 'defects_months', ...array_map(fn (string $k) => 'budget_'.$k, ConProject::BUDGET)];
    }

    protected function mobileFields(): array
    {
        return ['client_mobile'];
    }

    protected function textFields(): array
    {
        // Not the upazila: cleaning changes how some of its letters are kept, and then the list refuses it.
        return ['name', 'client_name', 'site_address', 'tender_no', 'work_order_no', 'notes'];
    }

    public function rules(): array
    {
        $day = ['date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'];
        [$least, $most] = (array) ProjectSettings::get('retention_percent');

        $rules = [
            'form_key' => ['nullable', 'uuid'],
            'name' => ['required', 'min:2', ...FieldRules::shortText(120)],
            'party_id' => ['nullable', 'uuid'],
            'client_name' => ['nullable', 'required_without:party_id', 'min:2', ...FieldRules::shortText(100)],
            'client_mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['nullable', 'boolean'],
            'site_address' => ['nullable', ...FieldRules::shortText(250)],
            'district' => ['nullable', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['nullable', 'string', 'max:100', Upazilas::rule($this->input('district'))],
            'contract' => ['nullable', ...FieldRules::money()],
            'starts_on' => ['required', ...$day],
            'ends_on' => ['nullable', ...$day, 'after_or_equal:starts_on'],
            'started' => ['nullable', 'boolean'],
            'is_government' => ['nullable', 'boolean'],
            'tender_no' => ['nullable', ...FieldRules::shortText(80)],
            'work_order_no' => ['nullable', ...FieldRules::shortText(80)],
            'retention' => ['nullable', ...FieldRules::percent(), 'min:'.$least, 'max:'.$most],
            'defects_months' => ['nullable', ...FieldRules::count(...(array) ProjectSettings::get('defects_months'))],
            'manager_membership_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', ...FieldRules::shortText(1000)],
        ];

        foreach (ConProject::BUDGET as $kind) {
            $rules['budget_'.$kind] = ['nullable', ...FieldRules::money()];
        }

        return $rules;
    }

    /** As Projects::create() and update() take it. @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();
        $paisa = fn (string $key) => filled($data[$key] ?? null) ? Money::toPaisa((string) $data[$key]) : null;
        $business = CurrentBusiness::get();
        $out = [
            'base_paisa' => $paisa('contract'), 'retention_bp' => filled($data['retention'] ?? null) ? (int) round((float) $data['retention'] * 100) : null,
            // The place of the business itself unless another one is picked: nobody is asked twice.
            'district' => $data['district'] ?? $business->district, 'upazila' => filled($data['district'] ?? null) ? ($data['upazila'] ?? null) : $business->upazila,
            'started' => (bool) ($data['started'] ?? false), 'is_government' => (bool) ($data['is_government'] ?? false), 'same_person' => (bool) ($data['same_person'] ?? false),
        ];

        foreach (ConProject::BUDGET as $kind) {
            $out['budget_'.$kind.'_paisa'] = $paisa('budget_'.$kind);
        }

        return $out + $data;
    }

    public function attributes(): array
    {
        return (array) __('con_projects.fields');
    }
}
