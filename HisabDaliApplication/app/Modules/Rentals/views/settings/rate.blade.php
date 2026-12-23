{{-- M39.01 Rates of one vehicle, or the usual ones. Needs $vehicle (null = the usual), $own, $usual. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Rentals\Models\RentalRate; use App\Modules\Rentals\Requests\RateRequest; use App\Modules\Rentals\Support\RentalWords; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display; $name = $vehicle ? Vehicles::label($vehicle) : __('rentals.rates.usual'); @endphp
<x-layouts.panel :title="$name">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rentals.rates.title') }}: {{ $name }}</h1>
    <form method="POST" action="{{ route('panel.rentals.rates.save', $vehicle?->getKey() ?? 'usual') }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <p class="text-sm text-gray-600">{{ __($vehicle ? 'rentals.rates.help_own' : 'rentals.rates.help_usual') }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (RentalRate::FIELDS as $field)
                @php $km = $field === 'day_km'; $u = $usual[$field] ?? null; @endphp
                <x-form.number :name="RateRequest::box($field)" :label="__('rentals.rates.fields.'.RateRequest::box($field))" :value="$own[$field] === null ? null : ($km ? $own[$field] : RentalWords::short($own[$field]))" :decimals="$km ? 0 : 2" :help="$u === null ? null : __('rentals.rates.usually', ['value' => $km ? Display::number($u) : Money::show($u)])" />
            @endforeach
        </div>
        <div class="flex flex-wrap gap-3"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.rentals.rates') }}" class="btn-secondary">{{ __('rentals.back') }}</a></div>
    </form>
</x-layouts.panel>
