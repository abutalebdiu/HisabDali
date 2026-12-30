<?php

namespace App\Modules\ServicePlans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceOffices\Models\OfficePlace;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServicePlans\Support\ContractRules;
use App\Support\Display;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;

/** M81.16 A buyer asks for a yearly contract: a name for each unit (empty ones get a number), the place, the month of the first visit. Added by hand (batch 48). */
class AskContractRequest extends FormRequest
{
    private ?OfficePlace $place = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['n', 'seen'];
    }

    /** Not the upazila: it must stay letter for letter as it stands in the list. */
    protected function textFields(): array
    {
        return ['address', 'words', 'units.*'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        // For a place of an office its own address counts, never what a form says.
        if (($place = $this->officePlace()) !== null) {
            $this->merge(['district' => $place->district, 'upazila' => $place->upazila, 'address' => $place->address_line]);
        }
    }

    /** The place of an office this is asked for, or null = for oneself. */
    public function officePlace(): ?OfficePlace
    {
        return $this->place ??= OfficeRequests::place($this->user(), $this->input('for'));
    }

    public function rules(): array
    {
        return [
            'n' => ['required', ...FieldRules::count(1, (int) ContractRules::get('units_max'))],
            'units' => ['nullable', 'array', 'max:'.(int) ContractRules::get('units_max')],
            'units.*' => ['nullable', ...FieldRules::shortText(120)],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'address' => ['required', 'string', 'min:10', 'max:300'],
            'wish_month' => ['required', 'date_format:Y-m'],
            'words' => ['nullable', ...FieldRules::longText(500)],
            'seen' => ['required', ...FieldRules::count(1, PHP_INT_MAX)],
            'agree' => ['accepted'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_contracts.fields');
    }

    /** @return array<string, mixed> for Contracts::ask */
    public function details(): array
    {
        $units = [];

        for ($i = 0; $i < (int) $this->validated('n'); $i++) {
            $units[] = trim((string) $this->validated('units.'.$i)) ?: (string) __('service_contracts.unit_no', ['n' => Display::number($i + 1)]);
        }

        return ['units' => $units, 'wish_month' => $this->validated('wish_month').'-01', 'seen' => (int) $this->validated('seen')] + $this->safe()->only(['district', 'upazila', 'address', 'words', 'form_key']);
    }
}
