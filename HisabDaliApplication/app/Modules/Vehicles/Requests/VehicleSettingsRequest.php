<?php

namespace App\Modules\Vehicles\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vehicles\Support\VehicleSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M37.04 Which papers a kind of vehicle needs, and the hours of the shifts. Added by hand (batch 21). */
class VehicleSettingsRequest extends FormRequest
{
    public const HOURS = ['day_from', 'day_to', 'night_from', 'night_to'];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['refuse_over' => $this->boolean('refuse_over')] + collect(self::HOURS)->mapWithKeys(fn ($h) => [$h => BanglaInput::digits($this->input($h))])->all());
    }

    public function rules(): array
    {
        return [
            'papers' => ['nullable', 'array'],
            'papers.*' => ['array'],
            'papers.*.*' => ['string', ...FieldRules::oneOf([...VehicleSettings::PAPERS, VehicleSettings::LICENCE])],
            'refuse_over' => ['boolean'],
            'day_from' => ['required', 'date_format:H:i'],
            'day_to' => ['required', 'date_format:H:i', 'after:day_from'],
            'night_from' => ['required', 'date_format:H:i', 'different:night_to'],
            'night_to' => ['required', 'date_format:H:i'],
        ];
    }

    /** @return array<string, mixed> as VehicleSettings::save() takes it; a kind without a tick needs nothing */
    public function values(): array
    {
        $given = (array) $this->validated('papers');
        $papers = [];

        foreach (VehicleSettings::KINDS as $kind) {
            $papers[$kind] = array_values(array_intersect([...VehicleSettings::PAPERS, VehicleSettings::LICENCE], (array) ($given[$kind] ?? [])));
        }

        return ['papers' => $papers, 'refuse_over' => (int) $this->validated('refuse_over')] + collect(self::HOURS)->mapWithKeys(fn ($h) => [$h => (string) $this->validated($h)])->all();
    }

    public function messages(): array
    {
        return ['night_from.different' => __('vehicles.errors.hours')];
    }

    public function attributes(): array
    {
        return (array) __('vehicles.settings.fields');
    }
}
