<?php

namespace App\Modules\VehicleIncidents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\VehicleIncidents\Models\VehicleIncidentPhoto;
use App\Modules\VehicleIncidents\Support\IncidentSettings;
use App\Support\Display;
use App\Support\FieldRules;

/** M37.06 More pictures. Each file is looked at by IncidentPhotos. Added by hand (batch 24). */
class IncidentPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['photo_kind' => ['required', ...FieldRules::oneOf(VehicleIncidentPhoto::KINDS)], 'photos' => ['required', 'array', 'max:'.(int) IncidentSettings::get('photos')], 'photos.*' => ['file']];
    }

    public function messages(): array
    {
        return ['photos.required' => __('vehicle_incidents.photo.none'), 'photos.max' => __('vehicle_incidents.photo.too_many', ['max' => Display::number(IncidentSettings::get('photos'))])];
    }

    public function attributes(): array
    {
        return (array) __('vehicle_incidents.fields');
    }
}
