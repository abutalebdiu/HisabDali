<?php

namespace App\Modules\ServiceBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceBookings\Support\KeptBooking;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Support\Availability;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;

/** M81.04 Book a service (SRS Part 8 §8.4). Bangla and English digits both count. Whether the provider does it, there and then, is asked by Bookings under the lock. Added by hand (batch 22). */
class BookRequest extends FormRequest
{
    private ?ServiceItem $item = null;

    public function authorize(): bool
    {
        return true;
    }

    public function item(): ServiceItem
    {
        return $this->item ??= Catalog::find((string) $this->route('slug')) ?? abort(404);
    }

    protected function numericFields(): array
    {
        return ['quantity', 'day'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    /** Not the upazila: it is picked from the list and must stay letter for letter as it stands there. */
    protected function textFields(): array
    {
        return ['address', 'problem', 'name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('slot')) && $this->merge(['slot' => BanglaInput::digits($this->input('slot'))]);
    }

    public function rules(): array
    {
        $options = array_map(strval(...), $this->item()->options->modelKeys());

        return [
            'option' => [$options === [] ? 'nullable' : 'required', ...FieldRules::oneOf($options)],
            'quantity' => ['required', ...FieldRules::count(1, max(1, (int) ServiceSettings::get('quantity_max')))],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'address' => ['required', 'string', 'min:10', 'max:300'],
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Availability::firstDay(), 'before_or_equal:'.Availability::lastDay()],
            'slot' => ['required', ...FieldRules::oneOf(Slots::all())],
            'provider' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'seen' => ['nullable', 'array'],
            'problem' => ['nullable', ...FieldRules::longText(500)],
            'photos' => ['nullable', 'array', 'max:'.(int) ServiceSettings::get('photos_max')],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) BookingRules::get('photo_kb')],
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['required', ...FieldRules::mobile()],
            'payment' => ['required', ...FieldRules::oneOf(ServiceBooking::PAYMENTS)],
            'remember' => ['nullable', 'boolean'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** What Bookings::place() takes. @return array<string, mixed> */
    public function booking(): array
    {
        $seen = $this->input('seen.'.$this->validated('provider'));

        // Without the figures the page showed nothing can be compared: then it counts as moved.
        return ['quantity' => (int) $this->validated('quantity'), 'seen' => is_string($seen) ? $seen : ''] + $this->safe()->except(['photos', 'seen', 'remember']);
    }

    /** Back to the form with the same choices in its address, so the same providers stand there. */
    protected function getRedirectUrl(): string
    {
        return KeptBooking::address((string) $this->route('slug'), $this->all());
    }

    public function attributes(): array
    {
        return __('service_booking.fields') + ['photos.*' => __('service_booking.fields.photos')];
    }
}
