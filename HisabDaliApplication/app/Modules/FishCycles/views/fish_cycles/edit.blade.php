{{-- M85.02 Name and plan of a cycle. Added by hand (batch 47). Needs $batch, $cycle (or null), $seesMoney. --}}
@php $w = fn (string $k) => __('fish_cycles.'.$k); @endphp
<x-layouts.panel :title="$w('do.edit')">
    <a href="{{ route('panel.fish_cycles.show', $batch) }}" class="btn-link !px-0">← {{ \App\Modules\FishCycles\Support\Cycles::name($batch) }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ $w('do.edit') }}</h1>
    <form method="POST" action="{{ route('panel.fish_cycles.update', $batch) }}" class="card grid max-w-2xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        <x-form.text name="title" :label="$w('fields.title')" :value="$batch->operation->title" maxlength="100" required />
        <x-form.text name="source" :label="$w('fields.source')" :value="$batch->source" maxlength="120" />
        @include('fish_cycles::fish_cycles._plan', ['cycle' => $cycle])
        @if ($seesMoney && $cycle?->was_there)<x-form.number name="before" :label="$w('fields.before')" :value="$cycle->before_paisa === null ? null : $cycle->before_paisa / 100" :help="$w('form.before_help')" />@endif
        <div class="flex gap-2 sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.fish_cycles.show', $batch) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
