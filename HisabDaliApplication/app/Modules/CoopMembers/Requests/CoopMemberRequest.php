<?php

namespace App\Modules\CoopMembers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CoopMembers\Support\Members;
use App\Support\Access\Access;
use App\Support\FieldRules;

/**
 * M49.01 One member, new or changed. The fields of M10 of somebody who is
 * there already are taken only from whoever may change people there. No
 * number of an identity card is asked. Added by hand (batch 30).
 */
class CoopMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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
        return ['name', 'village', 'address', 'note', 'guardian', 'occupation', 'nominee_name', 'nominee_relation', 'nominee_share'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(array_map(People::cleanName(...), array_intersect_key($this->all(), array_flip(['name', 'guardian', 'nominee_name']))));
    }

    /** Somebody picked from M10: nothing of the person is typed. */
    private function picked(): bool
    {
        return $this->isMethod('POST') && $this->filled('party_id');
    }

    public function rules(): array
    {
        $new = $this->isMethod('POST');
        $facts = ! $this->picked() && ($new || Access::allows('core.party.party.update'));
        $name = ['nullable', ...FieldRules::personName()];

        return [
            'party_id' => $new ? ['nullable', 'uuid'] : ['exclude'],
            'name' => $facts ? ['required', ...FieldRules::personName()] : ['exclude'],
            'mobile' => $facts ? ['nullable', ...FieldRules::mobile()] : ['exclude'],
            'village' => $facts ? ['nullable', ...FieldRules::shortText(100)] : ['exclude'],
            'address' => $facts ? ['nullable', ...FieldRules::shortText(250)] : ['exclude'],
            'number' => ['nullable', ...FieldRules::count(1, (int) CommunitySettings::get('number_max'))],
            'since' => ['nullable', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::longText(500)],
            'guardian' => $name, 'nominee_name' => $name,
            'occupation' => ['nullable', ...FieldRules::shortText(60)],
            'nominee_relation' => ['nullable', ...FieldRules::shortText(60)],
            'nominee_share' => ['nullable', ...FieldRules::shortText(100)],
            'introducer_id' => ['nullable', 'uuid'], 'group_id' => ['nullable', 'uuid'],
            'sms_ok' => ['nullable', 'boolean'], 'same' => ['nullable', 'boolean'], 'again' => ['nullable', 'boolean'],
            'form_key' => $new ? ['nullable', 'uuid'] : ['exclude'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('coop_members.fields') + (array) __('community_people.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        // Nothing was asked of somebody picked from M10; an unticked box sends nothing.
        return $this->picked() ? array_diff_key($v, array_flip([...Members::FIELDS, 'note', 'number'])) : ['sms_ok' => $this->boolean('sms_ok')] + $v;
    }
}
