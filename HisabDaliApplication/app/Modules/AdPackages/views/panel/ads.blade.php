{{--
    M80.12 The ads of the shop (/panel/ad_package/ads): which stand on top by the package, one press on and off, how often each was
    seen. Needs $ads, $all, $running, $onTop, $used, $figures. Added by hand (batch 22).
--}}
@php
    use App\Modules\AdPackages\Models\AdPackageOrder; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('commerce.ads.package.buy'); $tops = $running?->top_count ?? 0; $free = max(0, $tops - $onTop);
@endphp
<x-layouts.panel :title="__('ad_package.ads.title')">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <h1 class="text-xl font-semibold">{{ __('ad_package.ads.title') }}</h1>
        <a href="{{ route('ads.create') }}" class="btn-primary">+ {{ __('classifieds.post.title') }}</a>
    </div>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('ad_package.ads.intro') }}</p>
    @include('ad_packages::panel.nav', ['active' => 'ads'])
    @error('package')<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror

    @if ($running === null)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('ad_package.no_running') }} <a href="{{ route('panel.ad_package.index') }}" class="font-medium underline">{{ __('ad_package.see') }}</a></p>
    @else
        <div class="card mb-4 space-y-1 text-sm">
            @if ($running->ads_more > 0)<p>{{ __('ad_package.places') }}: <strong>{{ __('ad_package.of', ['used' => Display::number(min($used, $running->ads_more)), 'all' => Display::number($running->ads_more)]) }}</strong></p>@endif
            @if ($tops > 0)<p>{{ __('ad_package.tops') }}: <strong>{{ __('ad_package.of', ['used' => Display::number(min($onTop, $tops)), 'all' => Display::number($tops)]) }}</strong></p>@endif
            @if ($running->lift_hours)<p>{{ __('ad_package.gives.lift', ['hours' => Display::number($running->lift_hours)]) }}</p>@endif
            <p class="text-xs text-gray-500">{{ $running->holdsFor() }}</p>
        </div>
    @endif

    <nav class="mb-3 flex gap-2 text-sm" aria-label="{{ __('ad_package.ads.title') }}">
        @foreach (['live' => ! $all, 'all' => $all] as $key => $here)<a href="{{ route('panel.ad_package.ads', $key === 'all' ? ['show' => 'all'] : []) }}" @if ($here) aria-current="page" @endif @class(['rounded-full px-3 py-1.5 ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $here, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => ! $here])>{{ __('ad_boosts.mine.tabs.'.$key) }}</a>@endforeach
    </nav>

    @if ($ads->isEmpty())
        <p class="card text-sm text-gray-600">{{ __('ad_package.ads.empty') }}</p>
    @else
        <ul class="space-y-2">
            @foreach ($ads as $ad)
                @php $mark = $ad->package_top_until?->isFuture() ?? false; $sums = array_filter($figures[(string) $ad->getKey()] ?? []); $can = $running !== null && $running->fits($ad) && $ad->isLive() && $ad->held_at === null && ! $ad->low_until?->isFuture(); @endphp
                <li class="card !p-3 flex flex-wrap items-center gap-3">
                    <div class="min-w-0 flex-1 basis-56">
                        <p class="break-words font-medium text-gray-900">@if ($ad->isLive() && $ad->slug)<a href="{{ route('ads.show', $ad->slug) }}" class="hover:underline">{{ $ad->shownTitle() }}</a>@else{{ $ad->shownTitle() }}@endif</p>
                        <p class="text-xs text-gray-500"><span class="font-mono">{{ $ad->number }}</span> · {{ $ad->category?->label() }}@if ($ad->priceLabel()) · {{ $ad->priceLabel() }}@endif · {{ __('ad_package.ads.by', ['name' => $ad->user?->name]) }}</p>
                        <p class="mt-1 flex flex-wrap gap-1 text-xs">
                            @unless ($ad->isLive())<span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-700">{{ __('ad_package.ads.not_live') }}</span>@endunless
                            @if ($mark)<span class="rounded-full bg-amber-500 px-2 py-0.5 font-semibold text-white">{{ __('ad_package.ads.on', ['date' => AdPackageOrder::day($ad->package_top_until)]) }}</span>@endif
                            @if ($ad->has('top'))<span class="rounded-full bg-amber-50 px-2 py-0.5 text-amber-800">{{ __('ad_package.ads.bought', ['date' => AdPackageOrder::day($ad->top_until)]) }}</span>@endif
                            @if ($ad->package_order_id)<span class="rounded-full bg-emerald-50 px-2 py-0.5 text-emerald-800">{{ __('ad_package.ads.place') }}</span>@endif
                        </p>
                        @if ($sums !== [])<p class="mt-1 flex flex-wrap gap-x-3 text-xs text-gray-600">@foreach ($sums as $what => $n)<span>{{ __('ad_boosts.mine.what.'.$what) }}: <strong>{{ Display::number($n) }}</strong></span>@endforeach</p>@endif
                    </div>
                    @if ($may && $mark)
                        <form method="POST" action="{{ route('panel.ad_package.untop', $ad) }}">@csrf @method('DELETE')<button type="submit" class="btn-secondary">{{ __('ad_package.ads.take') }}</button></form>
                    @elseif ($may && $can && $free > 0)
                        <form method="POST" action="{{ route('panel.ad_package.top', $ad) }}">@csrf<button type="submit" class="btn-primary">{{ __('ad_package.ads.put') }}</button></form>
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $ads->links() }}</div>
        @if ($tops > 0 && $free === 0)<p class="mt-3 text-sm text-gray-600">{{ __('ad_package.errors.top_full', ['count' => Display::number($tops)]) }}</p>@endif
    @endif
</x-layouts.panel>
