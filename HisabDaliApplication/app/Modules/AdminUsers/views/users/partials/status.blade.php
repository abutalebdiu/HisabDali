{{-- M24.02 A user's status as a small badge: active, locked or deleted. --}}
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset',
    'bg-emerald-50 text-emerald-700 ring-emerald-200' => $status === 'active',
    'bg-rose-50 text-rose-700 ring-rose-200' => $status === 'locked',
    'bg-gray-100 text-gray-600 ring-gray-200' => ! in_array($status, ['active', 'locked'], true),
])>{{ __('users.options.status.'.$status) }}</span>
