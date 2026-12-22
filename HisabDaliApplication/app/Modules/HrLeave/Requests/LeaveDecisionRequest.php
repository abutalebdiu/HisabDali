<?php

namespace App\Modules\HrLeave\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HrLeave\Support\LeaveSettings;

/** M79.03 Approving (a word is welcome), refusing or taking back a leave (a word is needed). Added by hand (batch 19). */
class LeaveDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['paper_seen' => $this->boolean('paper_seen')]);
    }

    public function rules(): array
    {
        [$min, $max] = (array) LeaveSettings::get('note');

        return ['note' => [$this->routeIs('*.approve') ? 'nullable' : 'required', 'string', 'min:'.$min, 'max:'.$max], 'paper_seen' => ['boolean']];
    }

    public function attributes(): array
    {
        return ['note' => __('hr_leave.fields.note')];
    }
}
