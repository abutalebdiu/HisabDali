{{-- M59.03 The weight out of two lengths of a tape, for the haat; nothing is kept. Needs $unit, $girth, $length, $kilos, $asked. Added by hand (batch 36). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('fat_weights.tape.title')">
    <h1 class="mb-3 text-xl font-semibold">{{ __('fat_weights.tape.title') }}</h1>
    @include('fat_cattle::partials.nav', ['at' => 'weights'])
    <form method="GET" action="{{ route('panel.fat_weights.tape') }}" class="card max-w-xl space-y-4" novalidate>
        <div data-weigh class="space-y-3"><div class="grid grid-cols-2 gap-3"><x-form.number name="girth" :label="__('fat_weights.fields.girth')" :value="$girth" class="text-lg" data-girth /><x-form.number name="length" :label="__('fat_weights.fields.length')" :value="$length" class="text-lg" data-length /></div>
            <p class="text-2xl font-semibold text-emerald-800" data-kilos aria-live="polite">{{ $kilos === null ? '' : __('fat_weights.about', ['n' => Display::quantity($kilos)]) }}</p></div>
        @if ($asked && $kilos === null)<p class="error" role="alert">{{ __('fat_weights.errors.tape_both') }}</p>@endif
        <button type="submit" class="btn-primary">{{ __('fat_weights.tape.work_out') }}</button>
        @include('fat_cattle::partials.unit', ['unit' => $unit])
    </form>
</x-layouts.panel>
