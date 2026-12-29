{{-- M71 The tabs of the wood and the workshop. $at: goods, showroom, measure, makes or report. Added by hand (batch 42). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'goods' => ['panel.furniture_goods.index', 'core.inventory.item.view'], 'showroom' => ['panel.furniture_goods.showroom', 'core.inventory.item.view'], 'measure' => ['panel.furniture_goods.measure', 'commerce.furniture.make.view'],
        'makes' => ['panel.furniture_makes.index', 'commerce.furniture.make.view'], 'report' => ['panel.furniture_makes.report', 'commerce.furniture.make.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('furniture_goods.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('furniture_goods.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
