{{-- M03.05 State of an import (batch 50, by hand). --}}
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-normal ring-1 ring-inset',
    'bg-emerald-50 text-emerald-700 ring-emerald-200' => $status === 'applied',
    'bg-sky-50 text-sky-800 ring-sky-200' => in_array($status, ['uploaded', 'validating', 'applying'], true),
    'bg-amber-50 text-amber-800 ring-amber-200' => $status === 'ready',
    'bg-red-50 text-red-700 ring-red-200' => in_array($status, ['invalid', 'failed'], true),
    'bg-gray-100 text-gray-600 ring-gray-200' => $status === 'cancelled',
])>{{ __('location_imports.status.'.$status) }}</span>
