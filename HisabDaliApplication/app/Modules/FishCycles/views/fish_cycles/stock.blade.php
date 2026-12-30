{{-- M85.02 More fish into a cycle that runs. Added by hand (batch 47). Needs $batch and what _fish needs. --}}
@php $w = fn (string $k) => __('fish_cycles.'.$k); @endphp
<x-layouts.panel :title="$w('do.more')">
    <a href="{{ route('panel.fish_cycles.show', $batch) }}" class="btn-link !px-0">← {{ \App\Modules\FishCycles\Support\Cycles::name($batch) }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $w('do.more') }}</h1>
    @include('fish_cycles::fish_cycles._origins', ['route' => 'panel.fish_cycles.more', 'with' => ['cycle' => $batch->getKey()]])
    <form method="POST" action="{{ route('panel.fish_cycles.stock', $batch) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form_key', 'form'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card"><div class="sm:w-1/2"><x-form.date name="done_on" :label="$w('fields.done_on')" :value="$today" :max="$today" required /></div></section>
        @include('fish_cycles::fish_cycles._fish')
        <section class="card"><x-form.text name="note" :label="$w('fields.note')" maxlength="200" /></section>
        <button type="submit" class="btn-primary w-full justify-center py-3 text-base sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
