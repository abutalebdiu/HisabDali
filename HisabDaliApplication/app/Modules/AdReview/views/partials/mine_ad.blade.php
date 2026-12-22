{{-- M80.07, M80.08 Beside one of the poster's own ads: hidden by reports, or what has to be done when it was sent back or refused. Needs $ad. Added by hand (batch 20). --}}
@php $why = \App\Modules\AdReview\Models\AdRejectReason::known($ad->reason_key); @endphp
@if ($ad->held_at && $ad->state === 'live')<p class="mt-1 text-sm text-amber-800">{{ __('ad_review.mine.held') }}</p>@endif
@if ($ad->reason_key !== null || $ad->state === 'rejected')
    <p class="mt-1 text-sm text-gray-700">@if ($why){{ __('ad_review.mine.todo', ['todo' => $why->todo()]) }} @endif<a href="{{ route('ads.rules') }}" class="font-medium text-emerald-700 hover:underline">{{ __('ad_review.mine.read_rules') }}</a>@if ($ad->state === 'rejected') · <a href="{{ route('site.contact') }}" class="font-medium text-emerald-700 hover:underline">{{ __('ad_review.mine.object') }}</a>@endif</p>
@endif
