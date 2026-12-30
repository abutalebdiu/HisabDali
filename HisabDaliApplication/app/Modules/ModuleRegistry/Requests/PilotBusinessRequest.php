<?php

namespace App\Modules\ModuleRegistry\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M24.10 A business chosen for the pilot of a module (a note may go with it), or taken off again (a reason must). Added by hand (batch 49). */
class PilotBusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note', 'reason'];
    }

    public function rules(): array
    {
        $reason = config('hisabdali.modules.reason', [10, 250]);

        return $this->isMethod('DELETE')
            ? ['reason' => ['required', ...FieldRules::shortText($reason[1]), 'min:'.$reason[0]]]
            : ['business' => ['required', 'uuid', 'exists:businesses,id'], 'note' => ['nullable', ...FieldRules::shortText(250)]];
    }

    public function attributes(): array
    {
        return ['business' => __('modules.pilots.business'), 'note' => __('modules.pilots.note'), 'reason' => __('modules.fields.reason')];
    }
}
