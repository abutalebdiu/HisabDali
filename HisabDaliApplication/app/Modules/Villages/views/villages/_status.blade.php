{{-- M03.07 Village proposals: status chip. Added by hand. --}}
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-normal ring-1 ring-inset',
    'bg-amber-50 text-amber-800 ring-amber-200' => $status === 'pending',
    'bg-emerald-50 text-emerald-700 ring-emerald-200' => $status === 'approved',
    'bg-sky-50 text-sky-700 ring-sky-200' => $status === 'merged',
    'bg-gray-100 text-gray-600 ring-gray-200' => $status === 'rejected',
])>{{ __('villages.options.status.'.$status) }}</span>
