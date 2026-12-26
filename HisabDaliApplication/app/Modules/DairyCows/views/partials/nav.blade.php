{{-- M58 The tabs of a dairy farm. $at: cows, milk, feed, health, plans, breeding, sales, costs or profit (batch 36). Added by hand (batch 35). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'cows' => ['panel.dairy_cows.index', 'agri.livestock.unit.view'], 'milk' => ['panel.dairy_milk.index', 'agri.livestock.unit.view'], 'feed' => ['panel.dairy_feed.index', 'agri.livestock.unit.view'], 'health' => ['panel.dairy_health.index', 'agri.livestock.unit.view'],
        'plans' => ['panel.care_plans.index', 'agri.livestock.plan.view'], 'breeding' => ['panel.dairy_breeding.index', 'agri.livestock.unit.view'], 'sales' => Access::allows('agri.livestock.milk.deliver') ? ['panel.milk_rounds.index', 'agri.livestock.milk.deliver'] : (Access::allows('agri.livestock.milk.view') ? ['panel.milk_customers.index', 'agri.livestock.milk.view'] : ['panel.livestock_books.trades.index', 'agri.livestock.money.create']) /* batch 36: the round first */, 'costs' => ['panel.dairy_costs.index', 'agri.livestock.profit.view'], 'profit' => ['panel.cow_profit.index', 'agri.livestock.profit.view'],
    ];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('dairy_cows.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('dairy_cows.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
