{{-- Front page of the shop: cheaper now. Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
    @if ($deals !== [])
        <section class="mt-10 rounded-3xl bg-red-50 p-5 sm:p-6">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="flex items-center gap-2 text-xl font-bold text-gray-900">@include('site.partials.icon', ['name' => 'tag', 'class' => 'h-6 w-6 text-red-600']) {{ __('site.shop.deals') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('site.shop.deals_text') }}</p>
                </div>
                <a class="flex shrink-0 items-center gap-1 whitespace-nowrap text-sm font-medium text-emerald-700 hover:underline" href="{{ route('shop.products', ['sort' => 'price_low']) }}">{{ __('site.shop.see_all') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                @foreach ($deals as $product)
                    @include('site.partials.product-card', ['product' => $product])
                @endforeach
            </div>
        </section>
    @endif
