{{-- M21.03 Its stage as a chip. @include('featured::partials.stage', ['row' => $row]) Added by hand (batch 18). --}}
@php $stage = $row->stage(); @endphp
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs',
    'bg-amber-50 text-amber-800' => $stage === 'waiting',
    'bg-emerald-50 text-emerald-700' => $stage === 'running' && ! $row->hold_reason,
    'bg-sky-50 text-sky-700' => $stage === 'later',
    'bg-gray-100 text-gray-700' => $stage === 'ended',
    'bg-rose-50 text-rose-700' => in_array($stage, ['rejected', 'stopped'], true) || ($stage === 'running' && $row->hold_reason),
])>{{ $stage === 'running' && $row->hold_reason ? __('featured.held') : __('featured.stages.'.$stage) }}</span>
