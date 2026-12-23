{{-- M40.03 On the page of the daily deposits: buses that have a sheet on the same day too. Needs $day (2026-12-22). Added by hand (batch 26). --}}
@php $busBoth = \App\Modules\CityBus\Support\BusWatch::both((string) \App\Support\Access\CurrentBusiness::id(), $day); @endphp
@if ($busBoth !== [])<p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('city_bus.both', ['buses' => implode(', ', $busBoth)]) }}</p>@endif
