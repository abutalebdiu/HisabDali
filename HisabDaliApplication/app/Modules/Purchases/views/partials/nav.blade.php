{{-- M11 Purchases: tabs between purchases, returns and supplier payments. Written by hand (batch 4). --}}
<nav class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 mb-3" aria-label="{{ __('purchases.title') }}">
    @foreach ([
        'purchases' => [route('panel.purchases.index'), __('purchases.title')],
        'returns' => [route('panel.purchases.returns'), __('purchase_returns.title')],
        'payments' => [route('panel.supplier_payments.index'), __('supplier_payments.title')],
    ] as $key => [$url, $label])
        <a href="{{ $url }}" @class(['shrink-0 whitespace-nowrap rounded-full px-3 py-1.5 text-sm border', 'bg-gray-900 text-white border-gray-900' => $current === $key, 'bg-white border-gray-200 text-gray-700' => $current !== $key])>{{ $label }}</a>
    @endforeach
</nav>
