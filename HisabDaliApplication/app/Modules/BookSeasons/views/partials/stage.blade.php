{{-- M66.04 Where a season stands, as a small chip. Needs $season. Added by hand (batch 40). --}}
@php $word = $season->isOpen() ? $season->stage() : 'closed'; @endphp
<span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-emerald-100 text-emerald-900' => $word === 'now', 'bg-sky-100 text-sky-900' => $word === 'before', 'bg-gray-100 text-gray-700' => in_array($word, ['after', 'closed'], true)])>{{ __('book_seasons.stages.'.$word) }}</span>
