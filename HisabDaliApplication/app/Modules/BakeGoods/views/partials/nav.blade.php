{{-- M67 The tabs of a bakery. $at: batches, days, shelf, waste, recipes, goods or report. Added by hand (batch 40). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'batches' => ['panel.bake_batches.index', 'commerce.bakery.batch.view'], 'days' => ['panel.bake_days.index', 'commerce.bakery.batch.view'], 'shelf' => ['panel.bake_days.shelf', 'commerce.bakery.batch.view'], 'waste' => ['panel.bake_days.waste', 'commerce.bakery.batch.view'],
        'recipes' => ['panel.bake_recipes.index', 'commerce.bakery.recipe.view'], 'goods' => ['panel.bake_goods.index', 'core.inventory.item.view'], 'report' => ['panel.bake_days.report', 'commerce.bakery.batch.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('bake_batches.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('bake_batches.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
