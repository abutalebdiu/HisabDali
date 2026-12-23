{{-- M39.02 How a thing of the list is. Needs $thing (state, note), or null. Added by hand (batch 24). --}}
@if ($thing === null)<span class="text-gray-400">{{ __('rental_handovers.not_yet') }}</span>
@else<span @class(['rounded-full px-2 py-0.5 text-xs font-medium', 'bg-emerald-50 text-emerald-800' => $thing['state'] === 'ok', 'bg-rose-100 text-rose-800' => $thing['state'] === 'missing', 'bg-amber-100 text-amber-900' => $thing['state'] === 'damaged'])>{{ __('rental_handovers.states.'.$thing['state']) }}</span>@if ($thing['note'] ?? null)<span class="block text-xs text-gray-600">{{ $thing['note'] }}</span>@endif
@endif
