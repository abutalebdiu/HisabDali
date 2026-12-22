{{-- M18.12 An invoice's state as a chip. Added by hand (batch 14). --}}
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs',
    'bg-emerald-50 text-emerald-700' => $invoice->state() === 'paid',
    'bg-amber-50 text-amber-800' => $invoice->state() === 'open',
    'bg-rose-50 text-rose-700' => $invoice->state() === 'overdue',
])>{{ __('seller_dues.invoices.state.'.$invoice->state()) }}</span>
