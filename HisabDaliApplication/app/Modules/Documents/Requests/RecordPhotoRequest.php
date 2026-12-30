<?php

namespace App\Modules\Documents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Documents\Support\RecordPhotos;

/** Photos put on an entry later, from its own page. Who may is asked by the controller. Added by hand (batch 50). */
class RecordPhotoRequest extends FormRequest
{
    use TakesRecordPhotos;

    public function authorize(): bool
    {
        return true;
    }

    private function recordType(): string
    {
        return (string) $this->route('type');
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // Several records can stand on one page, each with a form of its own.
        $this->errorBag = 'photos_'.$this->route('record');
    }

    public function rules(): array
    {
        return $this->recordPhotoRules($this->recordType(), true, max(1, RecordPhotos::most($this->recordType()))) + ['line' => ['nullable', 'uuid']];
    }

    public function messages(): array
    {
        return $this->recordPhotoMessages($this->recordType()) + ['line.uuid' => __('record_photos.errors.line')];
    }
}
