{{-- M18.09 How a seller stands against the limit, as a chip. Added by hand (batch 14). --}}
@php $state = $account->isStopped() ? 'stopped' : ($account->over_since ? 'over' : ($account->warned_at ? 'near' : 'ok')); @endphp
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs',
    'bg-emerald-50 text-emerald-700' => $state === 'ok',
    'bg-amber-50 text-amber-800' => in_array($state, ['near', 'over'], true),
    'bg-rose-50 text-rose-700' => $state === 'stopped',
])>{{ __('seller_dues.state.'.$state) }}</span>
