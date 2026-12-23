{{-- M30.02 All records of some days. Needs $records, $options, $of, $kind, $kinds, $from, $to. Added by hand (batch 25). --}}
<x-layouts.panel :title="__('livestock.records_title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('livestock.records_title') }}</h1>
    @include('livestock::partials.nav', ['at' => 'records'])
    <form method="GET" action="{{ route('panel.livestock.records.index') }}" class="card mb-4 grid grid-cols-2 items-end gap-3 lg:grid-cols-5" role="search">
        <div><label for="of" class="label">{{ __('livestock.filter.of') }}</label><select id="of" name="of" class="input"><option value="">{{ __('livestock.filter.all') }}</option>@foreach ($options as $k => $label)<option value="{{ $k }}" @selected($of === $k)>{{ $label }}</option>@endforeach</select></div>
        <div><label for="kind" class="label">{{ __('livestock.filter.kind') }}</label><select id="kind" name="kind" class="input"><option value="">{{ __('livestock.filter.all') }}</option>@foreach ($kinds as $k)<option value="{{ $k }}" @selected($kind === $k)>{{ __('livestock.records.'.$k) }}</option>@endforeach</select></div>
        <div><label for="from" class="label">{{ __('livestock.filter.from') }}</label><input type="date" id="from" name="from" value="{{ $from }}" class="input"></div>
        <div><label for="to" class="label">{{ __('livestock.filter.to') }}</label><input type="date" id="to" name="to" value="{{ $to }}" class="input"></div>
        <button type="submit" class="btn-secondary justify-center">{{ __('ui.search') }}</button>
    </form>
    @if ($records->isEmpty())<p class="card text-gray-600">{{ __('livestock.records_none') }}</p>
    @else<div class="card">@include('livestock::partials.records', ['who' => true])</div><div class="mt-4">{{ $records->links() }}</div>@endif
</x-layouts.panel>
