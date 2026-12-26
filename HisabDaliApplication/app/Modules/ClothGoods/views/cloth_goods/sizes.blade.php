{{-- M62.01 More sizes, colours or designs of a good; what it has stands in the grid already. Needs $good, $have, $start. Written by hand (batch 37). --}}
<x-layouts.panel :title="__('cloth_goods.sizes.title').': '.$good->name">
    <a href="{{ route('panel.cloth_goods.show', $good) }}" class="btn-link !px-0">← {{ $good->name }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('cloth_goods.sizes.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('cloth_goods.sizes.intro') }}</p>
    <form method="POST" action="{{ route('panel.cloth_goods.sizes.store', $good) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        @include('cloth_goods::cloth_goods._sizes')
        @include('cloth_goods::cloth_goods._prices')
    </form>
</x-layouts.panel>
