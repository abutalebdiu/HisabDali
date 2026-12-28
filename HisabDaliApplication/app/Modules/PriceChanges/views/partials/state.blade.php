{{-- M64.04 Needs $state. Added by hand (batch 39). --}}
<span @class(['shrink-0 rounded-full px-3 py-1 text-xs', 'bg-amber-50 text-amber-800' => $state === 'planned', 'bg-emerald-50 text-emerald-800' => $state === 'applied', 'bg-gray-100 text-gray-600' => $state === 'undone'])>{{ __('price_changes.options.state.'.$state) }}</span>
