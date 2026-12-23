{{-- M39.01 What renting costs (/panel/rentals/rates): the usual, then each vehicle. Needs $vehicles, $rates (Rates::all). Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; $line = fn (array $r) => collect(['hour' => 'hour_paisa', 'half' => 'half_paisa', 'day' => 'day_paisa'])->filter(fn ($f) => ($r[$f] ?? null) !== null)->map(fn ($f, $u) => __('rentals.units_by.'.$u).' '.Money::show($r[$f]))->implode(' · '); @endphp
<x-layouts.panel :title="__('rentals.rates.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rentals.rates.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('rentals.rates.intro') }}</p>
    @include('rentals::partials.nav', ['at' => 'rates'])
    <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
        <li><a href="{{ route('panel.rentals.rates.edit', 'usual') }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="font-semibold">{{ __('rentals.rates.usual') }}</span><span class="text-right text-sm">{{ isset($rates['']) ? ($line($rates['']) ?: '…') : __('rentals.rates.write') }}</span></a></li>
        @foreach ($vehicles as $vehicle)
            @php $own = $rates[(string) $vehicle->getKey()] ?? null; @endphp
            <li><a href="{{ route('panel.rentals.rates.edit', $vehicle->getKey()) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span>{{ Vehicles::label($vehicle) }}</span><span class="text-right text-sm text-gray-600">{{ $own ? ($line($own) ?: '…') : __('rentals.rates.as_usual') }}</span></a></li>
        @endforeach
    </ul>
    <div class="mt-4">{{ $vehicles->links() }}</div>
</x-layouts.panel>
