{{--
    M15.14 The shop's page of a vehicle or big machine (PG-P18): photos, facts, papers with the registration covered, the
    seller's number after a press, a message (M20.04) and a time to come and see it. Nothing here goes into the bag. Data from
    BigPage. Added by hand (batch 17).
--}}
@php
    use App\Modules\BigListings\Models\BigListing;
    use App\Modules\BigListings\Models\ListingViewing;
    use App\Modules\BigListings\Support\BigCard;
    use App\Modules\BigListings\Support\ViewingTimes;
    use App\Modules\Listings\Support\ListingPhotos;
    use App\Support\Display;
    use App\Support\Site\SampleCatalog as C;
    use App\Support\Site\ShopCatalog;

    $name = C::t($product['name']);
    $facts = array_filter([
        __('big_listings.site.kind') => $big->bigKind?->label(),
        __('big_listings.site.brand') => $big->brandName(),
        __('big_listings.site.model') => $big->model,
        __('site.shop.spec_year') => $big->made_year === null ? null : Display::digits((string) $big->made_year),
        __('site.shop.spec_km') => $big->km === null ? null : __('site.shop.km', ['km' => Display::number(number_format($big->km))]),
        __('site.shop.spec_fuel') => $big->fuelLabel(),
        __('big_listings.fields.gear') => $big->pickLabel('gear'),
        __('big_listings.fields.cc') => $big->cc === null ? null : __('big_listings.site.cc', ['cc' => Display::number($big->cc)]),
        __('big_listings.fields.past') => $big->pickLabel('past'),
        __('site.shop.spec_condition') => $big->conditionLabel(),
    ], fn ($v) => filled($v));
    $papers = array_filter(['registration' => $big->paperText('registration'), 'fitness' => $big->paperText('fitness'), 'tax_token' => $big->paperText('tax_token')]);
    $login = route('shop.big.login', $listing->slug);
