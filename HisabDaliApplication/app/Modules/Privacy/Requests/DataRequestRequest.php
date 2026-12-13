<?php

namespace App\Modules\Privacy\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Privacy\Models\DataRequest;
use App\Support\FieldRules;

/** M26.04 A person asks for a copy of their data or for data to be deleted. Added by hand. */
class DataRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'request_type' => ['required', ...FieldRules::oneOf(DataRequest::TYPES)],
            'note' => ['nullable', ...FieldRules::longText((int) config('hisabdali.privacy.note_max', 500))],
        ];
    }

    public function attributes(): array
    {
        return __('data_requests.fields');
    }
}
