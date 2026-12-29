{{-- M74.05 Costs, profit and pay of a coaching centre. Needs $at (costs, profit). Added by hand (batch 44). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('coaching_costs.nav.name') }}">
    @foreach (['costs' => 'cost', 'profit' => 'profit', 'pay' => 'pay'] as $key => $may)
        @allowed('education.coaching.'.$may.'.view')<a href="{{ route('panel.coaching_'.$key.'.index') }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('coaching_costs.nav.'.$key) }}</a>@endallowed
    @endforeach
    @allowed('core.ledger.bill.view')<a href="{{ route('panel.recurring_bills.index') }}" class="rounded-full border border-gray-200 bg-white px-3 py-1.5 text-gray-600 hover:bg-gray-50">{{ __('coaching_costs.nav.bills') }}</a>@endallowed
</nav>
