{{-- Status badge of an application or licence. Needs $status and $label. Added by hand (batch 10). --}}
<span @class([
    'inline-block rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset',
    'bg-emerald-50 text-emerald-800 ring-emerald-200' => $status === 'approved',
    'bg-sky-50 text-sky-800 ring-sky-200' => $status === 'submitted',
    'bg-amber-50 text-amber-800 ring-amber-200' => in_array($status, ['more_info', 'expired'], true),
    'bg-red-50 text-red-800 ring-red-200' => in_array($status, ['rejected', 'suspended', 'revoked'], true),
    'bg-gray-100 text-gray-700 ring-gray-200' => $status === 'draft',
])>{{ $label }}</span>
