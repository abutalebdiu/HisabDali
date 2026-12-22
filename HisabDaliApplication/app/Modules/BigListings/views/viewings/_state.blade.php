{{-- M15.14 State badge of a visit. Needs $viewing. Added by hand (batch 17). --}}
<span @class([
    'inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-amber-50 text-amber-800' => in_array($viewing->state, ['asked', 'offered'], true),
    'bg-emerald-50 text-emerald-800' => in_array($viewing->state, ['agreed', 'done'], true),
    'bg-gray-100 text-gray-700' => ! in_array($viewing->state, ['asked', 'offered', 'agreed', 'done'], true),
])>{{ $viewing->stateLabel() }}</span>
