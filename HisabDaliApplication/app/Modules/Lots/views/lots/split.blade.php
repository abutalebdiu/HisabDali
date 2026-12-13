{{--
    M08.02 Split part of a harvest lot into a new lot (FR-M08.02-10, -11):
    which store, how much and in which unit, the new lot's grade, moisture
    and note. Not the whole balance (MSG-M08.02-04). Added by hand
    (batch 7).
--}}
@php $grades = collect((array) \App\Modules\Lots\Support\LotSettings::get('grades'))->mapWithKeys(fn ($g) => [$g => __('lots.options.grade.'.$g)])->all(); @endphp
<x-layouts.panel :title="__('lots.actions.split').' — '.$lot->lot_no">
    <a href="{{ route('panel.lots.show', $lot) }}" class="btn-link !px-0">← {{ $lot->lot_no }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('lots.actions.split') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-xl">{{ __('lots.split.intro', ['lot' => $lot->lot_no]) }}</p>

    <form method="POST" action="{{ route('panel.lots.split_store', $lot) }}" class="card max-w-xl space-y-4">
        @csrf
        <x-form.select name="stock_location_id" :label="__('lots.fields.store')" :options="$stores" :value="array_key_first($stores)" required />
        <div class="grid grid-cols-2 gap-3">
            <x-form.number name="qty" :label="__('lots.split.qty')" :decimals="3" required />
            <x-form.select name="unit_id" :label="__('lots.split.unit')" :options="$units" :value="$defaultUnit" required />
        </div>
        <x-form.select name="grade" :label="__('lots.split.new_grade')" :options="['' => __('lots.no_grade')] + $grades" />
        <x-form.number name="moisture_pct" :label="__('lots.split.new_moisture')" :decimals="1" :help="__('lots.help.moisture')" />
        <x-form.textarea name="notes" :label="__('lots.fields.notes')" maxlength="500" />

        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('lots.actions.split') }}</button>
            <a href="{{ route('panel.lots.show', $lot) }}" class="btn-secondary">{{ __('lots.actions.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
