<?php

namespace App\Modules\ServiceJobs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Support\FieldRules;

/** M81.06 Why the provider left again without doing the work; the buyer reads it, so it is one of a short list. Added by hand (batch 23). */
class AbsentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['absent' => ['required', ...FieldRules::oneOf(Jobs::ABSENT)]];
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.service_bookings.show', (string) $this->route('number')).'#job';
    }

    public function attributes(): array
    {
        return ['absent' => __('service_job.panel.why')];
    }
}
