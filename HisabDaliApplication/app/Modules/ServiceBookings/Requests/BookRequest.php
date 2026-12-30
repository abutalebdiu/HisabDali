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
use App\Modules\ServiceOffices\Models\OfficePlace;
use App\Modules\ServiceOffices\Support\OfficeRequests;
use App\Modules\ServiceProviders\Support\Availability;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Closure;

/** M81.04 Book a service (SRS Part 8 §8.4). Bangla and English digits both count. Whether the provider does it, there and then, is asked by Bookings under the lock. Added by hand (batch 22). */
class BookRequest extends FormRequest
{
    private ?ServiceItem $item = null;

    private ?OfficePlace $officePlace = null;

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
        return ['address', 'problem', 'name', 'reference'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        is_string($this->input('slot')) && $this->merge(['slot' => BanglaInput::digits($this->input('slot'))]);

        if (($place = $this->officePlace()) !== null) {
            // M81.16 (batch 48): the place of the office, and somebody of it at the door; never what a form says.
            $door = $this->input('at_door') === 'place' && $place->contact !== null ? $place->contact : $this->user();
            $this->merge(['district' => $place->district, 'upazila' => $place->upazila, 'address' => $place->address_line, 'name' => $door->name, 'mobile' => $door->mobile, 'at_door' => $door->is($this->user()) ? 'me' : 'place']);
        }
    }

    /** M81.16 The place of an office this is booked for, or null. */
    public function officePlace(): ?OfficePlace
    {
        return $this->officePlace ??= OfficeRequests::place($this->user(), $this->input('for'));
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
            // Named, but not (any more) a place this person may book for: never quietly on the own name.
            'for' => ['nullable', 'string', fn (string $a, mixed $v, Closure $fail) => $this->officePlace() === null && $fail(__('service_offices.errors.no_place'))],
            'at_door' => ['nullable', ...FieldRules::oneOf(['me', 'place'])],
            'reference' => ['nullable', ...FieldRules::shortText(60)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** What Bookings::place() takes. @return array<string, mixed> */
    public function booking(): array
    {
        $seen = $this->input('seen.'.$this->validated('provider'));

        // Without the figures the page showed nothing can be compared: then it counts as moved.
        return ['quantity' => (int) $this->validated('quantity'), 'seen' => is_string($seen) ? $seen : ''] + $this->safe()->except(['photos', 'seen', 'remember', 'for']);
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
