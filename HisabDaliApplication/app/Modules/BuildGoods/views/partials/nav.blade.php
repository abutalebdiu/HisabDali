{{-- M64 The tabs of a shop of building materials. $at: goods, reckon, sites or deliveries. Added by hand (batch 38). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['goods' => ['panel.build_goods.index', 'core.inventory.item.view'], 'reckon' => ['panel.build_goods.reckon', 'core.inventory.item.view'], 'sites' => ['panel.site_credits.index', 'commerce.hardware.site.view'], 'deliveries' => ['panel.site_deliveries.index', 'commerce.hardware.delivery.view']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('build_goods.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('build_goods.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
