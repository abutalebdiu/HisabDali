{{--
    M80.10, M80.11 এগিয়ে দিন (/account/ads/{ad}/boost): what can be bought for
    one of my ads, what it costs, and what becomes of the money when the ad ends
    early. Needs $ad, $photo, $offers, $marks, $orders. Added by hand (batch 20).
--}}
@php
    use App\Modules\AdBoosts\Models\AdOrder; use App\Modules\AdBoosts\Support\AdBoosts; use App\Modules\AdBoosts\Support\AdLife; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $left = AdLife::daysLeft($ad);
@endphp
<x-layouts.site :title="__('ad_boosts.page.title')">
    @include('site.partials.page-head', ['heading' => __('ad_boosts.page.title'), 'intro' => __('ad_boosts.page.intro'), 'parent' => [__('classifieds.mine.title'), route('account.ads')]])
    <section class="mx-auto max-w-4xl space-y-5 px-4 py-8">
        @foreach (['boost', 'pick', 'feature', 'days', 'seen'] as $field)
            @error($field)<p class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@break @enderror
        @endforeach

        <div class="flex gap-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
            @if ($photo)<img src="{{ route('ads.photo', [$photo, 'small']) }}" alt="" class="h-20 w-24 shrink-0 rounded-xl border border-gray-200 object-cover">@endif
            <div class="min-w-0">
                <p>@include('classifieds::partials.state')</p>
                <p class="mt-1 break-words font-medium text-gray-900">{{ $ad->shownTitle() }}</p>
                <p class="text-sm text-gray-600">{{ $ad->priceLabel() }}@if ($left !== null) · {{ __('ad_boosts.mine.left', ['days' => Display::number($left), 'date' => AdOrder::day($ad->expires_at)]) }}@endif</p>
                @foreach ($marks as $feature => $date)<p class="mt-1 text-sm font-medium text-emerald-700">{{ __('ad_boosts.runs_until', ['what' => __('ad_prices.options.feature.'.$feature), 'date' => $date]) }}</p>@endforeach
            </div>
        </div>

        @forelse ($offers as $feature => $offer)
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="text-lg font-semibold text-gray-900">{{ __('ad_prices.options.feature.'.$feature) }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('ad_boosts.about.'.$feature) }}</p>
                @if ($offer['why'] !== null)
                    <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ __('ad_boosts.why.'.$offer['why']) }}</p>
                @else
                    <form method="POST" action="{{ route('account.ads.boost.store', $ad) }}" class="mt-3 flex flex-wrap gap-2">
                        @csrf
                        @foreach ($offer['options'] as $option)
                            <button type="submit" name="pick" value="{{ $feature }}:{{ $option['days'] }}:{{ $option['paisa'] }}" class="btn-secondary h-11 px-4">@if ($option['days'] !== null){{ __('ad_boosts.days', ['days' => Display::number($option['days'])]) }} · @endif<strong>{{ Money::show($option['paisa']) }}</strong></button>
                        @endforeach
                    </form>
                @endif
            </section>
        @empty
            <p class="rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ __('ad_boosts.page.nothing') }}</p>
        @endforelse

        @if ($offers !== [])
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950">
                <h2 class="font-semibold">{{ __('ad_boosts.terms.title') }}</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach (__('ad_boosts.terms.lines') as $line)<li>{{ $line }}</li>@endforeach
                </ul>
            </div>
        @endif

        @if ($orders->isNotEmpty())
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('ad_boosts.page.orders') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach ($orders as $order)@include('ad_boosts::partials.order_line')@endforeach
                </ul>
            </section>
        @endif
    </section>
</x-layouts.site>
