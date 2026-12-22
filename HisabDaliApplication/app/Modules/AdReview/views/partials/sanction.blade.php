{{-- M80.08 One penalty in a line, for the admin. Needs $sanction. Added by hand (batch 20). --}}
@php use App\Modules\AdReview\Support\AdReviews; $locale = app()->getLocale() === 'en' ? 'en' : 'bn'; @endphp
<span class="font-medium">{{ __('ad_review.kinds.'.$sanction->kind) }}</span>
<span class="text-gray-600">· {{ $sanction->step ? __('ad_review.ladder.by_step', ['step' => \App\Support\Display::number($sanction->step)]) : __('ad_review.ladder.by_hand') }}
    · {{ AdReviews::day($sanction->from_at, $locale) }} – {{ $sanction->until_at ? AdReviews::day($sanction->until_at, $locale) : __('ad_review.no_end') }}</span>
<span class="block break-words text-gray-700">{{ __('ad_review.mine.reason', ['reason' => $sanction->reason]) }}</span>
@if ($sanction->lifted_at)<span class="block break-words text-gray-600">{{ __('ad_review.person.over.lifted', ['reason' => $sanction->lift_reason]) }} ({{ AdReviews::day($sanction->lifted_at, $locale) }})</span>
@elseif (! $sanction->isRunning())<span class="block text-gray-600">{{ __('ad_review.person.over.ended') }}</span>@endif
