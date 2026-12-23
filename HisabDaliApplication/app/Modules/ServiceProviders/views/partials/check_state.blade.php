{{-- M81.10 How one check stands, as a small mark. Needs $state (key of service_provider_checks.states). Added by hand (batch 23). --}}
<span @class(['inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium', 'bg-emerald-50 text-emerald-800' => in_array($state, ['passed', 'verified'], true),
    'bg-amber-50 text-amber-800' => in_array($state, ['waiting', 'old', 'too_old'], true), 'bg-rose-50 text-rose-800' => in_array($state, ['refused', 'failed'], true), 'bg-gray-100 text-gray-700' => $state === 'none'])>{{ __('service_provider_checks.states.'.$state) }}</span>
