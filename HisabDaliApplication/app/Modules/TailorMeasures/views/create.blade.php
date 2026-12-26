{{-- M62.02 Write a measuring: first the clothes (a page load, so it works without a script), then big boxes that start with the last figures. Needs $party, $garments, $garment, $who, $last, $typed. Added by hand (batch 37). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('tailor_measures.new')">
    <a href="{{ route('panel.tailor_measures.show', $party) }}" class="btn-link !px-0">← {{ $party->name }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('tailor_measures.new') }}</h1>
    <nav class="mb-4 flex max-w-3xl flex-wrap gap-2" aria-label="{{ __('tailor_measures.which') }}">
        @forelse ($garments as $one)<a href="{{ route('panel.tailor_measures.create', ['party' => $party, 'garment' => $one->getKey(), 'who' => $who]) }}" @if ($garment?->is($one)) aria-current="true" @endif @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $garment?->is($one), 'border-gray-300 bg-white' => ! $garment?->is($one)])>{{ $one->label() }}</a>
        @empty<p class="card">{{ __('tailor_measures.garments.none') }} <a href="{{ route('panel.tailor_garments.index') }}" class="btn-link">{{ __('tailor_garments.title') }}</a></p>@endforelse
    </nav>
    @if ($garment === null)@if ($garments->isNotEmpty())<p class="text-gray-600">{{ __('tailor_measures.which') }}</p>@endif
    @else
        <form method="POST" action="{{ route('panel.tailor_measures.store', $party) }}" class="card max-w-3xl" novalidate>@csrf
            <input type="hidden" name="garment_id" value="{{ $garment->getKey() }}">
            <div class="grid gap-3 sm:grid-cols-2"><x-form.text name="for_whom" :label="__('tailor_measures.fields.for_whom')" :value="$who" maxlength="60" :help="__('tailor_measures.for_whom_help')" /><x-form.date name="measured_on" :label="__('tailor_measures.fields.measured_on')" :value="\Carbon\CarbonImmutable::now('Asia/Dhaka')->toDateString()" /></div>
            @if ($last)<p class="mt-3 text-sm text-gray-700">{{ __('tailor_measures.from_last', ['day' => Display::date($last->measured_on)]) }}</p>@endif
            <fieldset class="mt-3"><legend class="label">{{ __('tailor_measures.fields.figures') }}</legend><p class="help">{{ __('tailor_measures.figures_help') }}</p>
                <div class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3">@foreach ($garment->places() as $key => $word)<x-form.text :name="'figures['.$key.']'" :label="$word" :value="$typed[$key] ?? null" inputmode="decimal" maxlength="12" class="!text-lg" />@endforeach</div>
                @error('figures')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <div class="mt-3"><x-form.text name="sit" :label="__('tailor_measures.fields.sit')" :value="$last?->figures['sit'] ?? null" maxlength="100" :help="__('tailor_measures.sit_help')" /></div>
            <button type="submit" class="btn-primary mt-4 !py-3">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
