{{-- M79.08 One bonus with what each gets. Needs $bonus, $rows, $used, $run, $closed. Added by hand (batch 19). --}}
@php
    use App\Modules\Hr\Support\MonthClose; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('hr.salary.manage'); $sum = array_sum(array_column($rows, 'amount'));
@endphp
<x-layouts.panel :title="$bonus->name">
    <a href="{{ route('panel.pay_bonuses.index') }}" class="btn-link !px-0">← {{ __('payroll.bonus.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $bonus->name }}</h1>
        <div class="flex flex-wrap gap-2">
            @if ($run)<a href="{{ route('panel.payroll.show', $run) }}" class="btn-primary">{{ __('payroll.bonus.open_run') }}</a>
            @elseif ($manage && $bonus->pay_with === 'own' && ! $bonus->cancelled_at && $closed)<form method="POST" action="{{ route('panel.payroll.store_bonus', $bonus) }}">@csrf<button type="submit" class="btn-primary">{{ __('payroll.bonus.make') }}</button></form>@endif
            @if ($manage && ! $used && ! $bonus->cancelled_at)
                <a href="{{ route('panel.pay_bonuses.edit', $bonus) }}" class="btn-secondary">{{ __('ui.edit') }}</a>
                @if (! $run)<form method="POST" action="{{ route('panel.pay_bonuses.cancel', $bonus) }}">@csrf<button type="submit" class="btn-link text-red-700">{{ __('payroll.bonus.cancel') }}</button></form>@endif
            @endif
        </div>
    </div>
    @foreach (['run', 'month'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach
    @if (! $closed)<p class="card mb-3 border-amber-300 bg-amber-50 text-sm text-amber-900">{{ __('payroll.bonus.needs_closed') }}</p>@endif
    <dl class="card mb-4 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-[14rem_1fr]">
        <dt class="text-gray-500">{{ __('payroll.bonus.fields.kind') }}</dt><dd>{{ __('payroll.bonus.kinds.'.$bonus->kind) }}</dd>
        <dt class="text-gray-500">{{ __('payroll.bonus.fields.day') }}</dt><dd>{{ Display::date($bonus->day) }}</dd>
        <dt class="text-gray-500">{{ __('payroll.bonus.fields.way') }}</dt><dd>@include('payroll::pay_bonuses._way')</dd>
        <dt class="text-gray-500">{{ __('payroll.bonus.fields.pay_with') }}</dt><dd>{{ $bonus->pay_with === 'salary' ? __('payroll.bonus.with_salary', ['month' => MonthClose::label($bonus->month)]) : __('payroll.bonus.pay_withs.own') }}</dd>
        <dt class="text-gray-500">{{ __('payroll.bonus.fields.who') }}</dt><dd>{{ $bonus->for_all ? __('payroll.bonus.for_all') : __('payroll.bonus.chosen', ['count' => Display::number(count($bonus->employee_ids))]) }}</dd>
        @if ($bonus->min_months > 0)<dt class="text-gray-500">{{ __('payroll.bonus.fields.min_months') }}</dt><dd>{{ Display::number($bonus->min_months) }}; {{ __('payroll.bonus.fields.shorter') }}: {{ __('payroll.bonus.shorters.'.$bonus->shorter) }}</dd>@endif
        @if ($bonus->kind === 'attendance')<dt class="text-gray-500">{{ __('payroll.bonus.fields.max_absent') }}</dt><dd>{{ Display::number($bonus->max_absent) }}</dd><dt class="text-gray-500">{{ __('payroll.bonus.fields.max_late') }}</dt><dd>{{ Display::number($bonus->max_late) }}</dd>@endif
    </dl>
    @if ($rows === [])
        <p class="card text-gray-600">{{ __('payroll.bonus.nobody') }}</p>
    @else
        <section class="card overflow-x-auto p-0" aria-labelledby="who-title"><h2 id="who-title" class="px-4 pt-4 font-semibold">{{ __('payroll.bonus.people') }}</h2>
            <table class="table mt-2"><tbody>
                @foreach ($rows as $row)<tr><td>{{ $row['employee']->displayName() }}<span class="block text-xs text-gray-500">{{ Display::digits($row['employee']->number) }}</span>@include('payroll::partials.warnings', ['line' => (object) ['warnings' => $row['warnings']]])</td><td class="text-right whitespace-nowrap font-medium">{{ Money::show($row['amount']) }}</td></tr>@endforeach
                <tr class="font-semibold"><td>{{ __('payroll.sheet.total') }}</td><td class="text-right whitespace-nowrap">{{ Money::show($sum) }}</td></tr>
            </tbody></table>
        </section>
    @endif
</x-layouts.panel>
