{{-- The state of a buyer's whole order in one colour. Needs $status (ShopOrder::STATUSES). Added by hand (batch 13). --}}
<span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-amber-100 text-amber-900' => in_array($status, ['waiting', 'unpaid'], true),
    'bg-sky-100 text-sky-900' => $status === 'preparing',
    'bg-indigo-100 text-indigo-900' => $status === 'on_the_way',
    'bg-emerald-100 text-emerald-800' => $status === 'done',
    'bg-gray-200 text-gray-700' => $status === 'cancelled'])>{{ __('shop_order.statuses.'.$status) }}</span>
