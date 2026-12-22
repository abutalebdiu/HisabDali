{{-- M79.08 Bonuses (/panel/pay_bonuses). Needs $bonuses. Added by hand (batch 19). --}}
@php use App\Modules\Hr\Support\MonthClose; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('payroll.bonus.title')">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('payroll.bonus.title') }}</h1>
        @allowed('hr.salary.manage')<a href="{{ route('panel.pay_bonuses.create') }}" class="btn-primary">+ {{ __('payroll.bonus.new') }}</a>@endallowed
    </div>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('payroll.bonus.intro') }}</p>
    @include('hr::partials.nav', ['at' => 'pay_bonuses'])
    @if ($bonuses->isEmpty())
        <p class="card text-gray-600">{{ __('payroll.bonus.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table">
            <thead><tr><th>{{ __('payroll.bonus.fields.name') }}</th><th>{{ __('payroll.bonus.fields.day') }}</th><th>{{ __('payroll.bonus.fields.way') }}</th><th>{{ __('payroll.bonus.fields.pay_with') }}</th><th></th></tr></thead>
            <tbody>@foreach ($bonuses as $bonus)
                <tr><td><a href="{{ route('panel.pay_bonuses.show', $bonus) }}" class="font-medium text-gray-900 hover:underline">{{ $bonus->name }}</a><span class="block text-xs text-gray-500">{{ __('payroll.bonus.kinds.'.$bonus->kind) }}</span></td><td class="whitespace-nowrap">{{ Display::date($bonus->day) }}</td>
                    <td class="whitespace-nowrap">@include('payroll::pay_bonuses._way')</td>
                    <td>{{ $bonus->pay_with === 'salary' ? __('payroll.bonus.with_salary', ['month' => MonthClose::label($bonus->month)]) : __('payroll.bonus.pay_withs.own') }} @if ($bonus->runs->isNotEmpty())@include('payroll::partials.state', ['state' => $bonus->runs->first()->state])@endif</td>
                    <td class="text-right"><a href="{{ route('panel.pay_bonuses.show', $bonus) }}" class="btn-link">{{ __('ui.view') }}</a></td></tr>
            @endforeach</tbody>
        </table></div>
        <div class="mt-4">{{ $bonuses->links() }}</div>
    @endif
</x-layouts.panel>
