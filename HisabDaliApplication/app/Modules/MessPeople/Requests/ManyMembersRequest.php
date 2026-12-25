<?php

namespace App\Modules\MessPeople\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\MessPeople\Support\MemberForm;
use App\Support\FieldRules;

/** M54.01 A table of ten rows: who lives here. Rows without a name are left out. Added by hand (batch 33). */
class ManyMembersRequest extends FormRequest
{
    public const ROWS = 10;

    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['rows.*.opening'];
    }

    protected function mobileFields(): array
    {
        return ['rows.*.mobile'];
    }

    protected function textFields(): array
    {
        return ['rows.*.name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $rows = array_filter((array) $this->input('rows', []), fn ($r) => is_array($r) && (filled($r['name'] ?? null) || filled($r['mobile'] ?? null) || filled($r['seat_id'] ?? null) || filled($r['opening'] ?? null)));
        $this->merge(['rows' => array_map(fn (array $r) => ['name' => People::cleanName($r['name'] ?? null)] + $r, $rows)]);
    }

    public function rules(): array
    {
        return ['joined_on' => ['required', ...FieldRules::businessDate()], 'form_key' => ['required', 'uuid'], 'rows' => ['required', 'array', 'max:'.self::ROWS],
            'rows.*.name' => ['required', ...FieldRules::personName()], 'rows.*.mobile' => ['nullable', 'distinct', ...FieldRules::mobile()], 'rows.*.seat_id' => ['nullable', 'uuid', 'distinct'],
            'rows.*.same' => ['nullable', 'boolean'], 'rows.*.again' => ['nullable', 'boolean']] + (MemberForm::opens() ? MessMemberRequest::openingRules('rows.*.') : []);
    }

    /** @return array<int, array<string, mixed>> each for Members::join */
    public function rows(): array
    {
        $v = $this->validated();

        return array_map(fn (array $r) => array_intersect_key($r, array_flip(['name', 'mobile', 'seat_id'])) + ['joined_on' => $v['joined_on'], 'same' => (bool) ($r['same'] ?? false), 'again' => (bool) ($r['again'] ?? false), 'opening_paisa' => MessMemberRequest::openingPaisa($r)], $v['rows']);
    }

    public function messages(): array
    {
        return ['rows.required' => __('mess_people.many.nobody')];
    }

    public function attributes(): array
    {
        $names = (array) __('mess_members.fields') + (array) __('mess_people.fields');

        return ['joined_on' => $names['joined_on']] + array_combine(array_map(fn ($k) => 'rows.*.'.$k, array_keys($names)), array_values($names));
    }
}
