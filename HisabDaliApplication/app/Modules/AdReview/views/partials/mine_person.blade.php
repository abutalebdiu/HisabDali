{{-- M80.08 What holds for the signed-in person's ads now, why, until when, and how to object. Shows nothing when all is well. Added by hand (batch 20). --}}
@php
    use App\Modules\AdReview\Support\AdReviews; use App\Modules\AdReview\Support\AdSanctions;
    $locale = app()->getLocale() === 'en' ? 'en' : 'bn';
    // The hardest of them says it all.
    $holds = auth()->user() === null ? null : AdSanctions::running((string) auth()->id())->first();
@endphp
@if ($holds)
    <div class="mb-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" role="status">
        <p class="font-semibold">{{ __('ad_review.mine.'.$holds->kind) }}</p>
        <p class="mt-1">{{ __('ad_review.mine.until', ['until' => $holds->until_at ? AdReviews::day($holds->until_at, $locale) : __('ad_review.no_end')]) }}</p>
        <p class="mt-1 break-words">{{ __('ad_review.mine.reason', ['reason' => $holds->reason]) }}</p>
        <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1"><a href="{{ route('site.contact') }}" class="font-medium underline">{{ __('ad_review.mine.object') }}</a> <a href="{{ route('ads.rules') }}" class="font-medium underline">{{ __('ad_review.mine.read_rules') }}</a></p>
    </div>
@endif
