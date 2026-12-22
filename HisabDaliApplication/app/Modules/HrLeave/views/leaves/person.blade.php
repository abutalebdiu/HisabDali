{{-- M79.03 The leave of one employee in a year, and days changed by hand (/panel/hr_leave/balances/{employee}). Needs $employee, $year, $thisYear, $kinds, $balances, $adjusts, $leaves. Added by hand (batch 19). --}}
@php use App\Modules\HrLeave\Support\LeaveBook; use App\Support\Display; @endphp
<x-layouts.panel :title="$employee->displayName().' · '.__('hr_leave.balance.title')">
    <a href="{{ route('panel.hr_leave.balances', ['year' => $year]) }}" class="btn-link !px-0">← {{ __('hr_leave.balance.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $employee->displayName() }} · {{ Display::number($year) }}</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.hr_leave.balances.person', [$employee, 'year' => $year - 1]) }}" class="btn-secondary">← {{ Display::number($year - 1) }}</a>
            @if ($year <= $thisYear)<a href="{{ route('panel.hr_leave.balances.person', [$employee, 'year' => $year + 1]) }}" class="btn-secondary">{{ Display::number($year + 1) }} →</a>@endif
            @allowed('hr.leave.manage')<a href="{{ route('panel.hr_leave.create', ['employee' => $employee->id]) }}" class="btn-primary">+ {{ __('hr_leave.new') }}</a>@endallowed
        </div>
    </div>
    <div class="card mb-4 overflow-x-auto p-0">@include('hr_leave::partials.balances')</div>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card" aria-labelledby="leaves-title"><h2 id="leaves-title" class="mb-2 font-semibold">{{ __('hr_leave.balance.leaves') }}</h2>
            @forelse ($leaves as $leave)<div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 py-2 text-sm first:border-0"><span><a href="{{ route('panel.hr_leave.show', $leave) }}" class="btn-link !px-0">{{ $leave->kind->name }}</a> @include('hr_leave::partials.dates')</span>@include('hr_leave::partials.state')</div>
            @empty<p class="text-sm text-gray-600">{{ __('hr_leave.balance.no_leaves') }}</p>@endforelse
        </section>
        <div class="space-y-4">
            @if ($year === $thisYear)
                @allowed('hr.leave.manage')
                    <section class="card" aria-labelledby="adjust-title"><h2 id="adjust-title" class="font-semibold">{{ __('hr_leave.balance.adjust') }}</h2><p class="help mb-3">{{ __('hr_leave.balance.adjust_help') }}</p>
                        <form method="POST" action="{{ route('panel.hr_leave.balances.adjust', $employee) }}" class="grid gap-3 sm:grid-cols-2" novalidate>@csrf
                            <x-form.select name="kind_id" :label="__('hr_leave.fields.kind_id')" :options="$kinds->filter(fn ($k) => $k->days_a_year !== null || $k->worked_days !== null)->mapWithKeys(fn ($k) => [(string) $k->id => $k->name])->all()" required />
                            <x-form.select name="way" :label="__('hr_leave.balance.way')" :options="__('hr_leave.balance.ways')" value="plus" required />
                            <x-form.number name="days" :label="__('hr_leave.balance.days')" :decimals="1" :help="__('hr_leave.balance.days_help')" required />
                            <x-form.text name="reason" :label="__('hr.fields.reason')" maxlength="200" required />
                            @error('kind')<p class="error">{{ $message }}</p>@enderror
                            <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
                        </form></section>
                @endallowed
            @endif
            @if ($adjusts->isNotEmpty())
                <section class="card text-sm" aria-labelledby="history-title"><h2 id="history-title" class="mb-2 font-semibold">{{ __('hr_leave.balance.history') }}</h2>
                    @foreach ($adjusts as $row)<p class="border-t border-gray-100 py-1.5 first:border-0">{{ $row->kind->name }}: <span class="font-medium">{{ $row->halves > 0 ? '+' : '' }}{{ LeaveBook::show($row->halves) }}</span> · {{ $row->reason }}<span class="block text-xs text-gray-500">{{ $row->user?->name ?? '—' }}, {{ Display::date($row->created_at->timezone('Asia/Dhaka')) }}</span></p>@endforeach</section>
            @endif
        </div>
    </div>
</x-layouts.panel>
