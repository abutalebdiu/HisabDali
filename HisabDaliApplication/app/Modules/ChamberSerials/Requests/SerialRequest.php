<?php

namespace App\Modules\ChamberSerials\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ChamberPatients\Requests\ChamberPatientRequest;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M76.01 A serial: day, sitting, kind of visit, here or by phone; the patient only while names may be kept (asked by Support\Desk). No other field may be added. Added by hand (batch 44). */
class SerialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['day' => is_string($v = $this->input('day')) ? trim((string) BanglaInput::digits($v)) : $v]);
    }

    public function rules(): array
    {
        return [
            'day' => ['required', ...FieldRules::planDate()], 'sitting' => ['nullable', 'uuid'], 'place' => ['nullable', 'uuid'], 'kind' => ['required', Rule::in(ChamberSerial::KINDS)], 'came' => ['nullable', 'in:here,phone'],
            'patient' => ['nullable', 'uuid'], 'sure' => ['nullable', 'boolean'], 'form_key' => ['nullable', 'uuid'],
        ] + ChamberPatientRequest::fields();
    }

    /** As Desk::give() takes it. @return array<string, mixed> */
    public function values(): array
    {
        return ['person' => ChamberPatientRequest::factsOf($this), 'day' => $this->validated('day'), 'sitting' => $this->validated('sitting'), 'place' => $this->validated('place'), 'kind' => $this->validated('kind'), 'patient' => $this->validated('patient'), 'by_phone' => $this->validated('came') === 'phone', 'sure' => $this->boolean('sure'), 'form_key' => $this->validated('form_key')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('chamber_serials.fields') + (array) __('chamber_patients.fields'));
    }
}
