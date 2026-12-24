<?php

namespace App\Modules\Flats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Models\FlatPerson;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M50.01 Somebody comes to a flat, leaves it, or a day is put right; the route says which. Added by hand (batch 31). */
class FlatPersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->has('name') && $this->merge(['name' => People::cleanName($this->input('name'))]);
    }

    public function rules(): array
    {
        $day = FieldRules::businessDate();
        $picked = $this->filled('party_id');

        return match (true) {
            $this->routeIs('panel.flats.in.store') => ['party_id' => ['nullable', 'uuid'], 'name' => $picked ? ['exclude'] : ['required', ...FieldRules::personName()], 'mobile' => $picked ? ['exclude'] : ['nullable', ...FieldRules::mobile()],
                'from' => ['nullable', ...$day], 'sms_ok' => ['nullable', 'boolean'], 'replace' => ['nullable', 'boolean'], 'payer' => ['nullable', Rule::in(FlatPerson::KINDS)], 'same' => ['nullable', 'boolean'], 'again' => ['nullable', 'boolean'], 'form_key' => ['required', 'uuid']],
            $this->routeIs('panel.flats.out.store') => ['day' => ['required', ...$day], 'words' => ['nullable', ...FieldRules::shortText(200)], 'state' => ['nullable', Rule::in([Flat::OWNER_LIVES, Flat::EMPTY])]],
            default => ['from' => ['nullable', ...$day], 'sms_ok' => ['nullable', 'boolean']],
        };
    }

    public function attributes(): array
    {
        return (array) __('flats.fields');
    }

    /** @return array<string, mixed> an unticked box says no */
    public function values(): array
    {
        $v = $this->validated();

        if ($this->routeIs('panel.flats.in.store')) {
            // The box stands on the form of a tenant only.
            $this->route('kind') === FlatPerson::TENANT && $v['payer'] = ($v['payer'] ?? null) === FlatPerson::TENANT ? FlatPerson::TENANT : FlatPerson::OWNER;

            return ['form_key' => strtolower((string) $v['form_key']), 'sms_ok' => $this->boolean('sms_ok'), 'replace' => $this->boolean('replace')] + $v;
        }

        return ['from' => $v['from'] ?? null, 'sms_ok' => $this->boolean('sms_ok')];
    }
}
