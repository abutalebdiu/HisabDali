{{-- M27.03 One entry for the farmer. Needs $entry and what the reckoner needs. Added by hand (batch 25). --}}
<x-layouts.panel :title="$entry->name()">
    <a href="{{ route('panel.farm_knowledge.index', ['subject' => $entry->subject]) }}" class="btn-link !px-0 text-sm">← {{ __('farm_knowledge.title') }}</a>
    <div class="mt-1 mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $entry->name() }}</h1><p class="text-sm text-gray-600">{{ $entry->otherName() }}@if ($entry->local_names) · {{ $entry->local_names }}@endif · {{ $entry->kindLabel() }} · {{ $entry->forWhat() }}</p></div>
        <a href="{{ route('panel.farm_knowledge.print', [$entry] + array_filter(['plot' => $plot?->getKey(), 'area' => $typed])) }}" class="btn-secondary">{{ __('farm_knowledge.panel.print') }}</a>
    </div>
    <div class="max-w-3xl">
        <div class="card">@include('farm_knowledge::partials.entry', ['entry' => $entry, 'dose' => true])</div>
        @if ($reckon)@include('farm_knowledge::panel.reckoner', ['print' => false])@endif
        @include('farm_knowledge::panel.ask', ['entry' => $entry, 'crop' => $entry->subject === 'crop' && $entry->crops->count() === 1 ? $entry->crops->first() : null])
        <details class="card mt-4 !p-4" @if ($errors->has('text')) open @endif>
            <summary class="cursor-pointer font-semibold">{{ __('farm_knowledge.report.title') }}</summary>
            <form method="POST" action="{{ route('panel.farm_knowledge.report', $entry) }}" class="mt-3 space-y-3" novalidate>
                @csrf
                <x-form.textarea name="text" :label="__('farm_knowledge.report.text')" :help="__('farm_knowledge.report.help')" maxlength="1000" required />
                <button type="submit" class="btn-secondary">{{ __('farm_knowledge.report.send') }}</button>
            </form>
        </details>
    </div>
</x-layouts.panel>
