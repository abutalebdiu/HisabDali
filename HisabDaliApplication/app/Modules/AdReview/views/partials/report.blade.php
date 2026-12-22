{{-- M80.08 The link to report an ad, on its public page. Needs $ad. A visitor logs in first. Added by hand (batch 20). --}}
@php $told = auth()->user() === null ? null : \App\Modules\AdReview\Support\AdReports::byPerson($ad, auth()->user()); @endphp
@if ($told !== null)
    <p class="text-sm text-gray-600">{{ __('ad_review.report.'.($told->state === 'open' ? 'told' : 'told_closed')) }}</p>
@elseif ((string) auth()->id() !== (string) $ad->user_id)
    <a href="{{ route('ads.report', $ad->slug) }}" rel="nofollow" class="inline-flex items-center gap-1 text-sm font-medium text-gray-600 underline hover:text-red-700">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-4 w-4']) {{ __('ad_review.report.link') }}</a>
@endif
