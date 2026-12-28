{{-- M65.02 All entries of one day. Needs $day, $rows (page), $floats (id => name), $undo, $closed. Written by hand (batch 39). --}}
<x-layouts.panel :title="__('mfs_entries.all.title')">
    @include('mfs_floats::partials.nav', ['at' => 'entries'])
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('mfs_entries.all.title') }}</h1><a class="btn-link" href="{{ route('panel.mfs_entries.report') }}">{{ __('mfs_entries.report.title') }}</a></div>
    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div><label class="label" for="a_day">{{ __('mfs_entries.fields.day') }}</label><input id="a_day" type="date" name="day" value="{{ $day }}" max="{{ now('Asia/Dhaka')->toDateString() }}" class="input"></div>
        <div><label class="label" for="a_float">{{ __('mfs_entries.fields.float') }}</label><select id="a_float" name="float" class="input"><option value="">{{ __('mfs_entries.all.every') }}</option>@foreach ($floats as $id => $name)<option value="{{ $id }}" @selected(request('float') === $id)>{{ $name }}</option>@endforeach</select></div>
        <button type="submit" class="btn-secondary">{{ __('reports.show') }}</button>
    </form>
    @if ($closed)<p class="mb-3 text-sm text-gray-600">{{ __('mfs_entries.all.closed') }}</p>@endif
    <div class="max-w-2xl">@include('mfs_entries::partials.rows', ['entries' => $rows, 'undo' => $closed ? [] : $undo])<div class="mt-4">{{ $rows->links() }}</div></div>
</x-layouts.panel>
