{{-- M32.08 Order status chip. Added by hand. --}}
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs',
    'bg-amber-50 text-amber-800' => $status === 'awaiting_payment',
    'bg-emerald-50 text-emerald-700' => $status === 'paid',
    'bg-gray-200 text-gray-700' => $status === 'cancelled',
])>{{ __('sms_purchases.options.status.'.$status) }}</span>
