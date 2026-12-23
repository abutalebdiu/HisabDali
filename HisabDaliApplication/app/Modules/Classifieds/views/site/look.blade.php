{{--
    M80.02 দেখে নিন (/ads/post/{ad}/look): the ad as buyers will see it, the
    rules, and the button that sends it. Needs $ad, $photos, $group, $left
    (free places, null when not counted). Added by hand (batch 19).
--}}
@php use App\Modules\AccountSecurity\Support\Mobile; use App\Modules\AdReview\Support\AdReviews; use App\Modules\Classifieds\Support\AdSettings; use App\Modules\Classifieds\Support\AdTree; use App\Support\Display;
    $url = fn ($photo, $size) => route('ads.photo', [$photo, $size]);
    $say = ['group' => __('ad_categories.options.limit_group.'.$group), 'count' => Display::number((int) $left), 'days' => Display::number((int) AdSettings::get('limit_days'))];
@endphp
<x-layouts.market :title="__('classifieds.look.title')" active="ads" :sample="false">
    <div class="mx-auto max-w-3xl space-y-5">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ __('classifieds.look.title') }}</h1>
            <p class="mt-1 text-gray-600">{{ __('classifieds.look.intro') }}</p>
        </div>
        @error('ad')<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror

        @include('classifieds::partials.ad')

        <section class="rounded-2xl border border-gray-200 bg-white p-5 text-sm shadow-sm">
            <h2 class="font-semibold text-gray-900">{{ __('classifieds.post.step_contact') }}</h2>
            <p class="mt-1 text-gray-700">{{ $ad->contact_name }} ·
                @if ($ad->contact_mode === 'chat'){{ __('classifieds.look.number_hidden') }}
                @else{{ Display::digits(Mobile::local($ad->contact_mobile)) }}, {{ __('classifieds.contact.phone_chat') }}@if ($ad->whatsapp) · {{ __('classifieds.admin.whatsapp') }}@endif @endif</p>
        </section>

        <form method="POST" action="{{ route('ads.send', $ad) }}" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            @csrf
            <h2 class="mb-2 font-semibold text-gray-900">{{ __('classifieds.rules.title') }}</h2>
            @include('classifieds::partials.rules')
            <x-form.checkbox name="rules" :label="__('classifieds.fields.rules')" />
            <div class="mt-4 space-y-2 text-sm">
                {{-- M80.07 (batch 20): looked at first, or at once for a known person where the category allows it; then the days of the category. --}}
                <p class="rounded-lg bg-sky-50 px-3 py-2 text-sky-900">{{ __('classifieds.look.review_note', ['days' => Display::number(AdTree::lifeDays($ad->category))]) }} {{ AdReviews::livesAtOnce(auth()->user(), $ad->category) ? __('classifieds.look.at_once') : __('classifieds.look.review_time', ['hours' => Display::number((int) AdSettings::get('review_hours'))]) }}</p>
                @if ($left !== null)<p @class(['rounded-lg px-3 py-2', 'bg-gray-50 text-gray-700' => $left > 0, 'bg-red-50 text-red-800' => $left === 0])>{{ __('classifieds.look.'.($left > 0 ? 'left' : 'none_left'), $say) }}</p>@endif
                @if ($left === 0)@include('ad_boosts::partials.extra')@endif
                @if ($packed)@include('ad_packages::partials.look')@endif
            </div>
            <div class="mt-4 flex flex-col gap-3 sm:flex-row">
                <button type="submit" class="btn-primary h-12 justify-center px-10 text-base">{{ __('classifieds.look.send') }}</button>
                <a href="{{ route('ads.edit', $ad) }}" class="btn-secondary h-12 justify-center px-8">{{ __('classifieds.look.back') }}</a>
            </div>
        </form>
    </div>
</x-layouts.market>
