{{-- M45.05 The pages of bills and money. Needs $at (bills, dues, securities, deductions, report). Added by hand (batch 28). --}}
@php $links = ['bills' => 'panel.con_bills.index', 'dues' => 'panel.con_bills.dues', 'securities' => 'panel.con_bills.securities', 'deductions' => 'panel.con_bills.deductions', 'report' => 'panel.con_bills.report']; @endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 text-sm print:hidden" aria-label="{{ __('con_bills.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['shrink-0 rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('con_bills.nav.'.$key) }}</a>
    @endforeach
</nav>
