{{-- M82 The tabs of the menu, recipes and raw material. $at: menu, prices, sections, recipes, uses. Added by hand (batch 46). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'menu' => ['panel.rest_menu.index', 'service.restaurant.menu.view'], 'prices' => ['panel.rest_menu.prices', 'service.restaurant.menu.manage'], 'sections' => ['panel.rest_menu.sections', 'service.restaurant.menu.manage'],
        'recipes' => ['panel.rest_recipes.index', 'service.restaurant.recipe.view'], 'uses' => ['panel.dish_uses.index', 'service.restaurant.recipe.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('rest_menu.title') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('rest_menu.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
