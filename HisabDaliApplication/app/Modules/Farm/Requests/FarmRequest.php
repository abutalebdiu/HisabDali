<?php

namespace App\Modules\Farm\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\Fields\CustomFields;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * M05.01 Farm facts (PG-A16 "খামারের তথ্য"): farming_since, family_workers,
 * usual_market and farm_note, the business/farm fields of the M05 module
 * (config hisabdali.farm.facts), kept in businesses.settings. The year runs
 * from farming_since_min to this year (MSG-M05.01-02). The farm's name and
 * area are the business profile's (M02, MSG-M05.01-03). Added by hand.
 */
class FarmRequest extends FormRequest
{
    private ?Collection $defs = null;

    public function authorize(): bool
    {
        return true;
    }

    /** @return Collection<string, \App\Models\FieldDefinition> */
    public function customFields(): Collection
    {
        return $this->defs ??= CustomFields::forBusiness('business/farm', CurrentBusiness::get())
            ->only((array) config('hisabdali.farm.facts', ['farming_since', 'family_workers', 'usual_market', 'farm_note']));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['facts' => CustomFields::normalize($this->customFields(), $this->input('facts'))]);
    }

    public function rules(): array
    {
        $rules = CustomFields::rules($this->customFields(), 'facts', $this->existing());

        if (isset($rules['facts.farming_since'])) {
            $rules['facts.farming_since'][] = 'min:'.(int) config('hisabdali.farm.farming_since_min', 1940);
            $rules['facts.farming_since'][] = 'max:'.CarbonImmutable::now('Asia/Dhaka')->year;
        }

        return $rules;
    }

    public function attributes(): array
    {
        return CustomFields::attributes($this->customFields(), 'facts');
    }

    public function messages(): array
    {
        return [
            'facts.farming_since.min' => __('farm.year_invalid'),
            'facts.farming_since.max' => __('farm.year_invalid'),
        ];
    }

    /** The facts as kept now in the settings. @return array<string, mixed> */
    public function existing(): array
    {
        $settings = (array) (CurrentBusiness::get()?->settings ?? []);

        return array_intersect_key($settings, $this->customFields()->all());
    }

    /** New values for the four keys (empty answers removed). @return array<string, mixed> */
    public function facts(): array
    {
        return CustomFields::cast($this->customFields(), $this->validated('facts', []), []);
    }
}
