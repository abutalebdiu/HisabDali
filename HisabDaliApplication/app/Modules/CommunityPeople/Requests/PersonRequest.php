<?php

namespace App\Modules\CommunityPeople\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\People;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * M48.01 One member or donor, new or changed. The fields of M10 of somebody
 * who is there already are taken only from whoever may change people there.
 * Added by hand (batch 29).
 */
class PersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function kind(): string
    {
        return $this->routeIs('panel.mosque_donors.*') ? People::DONOR : People::MEMBER;
    }

    protected function numericFields(): array
    {
        return ['number'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'village', 'address', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['name' => People::cleanName($this->input('name'))]);
    }

    /** Somebody picked from M10: nothing of the person is typed. */
    private function picked(): bool
    {
        return $this->isMethod('POST') && $this->filled('party_id');
    }

    private function facts(): bool
    {
        return ! $this->picked() && ($this->isMethod('POST') || Access::allows('core.party.party.update'));
    }

    public function rules(): array
    {
        $facts = $this->facts();
        $member = $this->kind() === People::MEMBER;

        return [
            'party_id' => $this->isMethod('POST') ? ['nullable', 'uuid'] : ['exclude'],
            'name' => $facts ? ['required', ...FieldRules::personName()] : ['exclude'],
            'mobile' => $facts ? ['nullable', ...FieldRules::mobile()] : ['exclude'],
            'village' => $facts ? ['nullable', ...FieldRules::shortText(100)] : ['exclude'],
            'address' => $facts ? ['nullable', ...FieldRules::shortText(250)] : ['exclude'],
            'number' => $member ? ['nullable', ...FieldRules::count(1, (int) CommunitySettings::get('number_max'))] : ['exclude'],
            'since' => ['nullable', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::longText(500)],
            'show_name' => $member ? ['exclude'] : ['nullable', 'boolean'],
            'same' => ['nullable', 'boolean'],
            'again' => ['nullable', 'boolean'],
            'form_key' => $this->isMethod('POST') ? ['nullable', 'uuid'] : ['exclude'],
            'both' => ['nullable', Rule::in(['1'])],
        ];
    }

    public function attributes(): array
    {
        return (array) __('community_people.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        // An unticked box sends nothing; somebody picked from M10 was not asked.
        $this->kind() === People::DONOR && ! $this->picked() && $v['show_name'] = $this->boolean('show_name');

        return array_diff_key($v, ['both' => 1]);
    }
}
