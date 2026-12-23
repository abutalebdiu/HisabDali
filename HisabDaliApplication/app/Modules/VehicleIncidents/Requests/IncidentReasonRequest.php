<?php

namespace App\Modules\VehicleIncidents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Support\VoucherSettings;

/** M37.06 Why money is taken back (reason), or an incident was written by mistake (cancel_reason). Added by hand (batch 24). */
class IncidentReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return [$this->box()];
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');

        return [$this->box() => ['required', 'string', 'min:'.$min, 'max:'.$max]];
    }

    public function reason(): string
    {
        return (string) $this->validated($this->box());
    }

    private function box(): string
    {
        return $this->routeIs('*.cancel') ? 'cancel_reason' : 'reason';
    }

    public function attributes(): array
    {
        return (array) __('vehicle_incidents.fields');
    }
}
