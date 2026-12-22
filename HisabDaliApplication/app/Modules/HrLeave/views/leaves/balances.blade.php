{{-- M79.03 What everybody has left in a year (/panel/hr_leave/balances). Needs $year, $thisYear, $kinds, $employees, $balances, $section, $sections. Added by hand (batch 19). --}}
@php use App\Support\Display; $q = array_filter(['year' => $year, 'section' => $section]); @endphp
<x-layouts.panel :title="__('hr_leave.balance.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr_leave.balance.title') }}: {{ Display::number($year) }}</h1>
    <p class="mb-3 mt-1 text-sm text-gray-600">{{ __('hr_leave.balance.intro') }}</p>
    @include('hr::partials.nav', ['at' => 'leave'])
    @include('hr_leave::partials.links', ['at' => 'balance.title'])
    <form method="GET" action="{{ route('panel.hr_leave.balances') }}" class="card mb-4 flex flex-wrap items-end gap-3">
        <div><label for="year" class="label">{{ __('hr_leave.balance.year') }}</label><select id="year" name="year" class="input">@for ($y = $thisYear + 1; $y >= $thisYear - 5; $y--)<option value="{{ $y }}" @selected($y === $year)>{{ Display::number($y) }}</option>@endfor</select></div>
        @if ($sections)<div><label for="section" class="label">{{ __('hr.fields.section_id') }}</label><select id="section" name="section" class="input"><option value="">{{ __('hr.all_sections') }}</option>@foreach ($sections as $id => $name)<option value="{{ $id }}" @selected($section === $id)>{{ $name }}</option>@endforeach</select></div>@endif
        <button type="submit" class="btn-secondary">{{ __('hr_attendance.open') }}</button>
        <a href="{{ route('panel.hr_leave.balances', $q + ['print' => 1]) }}" class="btn-secondary">{{ __('hr_leave.balance.print') }}</a>
        <a href="{{ route('panel.hr_leave.balances.csv', $q) }}" class="btn-secondary">CSV</a>
    </form>
    @if ($kinds->isEmpty())<p class="card text-gray-600">{{ __('hr_leave.balance.no_kind') }}</p>
    @elseif ($employees->isEmpty())<p class="card text-gray-600">{{ __('hr_leave.balance.none') }}</p>
    @else<div class="card overflow-x-auto p-0">@include('hr_leave::leaves._everybody', ['links' => true])</div>@endif
    <p class="help">{{ __('hr_leave.starting') }}</p>
</x-layouts.panel>
