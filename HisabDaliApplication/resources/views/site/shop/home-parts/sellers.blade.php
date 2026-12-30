{{-- Front page of the shop: sellers, the ones the admin picked first. Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
@php use App\Support\Site\SampleCatalog as C; @endphp
    @php $sellers = $picked['sellers'] ?: $sellers; @endphp
    @if ($sellers !== [])
    <section class="mt-10">
        <h2 class="text-xl font-bold text-gray-900">{{ __('site.shop.sellers') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('site.shop.sellers_text') }}</p>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($sellers as $seller)
                <a href="{{ $seller['url'] }}" class="flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm transition hover:border-emerald-400 hover:shadow-md">
                    @if ($seller['logo'])<img src="{{ $seller['logo'] }}" alt="" loading="lazy" class="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-emerald-100">@else @include('site.partials.icon-tile', ['emoji' => $seller['icon']]) @endif
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-gray-900">{{ C::t($seller['name']) }}</p>
                        <p class="mt-0.5 flex items-center gap-1 text-xs text-gray-500">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-3.5 w-3.5']) {{ C::t($seller['area']) }}</p>
                    </div>
                    {{-- A real seller's key starts with "b-" (ShopCatalog::seller); the others are samples, checked by nobody. --}}
                    @if (str_starts_with($seller['key'], 'b-'))<span class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">✓ {{ __('site.shop.verified') }}</span>
                    @else<span class="shrink-0 rounded-full bg-gray-700 px-2 py-0.5 text-xs font-medium text-white">{{ __('ads_public.sample') }}</span>@endif
                </a>
            @endforeach
        </div>
    </section>
    @endif
