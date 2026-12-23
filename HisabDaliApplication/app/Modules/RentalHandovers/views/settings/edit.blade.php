{{-- M39.02 What is asked for when a vehicle is given and comes back (/panel/rental_handovers/settings). Needs $settings. Added by hand (batch 24). --}}
@php use App\Modules\DailyDeposits\Controllers\DailyDepositController; use App\Modules\RentalHandovers\Support\HandoverSettings; use App\Support\Access\Access; use App\Support\Display; $picked = old('_token') ? (array) old('things', []) : $settings['things']; @endphp
<x-layouts.panel :title="__('rental_handovers.settings.title')">
    @if (Access::allows('transport.rental.booking.view'))<a href="{{ route('panel.rentals.index') }}" class="btn-link !px-0">← {{ __('panel.menu.rentals') }}</a>@endif
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('rental_handovers.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.rental_handovers.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @method('PUT')
        <fieldset class="card">
            <legend class="sr-only">{{ __('rental_handovers.settings.fields.things') }}</legend>
            <p class="font-semibold" aria-hidden="true">{{ __('rental_handovers.settings.fields.things') }}</p>
            <p class="mb-3 text-sm text-gray-600">{{ __('rental_handovers.settings.things_help') }}</p>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                @foreach (HandoverSettings::THINGS as $key)
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="checkbox" name="things[]" value="{{ $key }}" @checked(in_array($key, $picked, true)) class="h-4 w-4 rounded border-gray-300 text-emerald-600">{{ __('rental_handovers.things.'.$key) }}</label>
                @endforeach
            </div>
            @error('things.*')<p class="error">{{ $message }}</p>@enderror
            <div class="mt-4"><x-form.textarea name="own_things" :label="__('rental_handovers.settings.fields.own_things')" :value="implode(PHP_EOL, $settings['own_things'])" :help="__('rental_handovers.settings.own_help', ['max' => Display::number((int) HandoverSettings::get('own_max'))])" /></div>
        </fieldset>
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.number name="grace_minutes" :label="__('rental_handovers.settings.fields.grace_minutes')" :value="$settings['grace_minutes']" :decimals="0" :help="__('rental_handovers.settings.grace_help')" required />
            <x-form.number name="fuel_eighth" :label="__('rental_handovers.settings.fields.fuel_eighth')" :value="$settings['fuel_eighth_paisa'] === null ? null : DailyDepositController::short((int) $settings['fuel_eighth_paisa'])" :help="__('rental_handovers.settings.fuel_help')" />
        </section>
        <p class="text-sm text-gray-600">{{ __('rental_handovers.settings.photos', ['months' => Display::number((int) HandoverSettings::get('photo_months')), 'open' => Display::number((int) HandoverSettings::get('photo_months_open'))]) }}</p>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
