{{--
    PG-P28 আমার বিজ্ঞাপন (/account/ads, M80.02, M80.09): every draft and ad of
    this person by its state, with days left, figures and buttons. Needs $ads,
    $tab, $counts, $figures. Added by hand (batch 19, 20).
--}}
@php
    use App\Modules\AdBoosts\Support\AdBoosts; use App\Modules\AdBoosts\Support\AdLife; use App\Modules\AdBoosts\Support\AdPrices; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $note = __('classifieds.mine.state_note'); $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka'));
@endphp
<x-layouts.site :title="__('classifieds.mine.title')">
    @include('site.partials.page-head', ['heading' => __('classifieds.mine.title'), 'intro' => __('classifieds.mine.intro'), 'parent' => [__('account.menu'), route('account.home')]])

    <section class="mx-auto max-w-4xl px-4 py-8">
        @error('ad')<p class="mb-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
        @error('sold_for')<p class="mb-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
        @include('ad_review::partials.mine_person')
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-600">{{ __('classifieds.mine.count', ['count' => Display::number($counts['all'])]) }} · <a href="{{ route('account.ad_orders.index') }}" class="font-medium text-emerald-700 hover:underline">{{ __('ad_boosts.mine.orders') }}</a></p>
            <a href="{{ route('ads.create') }}" class="btn-primary h-11 justify-center px-5">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('classifieds.post.title') }}</a>
        </div>
        @include('ad_packages::partials.mine')
        @if ($counts['all'] > 0)
            <nav class="mt-4 flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('classifieds.mine.title') }}">
                @foreach ($counts as $key => $n)
                    @continue($n === 0 && $key !== $tab)
                    <a href="{{ route('account.ads', $key === 'all' ? [] : ['show' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                       @class(['whitespace-nowrap rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $tab !== $key])>{{ __('ad_boosts.mine.tabs.'.$key) }} ({{ Display::number($n) }})</a>
                @endforeach
            </nav>
        @endif

        @if ($ads->isEmpty())
            <p class="mt-4 rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ $counts['all'] === 0 ? __('classifieds.mine.empty') : __('ad_boosts.mine.none_here') }}</p>
        @else
            <ul class="mt-4 space-y-3">
                @foreach ($ads as $ad)
                    @php $left = AdLife::daysLeft($ad); $sums = array_filter($figures[(string) $ad->getKey()] ?? []); @endphp
                    <li class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-start">
                        @if ($photo = $ad->photos->first())<img src="{{ route('ads.photo', [$photo, 'small']) }}" alt="" loading="lazy" class="h-20 w-24 shrink-0 rounded-xl border border-gray-200 object-cover">
                        @else<span class="grid h-20 w-24 shrink-0 place-items-center rounded-xl bg-violet-50 text-3xl" aria-hidden="true">{{ $ad->category?->icon ?: '📷' }}</span>@endif
                        <div class="min-w-0 flex-1">
                            <p class="flex flex-wrap items-center gap-2">@include('classifieds::partials.state') @if ($ad->number)<span class="font-mono text-xs text-gray-500">{{ $ad->number }}</span>@endif
                                @foreach (AdBoosts::marks($ad) as $feature => $date)<span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800">{{ __('ad_boosts.runs_until', ['what' => __('ad_prices.options.feature.'.$feature), 'date' => $date]) }}</span>@endforeach</p>
                            <p class="mt-1 break-words font-medium text-gray-900">{{ $ad->shownTitle() }}</p>
                            <p class="mt-0.5 text-sm text-gray-600">@if ($ad->priceLabel())<span class="font-semibold text-emerald-700">{{ $ad->priceLabel() }}</span> · @endif{{ $ad->category?->label() ?? __('classifieds.post.untitled_category') }}@if ($ad->business) · {{ $ad->business->name }}@endif</p>
                            <p class="mt-0.5 text-xs text-gray-500">
                                @if ($left !== null){{ __('ad_boosts.mine.left', ['days' => Display::number($left), 'date' => $day($ad->expires_at)]) }}
                                @elseif ($ad->state === 'expired' && $ad->expires_at){{ __('ad_boosts.mine.ended_on', ['date' => $day($ad->expires_at)]) }}
                                @elseif ($ad->state === 'sold' && $ad->sold_at){{ __('ad_boosts.mine.sold_on', ['date' => $day($ad->sold_at)]) }}@if ($ad->sold_paisa) {{ __('ad_boosts.mine.sold_at', ['amount' => Money::show($ad->sold_paisa)]) }}@endif
                                @else{{ $ad->isDraft() ? __('classifieds.mine.touched_on', ['date' => $day($ad->touched_at)]) : __('classifieds.mine.sent_on', ['date' => $day($ad->submitted_at)]) }}@endif</p>
                            @if ($sums !== [])<p class="mt-1 flex flex-wrap gap-x-3 text-xs text-gray-600">@foreach ($sums as $what => $n)<span>{{ __('ad_boosts.mine.what.'.$what) }}: <strong>{{ Display::number($n) }}</strong></span>@endforeach</p>@endif
                            @isset($note[$ad->state])<p class="mt-1 text-sm text-gray-700">{{ $note[$ad->state] }}</p>@endisset
                            @if ($ad->low_until?->isFuture() && $ad->state === 'live')<p class="mt-1 text-sm text-amber-800">{{ __('ad_boosts.mine.low', ['date' => $day($ad->low_until)]) }}</p>@endif
                            @if ($ad->admin_reason && ! $ad->isDraft())<p class="mt-1 text-sm text-red-700">{{ __('classifieds.mine.reason', ['reason' => $ad->admin_reason]) }}</p>@endif
                            @include('ad_review::partials.mine_ad')
                            <div class="mt-3">@include('classifieds::partials.mine_buttons')</div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $ads->links() }}</div>
            <p class="mt-5 text-xs text-gray-500">{{ __('classifieds.mine.change_note') }}</p>
        @endif
    </section>
</x-layouts.site>
