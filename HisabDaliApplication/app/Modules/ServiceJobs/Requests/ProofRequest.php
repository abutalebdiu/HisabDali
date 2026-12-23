<?php

namespace App\Modules\ServiceJobs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceJobs\Support\JobCodes;
use App\Support\FieldRules;

/** M81.06 The buyer's code, or why there is none. JobCodes says whether one is needed. Added by hand (batch 23). */
class ProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['code'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return [
            // A code that cannot be one is no wrong try.
            'code' => ['nullable', 'digits:4'],
            'why' => ['nullable', ...FieldRules::oneOf(JobCodes::WITHOUT)],
            'words' => ['nullable', 'required_if:why,other', 'min:3', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array{code: ?string, why: ?string, words: ?string} */
    public function proof(): array
    {
        return ['code' => $this->validated('code'), 'why' => $this->validated('why'), 'words' => $this->validated('words')];
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.service_bookings.show', (string) $this->route('number')).'#job';
    }

    public function attributes(): array
    {
        return ['code' => __('service_job.panel.code'), 'why' => __('service_job.panel.why'), 'words' => __('service_job.panel.words')];
    }
}
