{{-- M37.04 Which papers a kind of vehicle needs, and the hours of the shifts (/panel/vehicle_papers/settings). Needs $settings. Added by hand (batch 21). --}}
@php use App\Models\Document; use App\Modules\Vehicles\Support\VehicleSettings; $given = old('_token') !== null ? (array) old('papers', []) : $settings['papers']; @endphp
<x-layouts.panel :title="__('vehicles.settings.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('vehicles.settings.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('vehicles.settings.intro') }}</p>
    @include('vehicles::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.vehicle_papers.settings.save') }}" class="max-w-5xl space-y-4" novalidate>
        @csrf @method('PUT')
        <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('vehicles.settings.law') }}</p>
        @error('papers.*')<p class="error">{{ $message }}</p>@enderror
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (VehicleSettings::KINDS as $kind)
                <fieldset class="card !p-4"><legend class="float-left mb-2 w-full font-semibold">{{ __('vehicles.kinds.'.$kind) }}</legend>
                    <div class="clear-both space-y-1 text-sm">
                        @foreach ([...VehicleSettings::PAPERS, VehicleSettings::LICENCE] as $type)
                            <label class="flex items-center gap-2 py-0.5"><input type="checkbox" name="papers[{{ $kind }}][]" value="{{ $type }}" @checked(in_array($type, (array) ($given[$kind] ?? []), true)) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ $type === VehicleSettings::LICENCE ? __('vehicles.settings.licence') : Document::kindLabel($type) }}</label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
        <section class="card">
            <x-form.checkbox name="refuse_over" :label="__('vehicles.settings.refuse_over')" :checked="(bool) $settings['refuse_over']" :help="__('vehicles.settings.refuse_help')" />
        </section>
        <section class="card" aria-labelledby="hours-title">
            <h2 id="hours-title" class="font-semibold">{{ __('vehicles.settings.hours') }}</h2>
            <p class="help mb-3">{{ __('vehicles.settings.hours_help') }}</p>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach (['day_from', 'day_to', 'night_from', 'night_to'] as $key)<x-form.text type="time" :name="$key" :label="__('vehicles.settings.fields.'.$key)" :value="$settings[$key]" required />@endforeach
            </div>
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
