{{-- M36.07 An override's state chip (worked out when read). Added by hand. --}}
@php $state = $aiLimit->state($month); @endphp
<span @class([
    'inline-flex rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-emerald-100 text-emerald-800' => $state === 'active',
    'bg-sky-100 text-sky-800' => $state === 'scheduled',
    'bg-gray-100 text-gray-700' => in_array($state, ['ended', 'revoked'], true),
])>{{ __('ai_limits.options.state.'.$state) }}</span>
