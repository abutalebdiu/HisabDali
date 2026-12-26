{{-- M63 The tabs of a phone shop. $at: goods, serials, warranties, claims, centers, repairs, used, plans. Repairs, used phones and instalments show when their pages are there. Added by hand (batch 38). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'goods' => ['panel.phone_goods.index', 'core.inventory.item.view'], 'serials' => ['panel.serials.index', 'core.inventory.item.view'], 'warranties' => ['panel.warranties.index', 'commerce.phone_shop.warranty.view'], 'claims' => ['panel.warranty_claims.index', 'commerce.phone_shop.warranty.view'],
        'centers' => ['panel.service_centers.index', 'commerce.phone_shop.warranty.view'], 'repairs' => ['panel.repairs.index', 'commerce.phone_shop.repair.view'], 'used' => ['panel.used_phones.index', 'commerce.phone_shop.used.view'], 'plans' => ['panel.sale_plans.index', 'commerce.phone_shop.plan.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('phone_goods.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('phone_goods.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
