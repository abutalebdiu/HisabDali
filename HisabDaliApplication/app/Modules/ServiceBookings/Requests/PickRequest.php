<?php

namespace App\Modules\ServiceBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Support\Availability;
use App\Support\FieldRules;

/** M81.05 The buyer picks another provider for a booking, for this or another time. Added by hand (batch 22). */
class PickRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['day'];
    }

    public function rules(): array
    {
        return [
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Availability::firstDay(), 'before_or_equal:'.Availability::lastDay()],
            'slot' => ['required', ...FieldRules::oneOf(Slots::all())],
            'provider' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'seen' => ['nullable', 'array'],
        ];
    }

    /** The figures the page showed for the chosen one. */
    public function seen(): string
    {
        $seen = $this->input('seen.'.$this->validated('provider'));

        return is_string($seen) ? $seen : '';
    }

    protected function getRedirectUrl(): string
    {
        return route('services.booking', (string) $this->route('number'));
    }

    public function attributes(): array
    {
        return __('service_booking.fields');
    }
}
