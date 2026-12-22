{{-- M79.01 Employees (/panel/employees). Needs $employees, $counts, $state, $search, $section, $sections, $workers. Added by hand (batch 18). --}}
@php use App\Modules\Hr\Models\Employee; use App\Support\Display; @endphp
<x-layouts.panel :title="__('hr.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('hr.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('hr.intro') }}</p></div>
        @allowed('hr.employee.manage')<a href="{{ route('panel.employees.create') }}" class="btn-primary">+ {{ __('hr.new') }}</a>@endallowed
    </div>
    @include('hr::partials.nav', ['at' => 'employees'])

    @if ($workers->isNotEmpty())
        @allowed('hr.employee.manage')
            <details class="card mb-4" @if (array_sum($counts) === 0) open @endif>
                <summary class="cursor-pointer font-medium">{{ __('hr.worker.list', ['count' => Display::number($workers->count())]) }}</summary>
                <p class="help">{{ __('hr.worker.help') }}</p>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach ($workers as $worker)
                        <li class="flex items-center justify-between gap-3 py-2"><span>{{ $worker->name() }}</span><form method="POST" action="{{ route('panel.employees.take_over', $worker) }}">@csrf<button type="submit" class="btn-secondary !py-1">{{ __('hr.worker.take') }}</button></form></li>
                    @endforeach
                </ul>
            </details>
        @endallowed
    @endif

    <div class="mb-3 flex flex-wrap gap-2 text-sm">
        @foreach (Employee::STATES as $key)
            <a href="{{ route('panel.employees.index', array_filter(['state' => $key, 'q' => $search, 'section' => $section])) }}" @if ($state === $key) aria-current="true" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-600 text-white' => $state === $key, 'border border-gray-200 bg-white text-gray-700' => $state !== $key])>{{ __('hr.states.'.$key) }} ({{ Display::number($counts[$key]) }})</a>
        @endforeach
    </div>
    <form method="GET" action="{{ route('panel.employees.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="state" value="{{ $state }}">
        <input type="search" name="q" value="{{ $search }}" class="input max-w-xs" placeholder="{{ __('hr.search') }}" aria-label="{{ __('ui.search') }}">
        @if ($sections)
            <select name="section" class="input max-w-[12rem]" aria-label="{{ __('hr.fields.section_id') }}"><option value="">{{ __('hr.all_sections') }}</option>@foreach ($sections as $id => $name)<option value="{{ $id }}" @selected($section === $id)>{{ $name }}</option>@endforeach</select>
        @endif
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>

    @if ($employees->isEmpty())
        <p class="card text-gray-600">{{ $search !== '' || $section ? __('ui.no_match') : __('hr.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('hr.fields.name') }}</th><th>{{ __('hr.fields.post_id') }}</th><th>{{ __('hr.fields.section_id') }}</th><th>{{ __('hr.fields.pay_kind') }}</th><th>{{ __('hr.fields.joined_on') }}</th><th>{{ __('hr.fields.membership_id') }}</th></tr></thead>
                <tbody>
                    @foreach ($employees as $employee)
                        <tr>
                            <td><a href="{{ route('panel.employees.show', $employee) }}" class="btn-link !px-0 font-medium">{{ $employee->displayName() }}</a><span class="block text-xs text-gray-500">{{ Display::digits($employee->number) }}@if ($employee->party?->mobile) · {{ Display::digits(\App\Support\Audit\Mask::mobile($employee->party->mobile)) }}@endif</span></td>
                            <td>{{ $employee->post?->name ?? '—' }}</td><td>{{ $employee->section?->name ?? '—' }}</td><td>{{ __('hr.pay_kinds.'.$employee->pay_kind) }}</td>
                            <td class="whitespace-nowrap">{{ Display::date($employee->joined_on) }}@if ($employee->left_on)<span class="block text-xs text-gray-500">{{ __('hr.left_on', ['day' => Display::date($employee->left_on)]) }}</span>@endif</td>
                            <td>{{ $employee->membership ? __('ui.yes') : __('ui.no') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $employees->links() }}</div>
    @endif
</x-layouts.panel>
