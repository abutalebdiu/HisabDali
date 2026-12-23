<?php

namespace App\Modules\ServiceChanges\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Support\Availability;
use App\Support\FieldRules;

/** M81.08 Another day and slot the provider asks for, and why (the short list of calling off: the buyer reads it). Added by hand (batch 23). */
class OfferTimeRequest extends FormRequest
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
            'why' => ['required', ...FieldRules::oneOf(BookingRules::CALL_OFF)],
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.service_bookings.show', (string) $this->route('number'));
    }

    public function attributes(): array
    {
        return ['day' => __('service_changes.fields.day'), 'slot' => __('service_changes.fields.slot'), 'why' => __('service_changes.fields.why')];
    }
}
