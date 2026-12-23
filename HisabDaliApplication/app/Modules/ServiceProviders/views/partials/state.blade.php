{{-- M81.02 The state of a provider as a small mark. Needs $provider. Added by hand (batch 22). --}}
<span @class(['inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-emerald-50 text-emerald-800' => $provider->state === 'active', 'bg-amber-50 text-amber-800' => $provider->state === 'waiting',
    'bg-rose-50 text-rose-800' => in_array($provider->state, ['paused', 'refused'], true), 'bg-gray-100 text-gray-700' => $provider->state === 'draft'])>{{ $provider->stateLabel() }}</span>
