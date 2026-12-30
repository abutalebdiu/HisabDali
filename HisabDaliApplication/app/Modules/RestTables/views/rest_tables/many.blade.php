{{-- M82.02 Several tables at one press, from a number to a number. Needs $places. Added by hand (batch 46). --}}
<x-layouts.panel :title="__('rest_tables.many.title')">
    <h1 class="mb-1 text-xl font-semibold">{{ __('rest_tables.many.title') }}</h1><p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('rest_tables.many.help') }}</p>
    <form method="POST" action="{{ route('panel.rest_tables.many.store') }}" class="card max-w-2xl" novalidate>@csrf
        <div class="grid grid-cols-2 gap-4"><x-form.text name="from" :label="__('rest_tables.fields.from')" maxlength="20" required /><x-form.text name="to" :label="__('rest_tables.fields.to')" maxlength="20" required />
            <x-form.text name="place" :label="__('rest_tables.fields.place')" maxlength="60" list="places" :help="__('rest_tables.place_hint')" /><x-form.number name="seats" :label="__('rest_tables.fields.seats')" :decimals="0" maxlength="3" /></div>
        <datalist id="places">@foreach ($places as $place)<option value="{{ $place }}"></option>@endforeach</datalist>
        <div class="mt-6 flex gap-2"><button type="submit" class="btn-primary">{{ __('rest_tables.many.save') }}</button><a href="{{ route('panel.rest_tables.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
