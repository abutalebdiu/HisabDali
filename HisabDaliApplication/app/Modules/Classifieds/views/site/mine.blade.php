{{--
    PG-P28 আমার বিজ্ঞাপন (/account/ads, M80.02): every draft and ad of this
    person with its state. Selling, renewing and figures come with M80.09.
    Needs $ads. Added by hand (batch 19).
--}}
@php use App\Support\Display; $note = __('classifieds.mine.state_note'); $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka')); @endphp
<x-layouts.site :title="__('classifieds.mine.title')">
    @include('site.partials.page-head', ['heading' => __('classifieds.mine.title'), 'intro' => __('classifieds.mine.intro'), 'parent' => [__('account.menu'), route('account.home')]])

    <section class="mx-auto max-w-4xl px-4 py-8">
        @error('ad')<p class="mb-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-600">{{ __('classifieds.mine.count', ['count' => Display::number($ads->total())]) }}</p>
            <a href="{{ route('ads.create') }}" class="btn-primary h-11 justify-center px-5">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('classifieds.post.title') }}</a>
        </div>

        @if ($ads->isEmpty())
            <p class="mt-4 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ __('classifieds.mine.empty') }}</p>
        @else
            <ul class="mt-4 space-y-3">
                @foreach ($ads as $ad)
                    <li class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-start">
                        @if ($photo = $ad->photos->first())<img src="{{ route('ads.photo', [$photo, 'small']) }}" alt="" loading="lazy" class="h-20 w-24 shrink-0 rounded-xl border border-gray-200 object-cover">
                        @else<span class="grid h-20 w-24 shrink-0 place-items-center rounded-xl bg-violet-50 text-3xl" aria-hidden="true">{{ $ad->category?->icon ?: '📷' }}</span>@endif
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2">@include('classifieds::partials.state') @if ($ad->number)<span class="font-mono text-xs text-gray-500">{{ $ad->number }}</span>@endif</p>
                            <p class="mt-1 break-words font-medium text-gray-900">{{ $ad->shownTitle() }}</p>
                            <p class="mt-0.5 text-sm text-gray-600">@if ($ad->priceLabel())<span class="font-semibold text-emerald-700">{{ $ad->priceLabel() }}</span> · @endif{{ $ad->category?->label() ?? __('classifieds.post.untitled_category') }}@if ($ad->business) · {{ $ad->business->name }}@endif</p>
                            <p class="mt-0.5 text-xs text-gray-500">{{ $ad->isDraft() ? __('classifieds.mine.touched_on', ['date' => $day($ad->touched_at)]) : __('classifieds.mine.sent_on', ['date' => $day($ad->submitted_at)]) }}</p>
                            @isset($note[$ad->state])<p class="mt-1 text-sm text-gray-700">{{ $note[$ad->state] }}</p>@endisset
                            @if ($ad->admin_reason && ! $ad->isDraft())<p class="mt-1 text-sm text-red-700">{{ __('classifieds.mine.reason', ['reason' => $ad->admin_reason]) }}</p>@endif
                            <div class="mt-3">@include('classifieds::partials.mine_buttons')</div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $ads->links() }}</div>
            <p class="mt-5 text-xs text-gray-500">{{ __('classifieds.mine.change_note') }}</p>
        @endif
        <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('classifieds.look.not_open_yet') }}</p>
    </section>
</x-layouts.site>
