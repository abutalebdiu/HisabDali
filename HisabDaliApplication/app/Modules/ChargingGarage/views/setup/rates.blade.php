{{-- M40.04 Prices of the garage with the day each begins. Needs $now (by what), $later, $vehicles, $today. Added by hand (batch 26). --}}
@php
    use App\Modules\ChargingGarage\Models\ChargingRate; use App\Modules\ChargingGarage\Models\ChargingVehicle; use App\Modules\ChargingGarage\Support\Rates; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $whats = collect(ChargingRate::WHAT)->mapWithKeys(fn ($w) => [$w => __('charging.what.'.$w)]);
@endphp
<x-layouts.panel :title="__('charging.nav.rates')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('charging.nav.rates') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('charging.rates.intro') }}</p>
    @include('charging_garage::partials.nav', ['at' => 'rates'])
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card" aria-labelledby="now-title"><h2 id="now-title" class="font-semibold">{{ __('charging.rates.now') }}</h2>
            @forelse ($now as $what => $rates)
                <h3 class="mt-3 text-sm font-medium text-gray-700">{{ $whats[$what] }}</h3>
                <ul class="divide-y divide-gray-100 text-sm">@foreach ($rates as $rate)<li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0">{{ Rates::whose($rate) }}<span class="block text-xs text-gray-500">{{ __('charging.rates.since', ['day' => Display::date($rate->from_on)]) }}</span></span><span class="flex items-center gap-2"><strong>{{ Money::show($rate->price_paisa) }}</strong>
                    <form method="POST" action="{{ route('panel.charging.rates.save') }}">@csrf<input type="hidden" name="what" value="{{ $rate->what }}"><input type="hidden" name="kind" value="{{ $rate->kind }}"><input type="hidden" name="charging_vehicle_id" value="{{ $rate->charging_vehicle_id }}"><input type="hidden" name="from_on" value="{{ $today }}"><input type="hidden" name="stop" value="1"><button type="submit" class="btn-link !px-0 text-xs">{{ __('charging.rates.stop') }}</button></form></span></li>@endforeach</ul>
            @empty<p class="mt-1 text-sm text-gray-600">{{ __('charging.rates.none') }}</p>@endforelse
            @if ($later->isNotEmpty())<h3 class="mt-4 text-sm font-medium text-gray-700">{{ __('charging.rates.later') }}</h3><ul class="divide-y divide-gray-100 text-sm">@foreach ($later as $rate)<li class="flex justify-between gap-3 py-2"><span>{{ $whats[$rate->what] }} · {{ Rates::whose($rate) }}<span class="block text-xs text-gray-500">{{ __('charging.rates.from', ['day' => Display::date($rate->from_on)]) }}</span></span><strong>{{ $rate->price_paisa === null ? __('charging.rates.stops') : Money::show($rate->price_paisa) }}</strong></li>@endforeach</ul>@endif
        </section>
        <form method="POST" action="{{ route('panel.charging.rates.save') }}" class="card space-y-4" novalidate aria-labelledby="new-title">
            @csrf <h2 id="new-title" class="font-semibold">{{ __('charging.rates.new') }}</h2>
            <x-form.select name="what" :label="__('charging.fields.what')" :options="$whats" value="charge" required />
            <x-form.select name="kind" :label="__('charging.fields.kind')" :options="collect(ChargingVehicle::KINDS)->mapWithKeys(fn ($k) => [$k => __('charging_vehicles.options.kind.'.$k)])" :help="__('charging.rates.kind_help')" />
            @if ($vehicles !== [])<x-form.select name="charging_vehicle_id" :label="__('charging.fields.charging_vehicle_id')" :options="$vehicles" :help="__('charging.rates.vehicle_help')" />@endif
            <div class="grid grid-cols-2 gap-3"><x-form.number name="price" :label="__('charging.fields.price')" required /><x-form.date name="from_on" :label="__('charging.fields.from_on')" :value="$today" required /></div>
            <p class="help">{{ __('charging.rates.old_help') }}</p>
            <button type="submit" class="btn-primary">{{ __('charging.save') }}</button>
        </form>
    </div>
</x-layouts.panel>
