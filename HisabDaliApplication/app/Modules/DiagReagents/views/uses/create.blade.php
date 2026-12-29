{{-- M77.04 Used without a bill: opened, spoilt, a control run. Needs $items, $units, $rows, $today, $formKey. Added by hand (batch 45). --}}
<x-layouts.panel :title="__('diag_reagents.hand.title')">
    <a href="{{ route('panel.diag_reagents.uses') }}" class="btn-link !px-0">← {{ __('diag_reagents.nav.uses') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('diag_reagents.hand.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('diag_reagents.hand.help') }}</p>
    @if ($items === [])<p class="card max-w-2xl text-gray-600">{{ __('diag_reagents.none') }}</p>
    @else<form method="POST" action="{{ route('panel.diag_reagents.uses.store') }}" class="card max-w-3xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @error('rows')<p class="error">{{ $message }}</p>@enderror
        @include('dairy_cows::partials.radios', ['name' => 'why', 'label' => __('diag_reagents.fields.why'), 'options' => (array) __('diag_reagents.why_used'), 'value' => null, 'required' => true])
        @include('salon_supplies::partials.rows', ['have' => []])
        <div class="max-w-xs"><x-form.date name="day" :label="__('diag_reagents.fields.day')" :value="$today" :max="$today" required /></div>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>@endif
</x-layouts.panel>
