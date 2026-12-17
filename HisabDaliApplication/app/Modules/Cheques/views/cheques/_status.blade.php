{{-- M13.15 A cheque's status as a small coloured label. Written by hand (batch 9). --}}
@php
    $colours = [
        'pending' => 'bg-gray-100 text-gray-800',
        'deposited' => 'bg-blue-100 text-blue-800',
        'cleared' => 'bg-emerald-100 text-emerald-800',
        'bounced' => 'bg-red-100 text-red-800',
        'returned' => 'bg-amber-100 text-amber-800',
        'cancelled' => 'bg-gray-200 text-gray-600',
    ];
    $label = __('cheques.status_by_direction.'.$cheque->direction.'.'.$cheque->status);
    if (str_starts_with($label, 'cheques.')) {
        $label = __('cheques.status.'.$cheque->status);
    }
@endphp
<span class="inline-block rounded px-2 py-0.5 text-xs font-medium {{ $colours[$cheque->status] ?? '' }}">{{ $label }}</span>
