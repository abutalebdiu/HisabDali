<?php

namespace App\Modules\GarageJobs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\GarageVehicles\Requests\GarageVehicleRequest;
use App\Support\FieldRules;

/** M84.02 A vehicle taken in (with a new vehicle and its owner in the same form), or the facts of a card changed. Added by hand (batch 47). */
class GarageJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['km', 'year'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['reg_no', 'name', 'model', 'colour', 'driver', 'owner_name', 'fuel', 'inside', 'marks', 'note'];
    }

    public function rules(): array
    {
        $facts = [
            'km' => ['nullable', ...FieldRules::count(0, 9999999)], 'km_ok' => ['nullable', 'boolean'], 'fuel' => ['nullable', ...FieldRules::shortText(30)], 'inside' => ['nullable', ...FieldRules::shortText(200)], 'marks' => ['nullable', ...FieldRules::shortText(200)],
            'promised_on' => ['nullable', 'date_format:Y-m-d'], 'note' => ['nullable', ...FieldRules::longText(500)],
        ];

        if (! $this->isMethod('POST')) {
            return $facts;
        }

        $there = $this->filled('vehicle_id') || $this->filled('parent_id');

        return $facts + [
            'form_key' => ['required', 'uuid'], 'vehicle_id' => ['nullable', 'uuid'], 'parent_id' => ['nullable', 'uuid'], 'free' => ['nullable', 'boolean'], 'sms_ok' => ['nullable', 'boolean'],
            'taken_on' => ['nullable', 'date_format:Y-m-d'], 'taken_time' => ['nullable', 'string', 'date_format:H:i'],
            'problems' => ['nullable', 'array', 'max:'.Settings::get('problems_max')], 'problems.*' => ['nullable', 'string', 'max:300'],
            'works' => ['nullable', 'array', 'max:'.Settings::get('lines_max')], 'works.*' => ['string', 'uuid'],
        ] + ($there ? [] : GarageVehicleRequest::vehicle() + GarageVehicleRequest::owner());
    }

    public function attributes(): array
    {
        return array_diff_key((array) __('garage_jobs.fields'), ['name' => 1, 'kind' => 1]) + GarageVehicleRequest::names() + ['problems.*' => __('garage_jobs.fields.problem')];
    }
}
