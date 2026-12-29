{{-- M72.04 The page of sales while the part "বিক্রি" (M12) is off. Added by hand (batch 43). --}}
<x-layouts.panel :title="__('brick_sales.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('brick_sales.title') }}</h1>
    @include('brick_seasons::partials.nav', ['at' => 'sales'])
    @include('brick_goods::partials.no_sale')
</x-layouts.panel>
