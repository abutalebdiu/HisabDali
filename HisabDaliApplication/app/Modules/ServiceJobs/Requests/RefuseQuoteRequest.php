<?php

namespace App\Modules\ServiceJobs\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/** M81.07 The buyer says no to a price, with or without words for the provider. Added by hand (batch 23). */
class RefuseQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['why'];
    }

    public function rules(): array
    {
        return ['why' => ['nullable', ...FieldRules::shortText(200)]];
    }

    protected function getRedirectUrl(): string
    {
        return route('services.booking', (string) $this->route('number')).'#quote';
    }

    public function attributes(): array
    {
        return ['why' => __('service_job.quote.why')];
    }
}
