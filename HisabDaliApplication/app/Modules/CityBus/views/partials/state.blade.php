{{-- M40.03 Where a sheet stands. Needs $state. Added by hand (batch 26). --}}
<span @class(['inline-block rounded-full px-2 py-0.5 text-xs font-medium', 'bg-amber-100 text-amber-900' => $state === 'draft', 'bg-emerald-100 text-emerald-800' => $state === 'closed', 'bg-gray-100 text-gray-600' => $state === 'stood'])>{{ __('city_bus.states.'.$state) }}</span>
