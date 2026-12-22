{{-- M18.07 The state of a remit as a small label. Needs $remit. Added by hand (batch 16). --}}
<span @class(['whitespace-nowrap rounded-full px-2 py-0.5 text-xs', 'bg-amber-100 text-amber-900' => $remit->isDraft(), 'bg-emerald-50 text-emerald-700' => $remit->state === 'confirmed', 'bg-gray-100 text-gray-700' => $remit->state === 'taken_back'])>{{ $remit->stateLabel() }}</span>
