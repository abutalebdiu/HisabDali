{{-- M81.16 On a booking, for its provider or its buyer: which office, which place, and the office's own number. Needs $booking. Draws nothing for a person's own booking. Added by hand (batch 48). --}}
@if ($booking->service_office_id !== null && $booking->office !== null)
    <dt class="text-gray-500">{{ __('service_offices.kinds.'.$booking->office->kind) }}</dt>
    <dd class="font-medium text-gray-900">{{ $booking->office->name }}@if ($booking->officePlace), {{ $booking->officePlace->label }}@endif @if ($booking->office->isChecked())@include('service_offices::partials.mark')@endif
        @if ($booking->office_reference)<span class="block text-xs font-normal text-gray-600">{{ __('service_offices.request.reference') }}: {{ $booking->office_reference }}</span>@endif</dd>
@endif
