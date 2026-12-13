{{-- M24.12 Sender ID status chip. Added by hand. --}}
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs',
    'bg-amber-50 text-amber-800' => $status === 'pending',
    'bg-emerald-50 text-emerald-700' => $status === 'approved',
    'bg-rose-50 text-rose-700' => $status === 'rejected',
])>{{ __('sms_sender_ids.options.status.'.$status) }}</span>
