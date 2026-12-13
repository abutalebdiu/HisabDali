{{--
    M08.02 Grade and moisture of a harvest lot (FR-M08.02-08,
    MSG-M08.02-06); nothing is posted. Added by hand (batch 7).
--}}
@php $grades = collect((array) \App\Modules\Lots\Support\LotSettings::get('grades'))->mapWithKeys(fn ($g) => [$g => __('lots.options.grade.'.$g)])->all(); @endphp
<x-layouts.panel :title="__('lots.actions.grade').' — '.$lot->lot_no">
    <a href="{{ route('panel.lots.show', $lot) }}" class="btn-link !px-0">← {{ $lot->lot_no }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('lots.actions.grade') }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ $lot->lot_no }} · {{ $lot->item?->name }}</p>

    <form method="POST" action="{{ route('panel.lots.grade_update', $lot) }}" class="card max-w-xl space-y-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="version" value="{{ old('version', $lot->version) }}">
        @error('version')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror

        <x-form.select name="grade" :label="__('lots.fields.grade')" :options="['' => __('lots.no_grade')] + $grades" :value="$lot->grade()" />
        <x-form.number name="moisture_pct" :label="__('lots.fields.moisture_pct')" :value="$lot->moisture()" :decimals="1" :help="__('lots.help.moisture')" />

        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('lots.actions.save') }}</button>
            <a href="{{ route('panel.lots.show', $lot) }}" class="btn-secondary">{{ __('lots.actions.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
