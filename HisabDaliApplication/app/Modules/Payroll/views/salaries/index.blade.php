{{-- M79.04 Who is paid how (/panel/salaries). Needs $employees, $now, $whole, $search, $left, $missing. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('payroll.salaries.title')">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('payroll.salaries.title') }}</h1>
        <a href="{{ route('panel.pay_items.index') }}" class="btn-secondary">{{ __('pay_items.title') }}</a>
    </div>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('payroll.salaries.intro') }}</p>
    @include('hr::partials.nav', ['at' => 'salaries'])
    @if ($missing > 0)<p class="card mb-4 border-amber-300 bg-amber-50 text-sm text-amber-900">{{ __('payroll.salaries.missing', ['count' => Display::number($missing)]) }}</p>@endif

    <form method="GET" action="{{ route('panel.salaries.index') }}" class="mb-4 flex flex-wrap items-center gap-2" role="search">
        @if ($left)<input type="hidden" name="show" value="left">@endif
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('hr.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        <a href="{{ route('panel.salaries.index', $left ? [] : ['show' => 'left']) }}" class="btn-link">{{ $left ? __('payroll.salaries.working') : __('payroll.salaries.left') }}</a>
    </form>

    @if ($employees->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('payroll.salaries.none') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('payroll.sheet.name') }}</th><th>{{ __('payroll.fields.kind') }}</th><th class="text-right">{{ __('payroll.fields.basic') }}</th><th class="text-right">{{ __('payroll.fields.gross') }}</th><th>{{ __('payroll.fields.starts_on') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($employees as $employee)
                        @php $id = (string) $employee->id; $pay = $now[$id] ?? null; @endphp
                        <tr>
                            <td><a href="{{ route('panel.salaries.show', $employee) }}" class="font-medium text-gray-900 hover:underline">{{ $employee->displayName() }}</a><span class="block text-xs text-gray-500">{{ Display::digits($employee->number) }}@if ($employee->post) · {{ $employee->post->name }}@endif</span></td>
                            @if ($pay)
                                <td>{{ __('hr.pay_kinds.'.$pay->kind) }}</td><td class="text-right whitespace-nowrap">{{ $pay->basic_paisa > 0 ? Money::show($pay->basic_paisa) : '—' }}</td><td class="text-right whitespace-nowrap font-medium">{{ $whole[$id]['gross'] > 0 ? Money::show($whole[$id]['gross']) : '—' }}</td><td class="whitespace-nowrap">{{ Display::date($pay->starts_on) }}</td>
                            @else
                                <td colspan="4" class="text-amber-800">{{ __('payroll.salaries.no_pay') }}</td>
                            @endif
                            <td class="text-right whitespace-nowrap"><a href="{{ route('panel.salaries.show', $employee) }}" class="btn-link">{{ __('ui.view') }}</a>@allowed('hr.salary.manage')<a href="{{ route('panel.salaries.create', $employee) }}" class="btn-link">{{ $pay ? __('payroll.salaries.new') : __('payroll.salaries.write') }}</a>@endallowed</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $employees->links() }}</div>
    @endif
</x-layouts.panel>
