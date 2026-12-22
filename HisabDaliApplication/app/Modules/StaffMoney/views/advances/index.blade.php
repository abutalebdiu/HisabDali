{{-- M79.06 Advances to employees (/panel/staff_advances). Needs $advances, $left, $tab, $asked, $leftSum. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\StaffMoney\Controllers\StaffAdvanceController; use App\Support\Display; @endphp
<x-layouts.panel :title="__('staff_advances.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_advances.title') }}</h1><p class="mt-1 text-sm text-gray-600">{{ __('staff_advances.intro') }}</p></div>
        @allowed('hr.salary.pay')<a href="{{ route('panel.staff_advances.create') }}" class="btn-primary">+ {{ __('staff_advances.new') }}</a>@endallowed
    </div>
    @include('hr::partials.nav', ['at' => 'staff_advances'])
    @include('staff_money::partials.links', ['at' => 'staff_advances.title'])
    <p class="mb-3 text-sm text-gray-600">{{ __('staff_advances.left_sum') }}: <span class="font-semibold text-gray-900">{{ Money::show($leftSum) }}</span></p>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm">@foreach (StaffAdvanceController::TABS as $key)<a href="{{ route('panel.staff_advances.index', ['tab' => $key]) }}" @if ($key === $tab) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $tab, 'border-gray-200 bg-white text-gray-700' => $key !== $tab])>{{ __('staff_advances.tabs.'.$key) }}@if ($key === 'asked' && $asked) ({{ Display::number($asked) }})@endif</a>@endforeach</nav>
    @if ($advances->isEmpty())<p class="card text-gray-600">{{ __('staff_advances.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table">
            <thead><tr><th>{{ __('staff_advances.fields.employee_id') }}</th><th>{{ __('staff_advances.fields.state') }}</th><th class="text-right">{{ __('staff_advances.fields.amount') }}</th><th class="text-right">{{ __('staff_advances.fields.instalment') }}</th><th class="text-right">{{ __('staff_advances.left') }}</th><th></th></tr></thead>
            <tbody>@foreach ($advances as $advance)
                <tr><td><span class="font-medium">{{ $advance->employee->displayName() }}</span><span class="block text-xs text-gray-500">{{ Display::digits($advance->number) }}@if ($advance->given_on) · {{ Display::date($advance->given_on) }}@endif</span></td><td>@include('staff_money::partials.state')</td>
                    <td class="whitespace-nowrap text-right">{{ Money::show($advance->amount_paisa) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($advance->instalment_paisa) }}</td><td class="whitespace-nowrap text-right font-medium">{{ $advance->isGiven() ? Money::show($left[(string) $advance->id]) : '—' }}</td>
                    <td class="text-right"><a href="{{ route('panel.staff_advances.show', $advance) }}" class="btn-link">{{ __('ui.view') }}</a></td></tr>
            @endforeach</tbody>
        </table></div>
        <div class="mt-4">{{ $advances->links() }}</div>
    @endif
</x-layouts.panel>
