{{-- M85.02 "পোনা ছাড়লাম": pond, day, fish and price in one form. Works without javascript. Added by hand (batch 47). Needs $ponds, $pond, $anyBusy, $seesMoney and what _fish needs. --}}
@php $w = fn (string $k) => __('fish_cycles.'.$k); $there = $origin === 'had'; @endphp
<x-layouts.panel :title="$w('new')">
    <a href="{{ route('panel.fish_cycles.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $w('new') }}</h1>
    @include('fish_cycles::fish_cycles._origins', ['route' => 'panel.fish_cycles.create', 'with' => array_filter(['pond' => $pond])])
    <form method="POST" action="{{ route('panel.fish_cycles.store') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form_key', 'form'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <fieldset class="card"><legend class="float-left mb-2 w-full font-semibold">{{ $w('form.which') }}</legend>
            <div class="clear-both grid gap-4 sm:grid-cols-2">
                @if ($ponds !== [])<x-form.select name="unit_id" :label="$w('fields.unit_id')" :options="$ponds" :value="$pond ?? (count($ponds) === 1 ? array_key_first($ponds) : null)" :help="$anyBusy ? $w('form.busy') : null" />@endif
                <x-form.date name="starts_on" :label="$w($there ? 'fields.starts_on_there' : 'fields.starts_on')" :value="$today" :max="$today" required />
                <x-form.text name="pond" :label="$w('fields.pond')" maxlength="100" />
                <x-form.number name="pond_size" :label="$w('fields.pond_size')" :decimals="2" />
            </div>
        </fieldset>
        @include('fish_cycles::fish_cycles._fish')
        <details class="card" @if ($errors->hasAny(['title', 'target_g', 'planned_end_on', 'note', 'before'])) open @endif><summary class="cursor-pointer font-semibold">{{ $w('form.more') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <x-form.text name="title" :label="$w('fields.title')" :help="$w('form.title_help')" maxlength="100" />
                @include('fish_cycles::fish_cycles._plan', ['cycle' => null])
                @if ($there && $seesMoney)<x-form.number name="before" :label="$w('fields.before')" :help="$w('form.before_help')" />@endif
            </div>
        </details>
        <button type="submit" class="btn-primary w-full justify-center py-3 text-base sm:w-auto">{{ $w('form.save') }}</button>
    </form>
</x-layouts.panel>
