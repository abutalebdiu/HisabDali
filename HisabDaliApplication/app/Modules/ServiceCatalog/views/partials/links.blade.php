{{-- M81 The rules of booking, and how to join; at the foot of the pages of services. Added by hand (batch 22). --}}
<section class="mt-10 flex flex-col items-start gap-3 rounded-2xl bg-teal-50 p-5 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h2 class="font-bold text-gray-900">{{ __('market.services.join_title') }}</h2>
        <p class="mt-1 text-sm text-gray-700">{{ __('market.services.join_text') }}</p>
    </div>
    <a href="{{ route('services.partner') }}" class="inline-flex h-11 items-center whitespace-nowrap rounded-xl bg-teal-600 px-5 font-semibold text-white hover:bg-teal-700">{{ __('market.services.join') }}</a>
</section>
<p class="mt-4 text-sm"><a href="{{ route('services.policy') }}" class="font-medium text-teal-700 hover:underline">{{ __('services_public.policy.title') }} →</a></p>
