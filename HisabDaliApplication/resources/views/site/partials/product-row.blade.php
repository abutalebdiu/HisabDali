{{-- One block of the shop's front page: heading, "see all" and up to four products across. Pass $title, $products, $href; $text and $icon if any. Added by hand (batch 12). --}}
<section class="{{ $class ?? 'mt-10' }}">
    <div class="flex items-center justify-between gap-3">
        <div class="min-w-0 flex-1">
            <h2 class="text-xl font-bold text-gray-900">@isset($icon)<span aria-hidden="true">{{ $icon }}</span> @endisset{{ $title }}</h2>
            @isset($text)<p class="mt-1 text-sm text-gray-600">{{ $text }}</p>@endisset
        </div>
        <a class="flex shrink-0 items-center gap-1 whitespace-nowrap text-sm font-medium text-emerald-700 hover:underline" href="{{ $href }}">{{ __('site.shop.see_all') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
    </div>
    <div class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ($products as $product)
            @include('site.partials.product-card', ['product' => $product])
        @endforeach
    </div>
</section>
