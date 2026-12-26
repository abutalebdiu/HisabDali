{{-- M61 Settings of a mill and cold storage. Needs $does, $off, $maund. Added by hand (batch 37). --}}
@php use App\Modules\MillRuns\Support\Kilos; @endphp
<x-layouts.panel :title="__('mill_runs.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('mill_runs.settings.title') }}</h1>
    @includeWhen(in_array('mill', $does, true), 'mill_runs::partials.nav', ['at' => 'settings'])
    @includeWhen($does === ['storage'], 'cold_lots::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.mill_settings.update') }}" class="card max-w-xl space-y-4" novalidate>@csrf @method('PUT')
        @include('dairy_cows::partials.radios', ['name' => 'does', 'label' => __('mill_runs.settings.fields.does'), 'options' => (array) __('mill_runs.settings.does'), 'value' => count($does) > 1 ? 'both' : $does[0], 'required' => true])
        <p class="help">{{ __('mill_runs.settings.does_help') }}</p>
        <x-form.number name="off_per_maund" :label="__('mill_runs.settings.fields.off_per_maund')" :value="$off" :decimals="3" :help="__('mill_runs.settings.off_help')" />
        <p class="help">{{ __('mill_runs.settings.maund', ['kg' => Kilos::kg($maund)]) }} @if (Route::has('panel.unit_values.index'))<a class="underline" href="{{ route('panel.unit_values.index') }}">{{ __('mill_runs.settings.maund_change') }}</a>@endif</p>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
