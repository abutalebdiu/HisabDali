{{-- The three parts of the market (owner, 13 December 2026): shop, personal ads, services. Shown under the header of the shop and market layouts; $active is 'shop', 'ads' or 'services'. --}}
<nav aria-label="{{ __('market.tabs.label') }}" class="border-t border-gray-100 bg-white">
    <div class="mx-auto flex max-w-6xl gap-1 px-4 text-sm font-medium">
        @foreach (['shop' => ['shop.index', 'shop'], 'ads' => ['ads.index', 'tag'], 'services' => ['services.index', 'sparkle']] as $key => [$route, $icon])
            <a href="{{ route($route) }}" @if ($active === $key) aria-current="page" @endif
               @class(['flex items-center gap-1.5 whitespace-nowrap border-b-2 px-3 py-2.5', 'border-emerald-600 text-emerald-700' => $active === $key, 'border-transparent text-gray-600 hover:text-emerald-700' => $active !== $key])>
                @include('site.partials.icon', ['name' => $icon, 'class' => 'h-4 w-4']) {{ __('market.tabs.'.$key) }}
            </a>
        @endforeach
    </div>
</nav>