@endphp
<x-layouts.shop :title="$name" :current="$product['category']">
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('site.shop.title') }}</a>
        <span aria-hidden="true">/</span>
        @if ($category)
            <a class="hover:text-emerald-700" href="{{ route('shop.products', ['category' => $category['slug']]) }}">{{ C::t($category) }}</a>
            <span aria-hidden="true">/</span>
        @endif
        <span class="break-words text-gray-700">{{ $name }}</span>
    </nav>

    <div class="mt-4 grid gap-6 lg:grid-cols-2">
        <div>
            <div class="relative grid h-72 place-items-center overflow-hidden rounded-3xl border border-gray-200 bg-white text-8xl shadow-sm lg:h-96">
                @if ($listing->photos->isNotEmpty())
                    <img id="listing_photo" src="{{ ListingPhotos::url($listing, $listing->photos->first(), 'large') }}" alt="{{ $name }}" class="absolute inset-0 h-full w-full object-contain">
                @else
                    <span aria-hidden="true">{{ $product['icon'] }}</span>
                @endif
                @if ($big->conditionLabel())<span class="absolute left-4 top-4 rounded-full bg-gray-900 px-3 py-1 text-sm font-semibold text-white">{{ $big->conditionLabel() }}</span>@endif
            </div>
            @if ($listing->photos->count() > 1)
                <div class="mt-3 grid grid-cols-5 gap-3">
                    @foreach ($listing->photos as $photo)
                        <a href="{{ ListingPhotos::url($listing, $photo, 'large') }}" onclick="document.getElementById('listing_photo').src = this.href; return false" class="overflow-hidden rounded-xl border border-gray-200 hover:border-emerald-500">
                            <img src="{{ ListingPhotos::url($listing, $photo) }}" alt="{{ __('storefront.listing.photo', ['name' => $name, 'no' => Display::number($loop->iteration)]) }}" loading="lazy" class="h-16 w-full object-cover">
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h1 class="break-words text-2xl font-bold text-gray-900 sm:text-3xl">{{ $name }}</h1>
            <p class="mt-1 text-sm text-gray-500">{{ BigCard::line($product) }}</p>
            <p class="mt-3 flex flex-wrap items-baseline gap-2">
                <span class="text-3xl font-bold text-emerald-700">{{ $big->price_kind === BigListing::ASK || $big->price_paisa === null ? __('big_listings.site.price_ask') : ShopCatalog::taka((int) $big->price_paisa) }}</span>
                @if ($big->price_kind === BigListing::TALK)<span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700">{{ __('site.shop.negotiable') }}</span>
                @elseif ($big->price_kind === BigListing::FIXED)<span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">{{ __('site.shop.fixed_price') }}</span>@endif
            </p>
            <p class="mt-3 flex items-center rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">@include('site.partials.icon', ['name' => 'pin', 'class' => 'mr-2 h-4 w-4 shrink-0']) {{ __('site.shop.pickup_only') }}@if (filled(C::t($product['area']))) ({{ C::t($product['area']) }})@endif</p>

            @if ($isOwn)
                <p class="mt-5 rounded-xl bg-gray-50 p-4 text-sm text-gray-700">{{ __('big_listings.site.own') }}</p>
            @else
                <section id="call" class="mt-5">
                    @if ($mobile !== null)
                        <a href="tel:{{ $mobile }}" class="btn-primary h-12 w-full justify-center text-lg font-bold tracking-wide">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-5 w-5']) {{ Display::digits((string) preg_replace('/^\+88/', '', $mobile)) }}</a>
                    @elseif ($hasMobile && $callLogin)
                        <a href="{{ $login }}" class="btn-primary h-12 w-full justify-center text-base">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-5 w-5']) {{ __('big_listings.site.call_login') }}</a>
                    @elseif ($hasMobile)
                        <form method="POST" action="{{ route('shop.big.call', $listing->slug) }}">
                            @csrf
                            <button type="submit" class="btn-primary h-12 w-full justify-center text-base">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-5 w-5']) {{ __('big_listings.site.call') }}</button>
                        </form>
                    @endif
                    @error('call')<p class="error">{{ $message }}</p>@enderror
                    @if ($hasMobile && $mobile === null)<p class="mt-1 text-xs text-gray-500">{{ __('big_listings.site.call_why') }}</p>@endif
                </section>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <a href="#viewing" class="btn-secondary h-12 w-full justify-center text-base">@include('site.partials.icon', ['name' => 'calendar', 'class' => 'h-5 w-5']) {{ __('site.shop.book_viewing') }}</a>
                    <div class="[&>a]:mt-0 [&>a]:h-12 [&>a]:w-full [&>a]:text-base">@includeIf('shop_chats::partials.start', ['listing' => $listing, 'order' => null])</div>
                </div>
            @endif
            @include('site.partials.wishlist-button', ['slug' => $product['slug']])

            <div class="mt-6 rounded-xl bg-gray-50 p-4">
                <p class="text-sm font-semibold text-gray-900">{{ __('big_listings.site.rules_title') }}</p>
                <ul class="mt-3 space-y-2 text-sm text-gray-700">
                    @foreach (__('big_listings.site.rules') as $rule)
                        <li class="flex gap-3"><span class="shrink-0 text-emerald-700">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5'])</span><span class="min-w-0 flex-1">{{ $rule }}</span></li>
                    @endforeach
                </ul>
            </div>

            @php $tag = $product['seller_url'] ? 'a' : 'div'; @endphp
            <{{ $tag }} @if ($product['seller_url']) href="{{ $product['seller_url'] }}" @endif class="mt-4 flex items-center gap-3 rounded-xl border border-gray-200 p-4 hover:border-emerald-400">
                @include('site.partials.icon-tile', ['icon' => 'shop', 'size' => 'h-10 w-10'])
                <div class="min-w-0 flex-1">
                    <p class="text-xs text-gray-500">{{ __('site.shop.seller') }}</p>
                    <p class="break-words font-semibold text-gray-900">{{ C::t($product['seller']) }} <span class="ml-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">✓ {{ __('site.shop.verified') }}</span></p>
                    <p class="text-xs text-gray-500">{{ C::t($product['area']) }}</p>
                </div>
            </{{ $tag }}>
        </div>
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm lg:col-span-2">
            <h2 class="font-semibold text-gray-900">{{ __('site.shop.details') }}</h2>
            <p class="mt-2 whitespace-pre-line break-words leading-relaxed text-gray-700">{{ $listing->description }}</p>
            <h2 class="mt-6 font-semibold text-gray-900">{{ __('big_listings.site.specs') }}</h2>
            <dl class="mt-2 grid text-sm sm:grid-cols-2">
                @foreach ($facts as $label => $value)
                    <div class="flex justify-between gap-4 border-b border-gray-100 py-2 sm:mr-6"><dt class="text-gray-500">{{ $label }}</dt><dd class="min-w-0 break-words text-right font-medium text-gray-900">{{ $value }}</dd></div>
                @endforeach
            </dl>
            @if ($papers !== [])
                <h2 class="mt-6 font-semibold text-gray-900">{{ __('big_listings.site.papers') }}</h2>
                <dl class="mt-2 grid text-sm sm:grid-cols-2">
                    @foreach ($papers as $paper => $value)
                        <div class="flex justify-between gap-4 border-b border-gray-100 py-2 sm:mr-6"><dt class="text-gray-500">{{ __('big_listings.fields.'.$paper) }}</dt><dd class="text-right font-medium text-gray-900">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                <p class="mt-2 text-xs text-gray-500">{{ __('big_listings.site.registration_hint') }}</p>
            @endif
        </section>

        <section id="viewing" class="h-fit rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="flex items-center gap-2 font-semibold text-gray-900">@include('site.partials.icon', ['name' => 'calendar', 'class' => 'h-5 w-5 text-emerald-600']) {{ __('big_listings.site.viewing') }}</h2>
            <dl class="mt-3 space-y-1 text-sm text-gray-700">
                <div><dt class="inline text-gray-500">{{ __('big_listings.site.viewing_hours') }}:</dt> <dd class="inline">{{ ViewingTimes::hoursText($big) }}</dd></div>
                @if (filled($big->view_place))<div><dt class="inline text-gray-500">{{ __('big_listings.site.viewing_place') }}:</dt> <dd class="inline break-words">{{ $big->view_place }}</dd></div>@endif
            </dl>
            @if ($isOwn)
                {{-- Nothing to ask of oneself. --}}
            @elseif ($mine)
                <p class="mt-4 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{{ __('big_listings.site.viewing_mine', ['time' => ListingViewing::timeText($mine->at())]) }} {{ $mine->stateLabel() }}</p>
                <a href="{{ route('shop.viewings.show', $mine->getKey()) }}" class="btn-secondary mt-3 h-11 w-full justify-center">{{ __('big_listings.site.viewing_open') }}</a>
            @elseif (! $mayAsk)
                <a href="{{ $login }}" class="btn-primary mt-4 h-11 w-full justify-center">{{ __('big_listings.site.viewing_login') }}</a>
            @elseif ($days === [])
                <p class="mt-4 text-sm text-gray-600">{{ __('big_listings.site.viewing_none') }}</p>
            @else
                <p class="mt-3 text-sm text-gray-600">{{ __('big_listings.site.viewing_text') }}</p>
                <form method="POST" action="{{ route('shop.big.viewing', $listing->slug) }}" class="mt-4 space-y-4" novalidate>
                    @csrf
                    <x-form.select name="day" :label="__('listing_viewings.fields.day')" :options="$days" required />
                    <x-form.select name="time" :label="__('listing_viewings.fields.time')" :options="$times" required />
                    <x-form.text name="name" :label="__('listing_viewings.fields.name')" :value="$user?->name" maxlength="100" autocomplete="name" required />
                    <x-form.mobile name="mobile" :label="__('listing_viewings.fields.mobile')" :value="$user?->mobile === null ? null : preg_replace('/^\+88/', '', $user->mobile)" required />
                    <x-form.textarea name="note" :label="__('listing_viewings.fields.note')" :help="__('listing_viewings.note_help')" maxlength="500" rows="2" />
                    <button type="submit" class="btn-primary h-11 w-full justify-center">{{ __('big_listings.site.viewing_send') }}</button>
                    <p class="text-xs text-gray-500">{{ __('big_listings.site.viewing_shares') }}</p>
                </form>
            @endif
        </section>
    </div>

    @if ($related !== [])
        <section class="mt-10">
            <h2 class="text-xl font-bold text-gray-900">{{ __('site.shop.related') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($related as $item)
                    @include('site.partials.product-card', ['product' => $item])
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.shop>
