{{-- M80.16 On the shop's page of vehicles: people sell their own in the ads. Needs $filters (ShopFilters). Added by hand (batch 20). --}}
@php use App\Modules\Classifieds\Support\AdVehicles; use App\Support\Display; @endphp
@if ($filters->category === AdVehicles::CATEGORY)
    <section class="mb-4 rounded-xl border border-violet-200 bg-violet-50 px-4 py-3 text-sm text-violet-900">
        <h2 class="font-semibold">{{ __('ads_public.vehicles.people_title') }}</h2>
        <p class="mt-1">{{ __('ads_public.vehicles.people_text') }}</p>
        <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 font-medium">
            <a href="{{ route('ads.category', [AdVehicles::CATEGORY, 'by' => 'person', 'district' => 'all']) }}" class="underline">{{ __('ads_public.vehicles.people_link', ['count' => Display::number(AdVehicles::ofPeople())]) }}</a>
            <a href="{{ route('ads.category', [AdVehicles::CATEGORY, 'district' => 'all']) }}" class="underline">{{ __('ads_public.vehicles.both_link') }}</a>
        </p>
    </section>
@endif
