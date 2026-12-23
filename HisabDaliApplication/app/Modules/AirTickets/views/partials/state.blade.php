{{-- M44.04 The state of one ticket. Needs $ticket. Added by hand (batch 27). --}}
<span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-800' => $ticket->state === 'issued', 'bg-gray-100 text-gray-600' => $ticket->state === 'void', 'bg-amber-50 text-amber-900' => in_array($ticket->state, ['refunded', 'part'], true)])>{{ $ticket->stateLabel() }}</span>
