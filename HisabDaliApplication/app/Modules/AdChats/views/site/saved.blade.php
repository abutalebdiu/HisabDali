{{-- M80.05 "সংরক্ষণ করা বিজ্ঞাপন" (/account/saved_ads). Needs $saves (SavedAds::list): "ad" is there only while everybody can see it. Added by hand (batch 20). --}}
@php use App\Modules\AdChats\Support\AdOffers; @endphp
<x-layouts.site :title="__('ad_chat.saved.title')">
    @include('site.partials.page-head', ['heading' => __('ad_chat.saved.title'), 'intro' => __('ad_chat.saved.intro'), 'parent' => [__('account.menu'), route('account.home')]])
    <section class="mx-auto max-w-4xl space-y-5 px-4 py-8">
        @if (session('status'))<p class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('status') }}</p>@endif
        @if ($saves->isEmpty())
            <div class="rounded-2xl border border-gray-200 bg-white p-6 text-gray-600 shadow-sm"><p>{{ __('ad_chat.saved.empty') }}</p><a href="{{ route('ads.index') }}" class="btn-secondary mt-3">{{ __('ad_chat.browse') }}</a></div>
        @else
            <ul class="space-y-3">
                @foreach ($saves as $save)
                    @php $ad = $save->ad; $photo = $ad?->photos->first(); @endphp
                    <li @class(['flex items-start gap-3 rounded-2xl border border-gray-200 p-4 text-sm shadow-sm', 'bg-white' => $ad, 'bg-gray-50' => ! $ad])>
                        @if ($photo)<img src="{{ route('ads.photo', [$photo, 'small']) }}" alt="" loading="lazy" class="h-20 w-24 shrink-0 rounded-xl border border-gray-200 object-cover">@endif
                        <div class="min-w-0 flex-1">
                            @if ($ad)
                                <a href="{{ route('ads.show', $ad->slug) }}" class="break-words font-medium text-violet-800 hover:underline">{{ $ad->title }}</a>
                                <p class="mt-0.5 text-gray-600"><span class="font-semibold text-emerald-700">{{ $ad->priceLabel() }}</span> · {{ $ad->placeLabel() }}</p>
                                @if ($save->price_paisa !== null && $save->price_paisa !== $ad->price_paisa)<p class="mt-0.5 text-xs text-gray-600">{{ __('ad_chat.saved.then', ['price' => AdOffers::taka($save->price_paisa)]) }}</p>@endif
                            @else
                                <p class="break-words font-medium text-gray-600">{{ $save->title }}</p>
                                <p class="mt-0.5 font-medium text-amber-800">{{ __('ad_chat.'.($save->sold ? 'ad_sold' : 'ad_gone')) }}</p>
                            @endif
                            <form method="POST" action="{{ route('ads.keep', $save->ad_id) }}" class="mt-2">@csrf<button type="submit" class="text-gray-600 underline hover:text-red-700">{{ __('ad_chat.saved.take_off') }}</button></form>
                        </div>
                    </li>
                @endforeach
            </ul>
            {{ $saves->links() }}
        @endif
        <p class="text-sm"><a href="{{ route('shop.wishlist') }}" class="font-medium text-emerald-700 hover:underline">{{ __('ad_chat.saved.products') }}</a></p>
    </section>
</x-layouts.site>
