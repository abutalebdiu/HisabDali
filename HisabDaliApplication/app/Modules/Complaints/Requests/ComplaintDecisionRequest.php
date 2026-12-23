<?php

namespace App\Modules\Complaints\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Support\FieldRules;

/** M20.01 HisabDali's decision and the words both sides read. Added by hand (batch 15). */
class ComplaintDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) ComplaintSettings::get('note');

        $service = Complaint::query()->where('number', (string) $this->route('complaint'))->whereNotNull('service_booking_id')->exists();

        return ['result' => ['required', ...FieldRules::oneOf($service ? Complaint::SERVICE_RESULTS : Complaint::RESULTS)], 'note' => ['required', 'string', 'min:'.$min, 'max:'.min(500, $max)]];
    }

    public function attributes(): array
    {
        return ['result' => __('complaint.fields.result'), 'note' => __('complaint.fields.note')];
    }
}
