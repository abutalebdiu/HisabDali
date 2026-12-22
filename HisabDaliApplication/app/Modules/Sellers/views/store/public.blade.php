{{--
    M15.03 The public store page (/shop/stores/{slug}). Added by hand (batch
    10): verified badge, area, hours, checked licences without their full
    numbers, and the place where the seller's listings will be (MS6).
--}}
@php
    use App\Modules\Sellers\Models\SellerStore;
    use App\Support\Display;

    $days = array_values(array_intersect(SellerStore::DAYS, (array) $store->open_days));
    $allDays = count($days) === count(SellerStore::DAYS);
    $phone = $store->show_phone && $store->phone ? preg_replace('/^\+88/', '', $store->phone) : null;
@endphp

<x-layouts.shop :title="$store->name">
    <section class="overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-600 to-teal-700 text-white">
        @if ($store->cover_path)
            <img src="{{ route('shop.store_image', [$store->slug, 'cover']) }}" alt="" class="h-40 w-full object-cover sm:h-56">
        @endif
        <div class="flex items-center gap-4 p-6 sm:p-8">
            @if ($store->logo_path)
                <img src="{{ route('shop.store_image', [$store->slug, 'logo']) }}" alt="" class="h-16 w-16 shrink-0 rounded-2xl bg-white object-cover shadow-md">
            @else
                <span class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-white text-emerald-700 shadow-md" aria-hidden="true">@include('site.partials.icon', ['name' => 'shop', 'class' => 'h-8 w-8'])</span>
            @endif
            <div class="min-w-0 flex-1">
                <h1 class="break-words text-2xl font-bold sm:text-3xl">{{ $store->name }}</h1>
                <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-emerald-50">
                    <span class="flex items-center gap-1">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-4 w-4']) {{ $store->areaLabel() }}</span>
                    <span class="rounded-full bg-white/20 px-2 py-0.5 text-xs font-medium">✓ {{ __('seller_store.public.verified') }}</span>
                </p>
            </div>
        </div>
    </section>

    <div class="mt-6 grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($store->about)
                <section class="card">
                    <h2 class="font-semibold">{{ __('seller_store.public.about') }}</h2>
                    <p class="mt-2 whitespace-pre-line break-words text-sm text-gray-700">{{ $store->about }}</p>
                </section>
            @endif
            <section class="card">
                <h2 class="font-semibold">{{ __('seller_store.public.products') }}</h2>
                {{-- Listings of M15.11 come here in MS6. --}}
                <p class="mt-2 text-sm text-gray-600">{{ __('seller_store.public.products_soon') }}</p>
            </section>
        </div>

        <aside class="space-y-4">
            <section class="card text-sm">
                <h2 class="font-semibold">{{ __('seller_store.public.visit') }}</h2>
                <ul class="mt-2 space-y-2 text-gray-700">
                    @if ($store->address_line)
                        <li>{{ $store->address_line }}</li>
                    @endif
                    @if ($days !== [])
                        <li>{{ $allDays ? __('seller_store.public.every_day') : collect($days)->map(fn ($d) => __('seller_store.days.'.$d))->join(', ') }}@if ($store->opens_at && $store->closes_at), {{ Display::digits($store->opens_at.' – '.$store->closes_at) }}@endif</li>
                    @endif
                    <li>{{ __($store->has_pickup ? 'seller_store.public.pickup_yes' : 'seller_store.public.pickup_no') }}</li>
                    @if ($phone)
                        <li><a href="tel:{{ $store->phone }}" class="font-medium text-emerald-700 hover:underline">{{ Display::digits($phone) }}</a></li>
                    @endif
                </ul>
            </section>

            @if ($licences->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ __('seller_store.public.licences') }}</h2>
                    <ul class="mt-2 space-y-2 text-gray-700">
                        @foreach ($licences as $licence)
                            <li>✓ {{ $licence->typeLabel() }} <span class="text-gray-500">{{ $licence->maskedNumber() }}</span>
                                <span class="block text-xs text-gray-500">{{ $licence->premisesLabel() }} · {{ __('seller_store.public.valid_until', ['date' => Display::date($licence->expires_on)]) }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.shop>
