{{-- M81.02 Prices and times need the provider's details first. Added by hand (batch 22). --}}
<div class="card">
    <p class="text-gray-700">{{ __('service_providers.profile_first') }}</p>
    @allowed('commerce.service.profile.manage')<a href="{{ route('panel.service_provider.show') }}" class="btn-primary mt-3">{{ __('service_providers.profile_first_link') }}</a>@endallowed
</div>
