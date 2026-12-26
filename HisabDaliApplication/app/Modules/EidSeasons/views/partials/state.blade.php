{{-- M62.05 Needs $eidSeason. Added by hand (batch 38). --}}
@php $word = $eidSeason->state(); @endphp
<span @class(['shrink-0 rounded-full px-2.5 py-1 text-xs font-medium', 'bg-emerald-100 text-emerald-800' => $word === 'running', 'bg-sky-100 text-sky-800' => $word === 'coming', 'bg-gray-100 text-gray-700' => in_array($word, ['over', 'off'], true)])>{{ __('eid_seasons.states.'.$word) }}</span>
