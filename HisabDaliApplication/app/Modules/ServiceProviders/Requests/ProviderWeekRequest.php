<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Support\FieldRules;

/** M81.04 The ticks of the week: week[<0-6>][] = slot; or one of the two quick buttons. Added by hand (batch 22). */
class ProviderWeekRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quick' => ['nullable', ...FieldRules::oneOf(['all', 'none'])],
            'week' => ['nullable', 'array:0,1,2,3,4,5,6'],
            'week.*' => ['array'],
            'week.*.*' => FieldRules::oneOf(Slots::all()),
        ];
    }

    /** @return array<int, list<string>> */
    public function week(): array
    {
        return match ($this->validated('quick')) {
            'all' => array_fill(0, 7, Slots::all()),
            'none' => [],
            default => array_map(array_values(...), (array) $this->validated('week')),
        };
    }

    public function attributes(): array
    {
        return ['week.*.*' => __('service_providers.fields.slots')];
    }
}
