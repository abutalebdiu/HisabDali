{{-- M32.03 Invoice status as a small badge, "overdue" included. Added by hand. --}}
<span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset {{ $invoice->statusTone() }}">{{ $invoice->statusLabel() }}</span>
