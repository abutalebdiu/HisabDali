{{-- M45.05 The state of a bill as a small mark. Needs $bill. Added by hand (batch 28). --}}
<span @class(['inline-block rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-800' => $bill->state === 'certified', 'bg-sky-50 text-sky-800' => $bill->state === 'sent', 'bg-gray-100 text-gray-700' => in_array($bill->state, ['draft', 'cancelled'], true)])>{{ $bill->stateLabel() }}</span>
