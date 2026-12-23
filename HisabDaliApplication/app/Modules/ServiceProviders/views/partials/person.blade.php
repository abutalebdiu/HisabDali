{{-- M81.10 For the buyer of a confirmed booking: the photo of who is coming (Plan 08, safety). Draws nothing without one. Needs $booking (with provider). Added by hand (batch 23). --}}
@if (App\Modules\ServiceProviders\Controllers\ProviderPhotoController::mayBuyerSee($booking) && App\Modules\ServiceProviders\Support\ProviderChecks::photo($booking->provider) !== null)
    <section class="mt-5 flex items-center gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <img src="{{ route('services.booking.provider_photo', $booking->number) }}" alt="{{ __('service_provider_checks.mark.photo_of', ['name' => $booking->provider_name]) }}" class="h-24 w-24 shrink-0 rounded-2xl object-cover">
        <div><h2 class="font-semibold text-gray-900">{{ __('service_provider_checks.person.title') }}</h2><p class="mt-1 text-sm text-gray-700">{{ __('service_provider_checks.person.'.($booking->provider->kind === 'shop' ? 'help_shop' : 'help')) }}</p></div>
    </section>
@endif
