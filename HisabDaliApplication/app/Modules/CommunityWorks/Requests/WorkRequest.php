<?php

namespace App\Modules\CommunityWorks\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M50.04, M51.03 A big repair, a project or an event, new or changed. Added by hand (batch 31). */
class WorkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['budget'];
    }

    protected function textFields(): array
    {
        return ['name', 'place', 'notes'];
    }

    public function rules(): array
    {
        $new = $this->isMethod('POST');

        return [
            'name' => ['required', ...FieldRules::shortText(120), 'min:2'],
            'is_event' => ['nullable', 'boolean'],
            'place' => ['nullable', ...FieldRules::shortText(160)],
            'fund_id' => ['nullable', 'uuid'],
            'budget' => ['nullable', ...FieldRules::money()],
            'starts_on' => ['required', ...FieldRules::planDate(), 'before_or_equal:2099-12-31'],
            'ends_on' => ['nullable', ...FieldRules::planDate(), 'before_or_equal:2099-12-31'],
            'notes' => ['nullable', ...FieldRules::longText(1000)],
            'started' => $new ? ['nullable', 'boolean'] : ['exclude'],
            'form_key' => $new ? ['required', 'uuid'] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('community_works.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return $v + ['budget_paisa' => blank($v['budget'] ?? null) ? null : Money::toPaisa((string) $v['budget'])];
    }
}
