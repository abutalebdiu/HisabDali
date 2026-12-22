{{-- M15.12 State badge of an online product. Needs $listing. Added by hand (batch 12). --}}
<span @class([
    'inline-block rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset whitespace-nowrap',
    'bg-emerald-50 text-emerald-800 ring-emerald-200' => $listing->isOnSale(),
    'bg-amber-50 text-amber-800 ring-amber-200' => $listing->holdLabel() !== null,
    'bg-sky-50 text-sky-800 ring-sky-200' => $listing->status === 'in_review',
    'bg-red-50 text-red-800 ring-red-200' => $listing->status === 'rejected',
    'bg-gray-100 text-gray-700 ring-gray-200' => in_array($listing->status, ['draft', 'paused'], true),
])>{{ $listing->holdLabel() ?? $listing->statusLabel() }}</span>
