{{-- Front page of the shop: categories, or the ones the admin picked. Moved out of the page so that the admin can put it elsewhere or leave it out (M24.06, batch 15). --}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; @endphp
    <section class="mt-10">
        <h2 class="text-xl font-bold text-gray-900">{{ __('site.shop.categories') }}</h2>
        <div class="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-7">
            @foreach ($picked['categories'] ?: $categories as $category)
                <a href="{{ route('shop.products', ['category' => $category['slug']]) }}" class="flex flex-col items-center gap-2 rounded-2xl border border-gray-200 bg-white p-4 text-center shadow-sm transition hover:border-emerald-400 hover:shadow-md">
                    @include('site.partials.icon-tile', ['emoji' => $category['icon']])
                    <span class="text-sm font-medium leading-snug text-gray-800">{{ C::t($category) }}</span>
                    <span class="text-xs text-gray-500">{{ __('site.shop.count', ['count' => Display::number($counts[$category['slug']] ?? 0)]) }}</span>
                </a>
            @endforeach
        </div>
    </section>
