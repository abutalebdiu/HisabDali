{{-- M24.02 A business's status as a small badge, with "trial" for an active business still in its free month. --}}
@php $inTrial = $business->status === 'active' && $business->trial_ends_on && $business->trialDaysLeft() > 0; @endphp
<span @class([
    'whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset',
    'bg-emerald-50 text-emerald-700 ring-emerald-200' => $business->status === 'active',
    'bg-rose-50 text-rose-700 ring-rose-200' => $business->status === 'suspended',
    'bg-gray-100 text-gray-600 ring-gray-200' => $business->status === 'closed',
])>{{ __('businesses.options.status.'.$business->status) }}</span>
@if ($inTrial)
    <span class="whitespace-nowrap rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800 ring-1 ring-inset ring-amber-200">{{ __('businesses.trial_badge') }}</span>
@endif
