{{--
    M16.01 The admin's banners at the top of the shop, one beside the other
    in a strip that is swiped or moved with the arrows (a single one has
    none). The words stand on the picture; without a picture, on green. A
    banner leads only inside this website. Added by hand (batch 12).
--}}
@php use App\Modules\Storefront\Support\Banners; @endphp
<section class="relative" aria-label="{{ __('storefront.home.banners') }}">
    <div id="shop_banners" class="flex snap-x snap-mandatory gap-4 overflow-x-auto scroll-smooth rounded-3xl" tabindex="0">
        @foreach ($banners as $banner)
            @php $link = Banners::link($banner); $picture = $banner->pictureUrl(); @endphp
            <{{ $link ? 'a' : 'div' }} @if ($link) href="{{ $link }}" @endif class="relative flex h-48 w-full shrink-0 snap-start flex-col justify-end overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-600 to-teal-700 p-6 text-white sm:h-72 sm:p-10">
                @if ($picture)
                    <img src="{{ $picture }}" alt="" class="absolute inset-0 h-full w-full object-cover" @if (! $loop->first) loading="lazy" @endif>
                    <span class="absolute inset-0 bg-gradient-to-t from-gray-900/75 to-transparent" aria-hidden="true"></span>
                @endif
                <span class="relative max-w-xl text-2xl font-bold tracking-tight sm:text-3xl">{{ $banner->title() }}</span>
                @if ($banner->text())<span class="relative mt-1 max-w-xl text-sm sm:text-base">{{ $banner->text() }}</span>@endif
            </{{ $link ? 'a' : 'div' }}>
        @endforeach
    </div>
    @if ($banners->count() > 1)
        <div class="mt-3 flex justify-end gap-2">
            @foreach ([-1 => 'site.shop.banner_back', 1 => 'site.shop.banner_next'] as $by => $label)
                <button type="button" onclick="hdBanner({{ $by }})" aria-label="{{ __($label) }}" class="grid h-9 w-9 place-items-center rounded-full border border-gray-300 bg-white text-gray-700 hover:border-emerald-400 hover:text-emerald-700"><span @class(['rotate-180' => $by < 0])>@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</span></button>
            @endforeach
        </div>
        <script>
            function hdBanner(by) { const s = document.getElementById('shop_banners'); s.scrollBy({ left: by * s.clientWidth, behavior: 'smooth' }); }
        </script>
    @endif
</section>
