{{-- M13.02 Cashbook: account picker, day / range switch. Written by hand. --}}
<div class="flex flex-wrap items-center gap-2 mb-4">
    <a href="{{ route('panel.cashbook.index', array_filter(['account' => $account === 'all' ? null : $account])) }}"
       @class(['whitespace-nowrap rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $mode === 'day', 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $mode !== 'day'])>{{ __('cashbook.day_view') }}</a>
    <a href="{{ route('panel.cashbook.index', array_filter(['view' => 'range', 'account' => $account === 'all' ? null : $account])) }}"
       @class(['whitespace-nowrap rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $mode === 'range', 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $mode !== 'range'])>{{ __('cashbook.range_view') }}</a>
    <a href="{{ route('panel.money_accounts.index') }}" class="btn-link sm:ml-auto">{{ __('cashbook.all_accounts') }} →</a>
</div>
