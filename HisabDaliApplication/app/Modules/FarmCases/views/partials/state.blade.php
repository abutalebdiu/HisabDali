{{-- State of a question. Needs $case. Added by hand (batch 25). --}}
<span @class(['rounded-full px-2 py-0.5 text-xs font-medium', match ($case->state) { 'asked_back' => 'bg-amber-100 text-amber-900', 'answered' => 'bg-emerald-100 text-emerald-900', 'closed', 'withdrawn' => 'bg-gray-200 text-gray-700', default => 'bg-sky-100 text-sky-900' }])>{{ __('farm_cases.states.'.$case->state) }}</span>
