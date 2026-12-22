{{-- M79.04 One employee's pay with its history (/panel/salaries/{id}). Needs $employee, $now, $history, $lines, $rules, $today. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('payroll.salaries.new_for', ['name' => $employee->displayName()])">
    <a href="{{ route('panel.salaries.index') }}" class="btn-link !px-0">← {{ __('payroll.salaries.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('payroll.salaries.new_for', ['name' => $employee->displayName()]) }}</h1><p class="text-sm text-gray-600">{{ Display::digits($employee->number) }} · {{ $employee->stateLabel() }}@if ($employee->post) · {{ $employee->post->name }}@endif · {{ __('hr.fields.joined_on') }}: {{ Display::date($employee->joined_on) }}</p></div>
        <div class="flex flex-wrap gap-2">
            @allowed('hr.salary.manage')
                <a href="{{ route('panel.salaries.create', $employee) }}" class="btn-primary">{{ $history->isEmpty() ? __('payroll.salaries.write') : __('payroll.salaries.new') }}</a>
                @if ($now)<a href="{{ route('panel.salaries.copy', $now) }}" class="btn-secondary">{{ __('payroll.salaries.copy') }}</a>@endif
            @endallowed
            @allowed('hr.employee.view')<a href="{{ route('panel.employees.show', $employee) }}" class="btn-secondary">{{ __('hr.page') }}</a>@endallowed
        </div>
    </div>
    @error('reason')<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror

    <section class="card mb-4" aria-labelledby="now-title">
        <h2 id="now-title" class="mb-3 font-semibold">{{ __('payroll.salaries.now') }}</h2>
        @if ($now)@include('payroll::partials.terms', ['terms' => $now->terms()])<p class="mt-2 text-sm text-gray-600">{{ __('payroll.salaries.from', ['day' => Display::date($now->starts_on)]) }}</p>@else<p class="text-sm text-amber-800">{{ __('payroll.salaries.no_pay') }}</p>@endif
    </section>

    @if ($history->isNotEmpty())
        <section class="card mb-4" aria-labelledby="history-title">
            <h2 id="history-title" class="mb-3 font-semibold">{{ __('payroll.salaries.history') }}</h2>
            <ul class="divide-y divide-gray-100">
                @foreach ($history as $row)
                    <li class="py-3">
                        <details @if ($row->taken_back_at === null && $row->starts_on->toDateString() > $today) open @endif>
                            <summary class="cursor-pointer text-sm"><span @class(['font-medium', 'line-through text-gray-500' => $row->taken_back_at])>{{ __('payroll.salaries.from', ['day' => Display::date($row->starts_on)]) }}</span> · {{ __('hr.pay_kinds.'.$row->kind) }} · {{ __('payroll.salaries.written_by', ['name' => $row->writer?->name ?? '—']) }}@if ($row->note) · {{ $row->note }}@endif</summary>
                            <div class="mt-2">@include('payroll::partials.terms', ['terms' => $row->terms()])</div>
                            @if ($row->taken_back_at)
                                <p class="mt-2 text-sm text-gray-600">{{ __('payroll.salaries.taken_back', ['reason' => $row->taken_back_reason]) }}</p>
                            @elseif (Access::allows('hr.salary.manage'))
                                <form method="POST" action="{{ route('panel.salaries.take_back', $row) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.text name="reason" :id="'reason_'.$row->id" :label="__('payroll.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('payroll.salaries.take_back') }}</button></form>
                            @endif
                        </details>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($lines !== [])
        <section class="card overflow-x-auto p-0" aria-labelledby="runs-title">
            <h2 id="runs-title" class="px-4 pt-4 font-semibold">{{ __('payroll.salaries.runs') }}</h2>
            <table class="table mt-2">
                <thead><tr><th>{{ __('payroll.sheet.items') }}</th><th class="text-right">{{ __('payroll.sheet.gross') }}</th><th class="text-right">{{ __('payroll.sheet.net') }}</th><th></th></tr></thead>
                <tbody>@foreach ($lines as $l)<tr><td>{{ $l['title'] }} @include('payroll::partials.state', ['state' => $l['state']])</td><td class="text-right">{{ Money::show($l['gross_paisa']) }}</td><td class="text-right font-medium">{{ Money::show($l['net_paisa']) }}</td><td class="text-right"><a href="{{ route('panel.payroll.line', [$l['run_id'], $l['line_id']]) }}" class="btn-link">{{ __('ui.view') }}</a></td></tr>@endforeach</tbody>
            </table>
        </section>
    @endif
</x-layouts.panel>
