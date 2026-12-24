<?php

namespace App\Modules\CommunityPeople\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Support\PeoplePages;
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
        return PeoplePages::kind($this);
    }

    /** A club asks a little more: the kind of a member, and whether a donor gives from abroad (batch 31). */
    private function club(string $kind): bool
    {
        return $this->kind() === $kind && PeoplePages::house($this) === PeoplePages::CLUB && ! $this->picked();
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
        return ['name', 'village', 'address', 'note', 'member_kind_words', 'donor_country'];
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
            'member_kind' => $this->club(People::MEMBER) ? ['nullable', Rule::in(ClubSettings::KINDS)] : ['exclude'],
            'member_kind_words' => $this->club(People::MEMBER) && $this->input('member_kind') === ClubSettings::OWN ? ['required', ...FieldRules::shortText(60)] : ['exclude'],
            'donor_from' => $this->club(People::DONOR) ? ['nullable', Rule::in(ClubSettings::ABROAD)] : ['exclude'],
            'donor_country' => $this->club(People::DONOR) && $this->filled('donor_from') ? ['required', ...FieldRules::shortText(60), fn (string $a, mixed $v, \Closure $no) => is_string($v) && ClubSettings::isHome($v) && $no(__('club_people.errors.home_country'))] : ['exclude'],
            'show_name' => $member ? ['exclude'] : ['nullable', 'boolean'],
            'same' => ['nullable', 'boolean'],
            'again' => ['nullable', 'boolean'],
            'form_key' => $this->isMethod('POST') ? ['nullable', 'uuid'] : ['exclude'],
            'both' => ['nullable', Rule::in(['1'])],
        ];
    }

    public function attributes(): array
    {
        return (array) __('club_people.fields') + (array) __('community_people.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        // An unticked box sends nothing; somebody picked from M10 was not asked.
        $this->kind() === People::DONOR && ! $this->picked() && $v['show_name'] = $this->boolean('show_name');


        // What is no longer chosen is emptied too.
        $this->club(People::MEMBER) && $v += ['member_kind' => null, 'member_kind_words' => null];
        $this->club(People::DONOR) && $v += ['donor_from' => null, 'donor_country' => null];

        return array_diff_key($v, ['both' => 1]);
    }
}
