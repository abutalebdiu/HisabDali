{{-- M39.01 A new booking (/panel/rentals/create): the time, then a free vehicle with its price, then the rest. Needs $from, $to, $wrong, $settings, $quick and either $free, $prices, $all, $wanted or $vehicle, $start, $drivers, $warnings, $clash. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Rentals\Support\RentalWords; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; $times = $from ? ['from_at' => RentalWords::box($from), 'to_at' => RentalWords::box($to)] : []; @endphp
<x-layouts.panel :title="__('rentals.new')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rentals.new') }}</h1>
    @isset ($vehicle)
        <section class="card mb-4 max-w-3xl">
            <p class="font-semibold">{{ Vehicles::label($vehicle) }}</p>
            <p class="text-sm">{{ RentalWords::span($from, $to) }} ({{ RentalWords::length((int) $from->diffInMinutes($to)) }})</p>
            <a href="{{ route('panel.rentals.create', $times) }}" class="btn-link !px-0">{{ __('rentals.other_vehicle') }}</a>
        </section>
        @if ($clash)<p class="alert-error max-w-3xl" role="alert">{{ __($clash->isLate() ? 'rentals.errors.taken_late' : 'rentals.errors.taken', ['vehicle' => Vehicles::label($vehicle), 'code' => Display::digits($clash->code()), 'time' => RentalWords::span($clash->from_at, $clash->to_at), 'gap' => RentalWords::length((int) $settings['gap_minutes'])]) }}</p>@endif
        @include('rentals::partials.warnings', ['warnings' => $warnings])
        @if ($start['rent_paisa'] === null)<p class="mb-3 max-w-3xl text-sm text-amber-800">{{ __('rentals.no_rate_here') }}</p>@endif
        <form method="POST" action="{{ route('panel.rentals.store') }}" class="max-w-3xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="key" value="{{ old('key', (string) Str::uuid()) }}">
            <input type="hidden" name="asset_id" value="{{ $vehicle->getKey() }}"><input type="hidden" name="from_at" value="{{ $times['from_at'] }}"><input type="hidden" name="to_at" value="{{ $times['to_at'] }}">
            @foreach (['asset_id', 'from_at', 'to_at', 'rental', 'status'] as $field) @error($field)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach
            @include('rentals::rentals._form', ['rental' => null])
            <button type="submit" class="btn-primary">{{ __('rentals.save') }}</button>
        </form>
    @else
        <form method="GET" action="{{ route('panel.rentals.create') }}" class="card mb-4 max-w-3xl">
            <h2 class="font-semibold">{{ __('rentals.when') }}</h2>
            <div class="mt-2 flex flex-wrap gap-2">@foreach ($quick as $q)<a href="{{ route('panel.rentals.create', ['from_at' => $q['from'], 'to_at' => $q['to'], 'asset' => $wanted]) }}" class="btn-secondary">{{ $q['label'] }}</a>@endforeach</div>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <x-form.text type="datetime-local" name="from_at" :label="__('rentals.fields.from_at')" :value="$times['from_at'] ?? null" required />
                <x-form.text type="datetime-local" name="to_at" :label="__('rentals.fields.to_at')" :value="$times['to_at'] ?? null" required />
            </div>
            @if ($wrong)<p class="error" role="alert">{{ $wrong }}</p>@endif
            <button type="submit" class="btn-primary mt-3">{{ __('rentals.show_free') }}</button>
        </form>
        @if ($free !== null)
            <h2 class="mb-2 font-semibold">{{ __('rentals.free_then', ['count' => Display::number($free->count()), 'all' => Display::number($all)]) }}</h2>
            @if ($free->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('rentals.none_free') }} <a href="{{ route('panel.rentals.calendar', ['from' => $from->setTimezone('Asia/Dhaka')->toDateString()]) }}" class="btn-link">{{ __('rentals.nav.calendar') }}</a></p>@endif
            <ul class="grid max-w-4xl gap-3 sm:grid-cols-2">
                @foreach ($free as $one)
                    @php $price = $prices[$one->getKey()]; @endphp
                    <li><a href="{{ route('panel.rentals.create', $times + ['asset' => $one->getKey()]) }}" @class(['card flex items-center justify-between gap-3 hover:border-emerald-500', '!border-emerald-600' => $wanted === (string) $one->getKey()])>
                        <span class="min-w-0"><span class="block font-medium">{{ Vehicles::label($one) }}</span><span class="block text-xs text-gray-600">{{ $one->code }}</span></span>
                        <span class="shrink-0 text-right">@if ($price['rent_paisa'] !== null)<span class="block font-semibold">{{ Money::show($price['rent_paisa']) }}</span><span class="block text-xs text-gray-600">{{ RentalWords::units($price['unit'], $price['units']) }}</span>@else<span class="text-xs text-gray-600">{{ __('rentals.no_rate') }}</span>@endif</span>
                    </a></li>
                @endforeach
            </ul>
        @endif
    @endisset
</x-layouts.panel>
