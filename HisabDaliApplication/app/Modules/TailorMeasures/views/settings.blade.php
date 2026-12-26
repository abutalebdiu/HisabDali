{{-- M62.02, M62.03 What the tailor's shop sets for itself (/panel/tailor_settings). Needs $set. Added by hand (batch 37). --}}
@php $closed = old('_token') === null ? (array) $set['closed_days'] : array_map(intval(...), (array) old('closed_days', [])); @endphp
<x-layouts.panel :title="__('tailor_measures.settings.title')">
    @include('tailor_measures::partials.nav', ['at' => 'settings'])
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('tailor_measures.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.tailor_settings.save') }}" class="card max-w-3xl space-y-4" novalidate>@csrf @method('PUT')
        <fieldset><legend class="label">{{ __('tailor_measures.settings.fields.closed_days') }}</legend><div class="flex flex-wrap gap-4">@foreach (__('tailor_measures.weekdays') as $n => $day)<label class="flex items-center gap-2 py-1"><input type="checkbox" name="closed_days[]" value="{{ $n }}" @checked(in_array((int) $n, $closed, true)) class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ $day }}</label>@endforeach</div><p class="help">{{ __('tailor_measures.settings.closed_help') }}</p>@error('closed_days')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <x-form.number name="day_orders" :label="__('tailor_measures.settings.fields.day_orders')" :value="$set['day_orders']" :decimals="0" :help="__('tailor_measures.settings.day_help')" />
        <x-form.number name="fitting_days" :label="__('tailor_measures.settings.fields.fitting_days')" :value="$set['fitting_days']" :decimals="0" :help="__('tailor_measures.settings.fitting_help')" />
        <x-form.number name="measure_months" :label="__('tailor_measures.settings.fields.measure_months')" :value="$set['measure_months']" :decimals="0" required :help="__('tailor_measures.settings.months_help')" />
        <x-form.textarea name="terms" :label="__('tailor_measures.settings.fields.terms')" :value="$set['terms']" maxlength="1000" :help="__('tailor_measures.settings.terms_help')" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
