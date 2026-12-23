<?php

namespace App\Modules\VehicleIncidents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\VehicleIncidents\Models\VehicleIncident;
use App\Modules\VehicleIncidents\Support\IncidentSettings;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;

/** M37.06 What happened: written new or put right. Pictures are looked at one by one, so that one bad file does not lose the rest. Added by hand (batch 24). */
class IncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['expected'];
    }

    protected function textFields(): array
    {
        return ['place', 'story', 'other_side', 'police_no'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(collect(['day', 'at', 'deadline_on'])->mapWithKeys(fn ($f) => [$f => is_string($this->input($f)) ? trim((string) BanglaInput::digits($this->input($f))) : $this->input($f)])->all());

        // "21:30:00" as some browsers send it.
        if (is_string($this->input('at')) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $this->input('at'))) {
            $this->merge(['at' => substr($this->input('at'), 0, 5)]);
        }
    }

    public function rules(): array
    {
        $new = ! $this->route('incident');
        $fine = $this->input('kind') === VehicleIncident::FINE;

        return [
            'form_key' => $new ? ['required', 'uuid'] : ['exclude'],
            'kind' => ['required', ...FieldRules::oneOf(VehicleIncident::KINDS)],
            'asset_id' => ['required', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'at' => ['nullable', 'date_format:H:i'],
            'driver' => ['nullable', 'string', 'regex:/^(auto|none|[0-9a-fA-F-]{36})$/'],
            'place' => ['nullable', ...FieldRules::shortText(200)],
            'story' => ['nullable', ...FieldRules::longText(2000)],
            'other_side' => ['nullable', ...FieldRules::shortText(300)],
            'hurt' => $fine ? ['exclude'] : ['nullable', ...FieldRules::oneOf(VehicleIncident::HURT)],
            'police_no' => ['nullable', ...FieldRules::shortText(60)],
            'expected' => ['nullable', ...FieldRules::money()],
            'deadline_on' => $fine ? ['nullable', ...FieldRules::planDate(), 'after_or_equal:day'] : ['exclude'],
            'insurance' => $fine ? ['exclude'] : ['nullable', ...FieldRules::oneOf(VehicleIncident::INSURANCE)],
            'photos' => ['nullable', 'array', 'max:'.(int) IncidentSettings::get('photos')],
            'photos.*' => ['file'],
        ];
    }

    /** @return array<string, mixed> as Incidents::create() and change() take it */
    public function details(): array
    {
        $data = collect(['kind', 'asset_id', 'day', 'at', 'place', 'story', 'other_side', 'police_no', 'deadline_on', 'form_key'])->mapWithKeys(fn ($f) => [$f => $this->validated($f) ?: null])->all();

        return $data + [
            'driver' => $this->validated('driver') ?: 'none', 'hurt' => $this->validated('hurt') ?: 'none', 'insurance' => $this->validated('insurance') ?: 'none',
            'expected_paisa' => filled($this->validated('expected')) ? Money::toPaisa((string) $this->validated('expected')) : null,
        ];
    }

    public function messages(): array
    {
        return ['photos.max' => __('vehicle_incidents.photo.too_many', ['max' => Display::number(IncidentSettings::get('photos'))]), 'deadline_on.after_or_equal' => __('vehicle_incidents.errors.deadline')];
    }

    public function attributes(): array
    {
        return (array) __('vehicle_incidents.fields');
    }
}
