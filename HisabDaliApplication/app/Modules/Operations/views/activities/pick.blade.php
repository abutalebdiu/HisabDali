{{--
    M06.02 Field work, first steps (FR-M06.02-01, BR-M06.02-01): pick the
    cycle, then the kind of work as big chips. Written by hand (no script:
    the choice reloads the page with the query).
--}}
<x-layouts.panel :title="__('activities.new')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-4">{{ __('activities.new') }}</h1>

    @isset($operation)
        <p class="text-sm text-gray-600 mb-1">{{ $operation->optionLabel() }}
            <a href="{{ route('panel.activities.create') }}" class="btn-link ml-1">{{ __('activities.pick_cycle') }}</a></p>
        @if ($occurrence)
            <p class="text-sm text-emerald-800 mb-3">{{ __('activities.from_task', ['task' => $occurrence->schedule?->title, 'date' => \App\Support\Display::date($occurrence->due_on)]) }}</p>
        @endif
        <h2 class="font-medium mb-3">{{ __('activities.pick_type') }}</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
            @foreach ($types as $key => $label)
                <a href="{{ route('panel.activities.create', array_filter(['operation_id' => $operation->getKey(), 'activity_type' => $key, 'occurrence' => $occurrence?->getKey()])) }}"
                   class="card !p-4 text-center font-medium hover:border-emerald-400 hover:bg-emerald-50">{{ $label }}</a>
            @endforeach
        </div>
    @else
        @if ($cycles === [])
            <div class="card text-center py-10 text-gray-600">
                <p>{{ __('activities.no_cycle') }}</p>
                @allowed('agri.crop_cycle.cycle.create')
                    <a href="{{ route('panel.crop_cycles.create') }}" class="btn-primary mt-3 inline-flex">+ {{ __('crop_cycles.new') }}</a>
                @endallowed
            </div>
        @else
            <form method="GET" action="{{ route('panel.activities.create') }}" class="card space-y-4">
                @if ($type !== '')<input type="hidden" name="activity_type" value="{{ $type }}">@endif
                <x-form.select name="operation_id" :label="__('activities.pick_cycle')" :options="$cycles" required />
                <button type="submit" class="btn-primary">{{ __('ui.view') }}</button>
            </form>
        @endif
    @endisset
</x-layouts.panel>
