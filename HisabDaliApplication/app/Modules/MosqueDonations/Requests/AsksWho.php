<?php

namespace App\Modules\MosqueDonations\Requests;

use App\Modules\CommunityPeople\Support\People;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M48.02 The part "who gives" of a form: somebody of the lists, a new donor, or nobody by name. Added by hand (batch 30). */
trait AsksWho
{
    /** Fields of a person that are not asked for are not looked at. */
    protected function tidyWho(): void
    {
        $this->merge(['name' => People::cleanName($this->input('name'))]);
    }

    /** @return array<string, mixed> */
    protected function whoRules(bool $nameless = true): array
    {
        $new = $this->input('who') === 'new';

        return [
            'who' => ['required', Rule::in($nameless ? ['known', 'new', 'nameless'] : ['known', 'new'])],
            'party_id' => $this->input('who') === 'known' ? ['required', 'uuid'] : ['exclude'],
            'name' => $new ? ['required', ...FieldRules::personName()] : ['exclude'],
            'mobile' => $new ? ['nullable', ...FieldRules::mobile()] : ['exclude'],
            'village' => $new ? ['nullable', ...FieldRules::shortText(100)] : ['exclude'],
            'same' => ['nullable', 'boolean'],
            'again' => ['nullable', 'boolean'],
        ];
    }
}
