{{-- M81 On an ad of a service whose poster takes bookings: the way to book. Needs $ad. Shows nothing otherwise. Added by hand (batch 22). --}}
@php $take = \App\Modules\ServiceCatalog\Support\AdBooking::of($ad); @endphp
@if ($take !== null)
    <div class="mt-4 rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm text-teal-900">
        <p class="font-semibold">{{ __('services_public.ad.title') }}</p>
        <p class="mt-1">{{ __('services_public.ad.text', ['name' => $take['provider']->name]) }}</p>
        <a href="{{ route('services.provider', $take['provider']->slug) }}" class="mt-3 inline-flex h-11 w-full items-center justify-center rounded-xl bg-teal-600 px-5 font-semibold text-white hover:bg-teal-700">{{ __('services_public.ad.book') }}</a>
        <p class="mt-2"><a href="{{ route('services.category', $take['kind']->slug) }}" class="font-medium text-teal-700 hover:underline">{{ __('services_public.ad.kind', ['kind' => $take['kind']->label()]) }}</a></p>
    </div>
@endif
