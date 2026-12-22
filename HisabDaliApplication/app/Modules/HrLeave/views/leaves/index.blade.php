{{-- M79.03 Requests and leave by state (/panel/hr_leave). Needs $leaves, $counts, $state, $search, $away. Added by hand (batch 19). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('hr_leave.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr_leave.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('hr_leave.intro') }}</p></div>
        @allowed('hr.leave.manage')<a href="{{ route('panel.hr_leave.create') }}" class="btn-primary">+ {{ __('hr_leave.new') }}</a>@endallowed
    </div>
    @include('hr::partials.nav', ['at' => 'leave'])
    @include('hr_leave::partials.links', ['at' => 'title'])

    <section class="card mb-4" aria-labelledby="away-title">
        <h2 id="away-title" class="font-semibold">{{ __('hr_leave.away_today') }}</h2>
        @if ($away->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('hr_leave.nobody_away') }}</p>
        @else<ul class="mt-1 flex flex-wrap gap-2 text-sm">@foreach ($away as $row)<li><a href="{{ route('panel.hr_leave.show', $row) }}" class="inline-block rounded-full bg-sky-50 px-3 py-1 text-sky-900 hover:bg-sky-100">{{ $row->employee->displayName() }} · {{ $row->kind->name }}</a></li>@endforeach</ul>@endif
    </section>

    <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('hr_leave.fields.state') }}">
        @foreach ($counts as $key => $count)
            <a href="{{ route('panel.hr_leave.index', array_filter(['state' => $key, 'q' => $search])) }}" @if ($key === $state) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $state, 'border-gray-200 bg-white text-gray-700' => $key !== $state])>{{ __('hr_leave.states.'.$key) }} ({{ Display::number($count) }})</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('panel.hr_leave.index') }}" class="mb-4 flex gap-2" role="search">
        <input type="hidden" name="state" value="{{ $state }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('hr_leave.search') }}" class="input max-w-sm" aria-label="{{ __('hr_leave.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($leaves->isEmpty())<p class="card text-gray-600">{{ __('hr_leave.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('hr_leave.fields.employee_id') }}</th><th>{{ __('hr_leave.fields.kind_id') }}</th><th>{{ __('hr_leave.fields.days') }}</th><th>{{ __('hr_leave.fields.state') }}</th><th class="text-right">{{ __('ui.actions') }}</th></tr></thead>
                <tbody>
                    @foreach ($leaves as $leave)
                        <tr>
                            <td><span class="font-medium">{{ $leave->employee->displayName() }}</span><span class="block text-xs text-gray-500">{{ Display::digits($leave->number) }}@if ($leave->employee->post) · {{ $leave->employee->post->name }}@endif</span></td>
                            <td>{{ $leave->kind->name }}</td>
                            <td>@include('hr_leave::partials.dates')</td>
                            <td>@include('hr_leave::partials.state')</td>
                            <td class="text-right"><a href="{{ route('panel.hr_leave.show', $leave) }}" class="btn-link">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $leaves->links() }}</div>
    @endif
</x-layouts.panel>
