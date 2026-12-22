{{-- M13.20 The state of a year. Needs $state. Added by hand (batch 21). --}}
<span @class(['inline-block shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium',
    'bg-gray-200 text-gray-800' => $state === 'closed', 'bg-sky-50 text-sky-800' => $state === 'running', 'bg-amber-100 text-amber-900' => $state === 'next',
    'bg-red-50 text-red-800' => $state === 'open', 'bg-gray-100 text-gray-600' => in_array($state, ['empty', 'reopened'], true)])>{{ __('year_close.states.'.$state) }}</span>
