{{-- M44.05 On the page of a group: what it earns so far. Needs $group; included only with service.travel.cost.view. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\TravelCosts\Support\Profit; use App\Support\Access\Access;
    $sums = Profit::of([$group], Access::allows('service.travel.ticket.cost'))[(string) $group->getKey()];
@endphp
<section class="card mb-4" aria-labelledby="costs-title"><h2 id="costs-title" class="font-semibold">{{ __('travel_costs.partial.title') }}</h2>
    <dl class="mt-2 grid grid-cols-3 gap-3 text-sm">
        @foreach (['income' => $sums['income'], 'cost' => $sums['cost'], ($sums['profit'] < 0 ? 'loss' : 'profit') => abs($sums['profit'])] as $key => $sum)<div><dt class="text-gray-600">{{ __('travel_costs.columns.'.$key) }}</dt><dd @class(['font-semibold tabular-nums', 'text-rose-700' => $key === 'loss'])>{{ Money::show($sum) }}</dd></div>@endforeach
    </dl>
    <p class="mt-3 flex flex-wrap gap-2"><a href="{{ route('panel.travel_costs.show', $group) }}" class="btn-secondary">{{ __('travel_costs.partial.open') }}</a>@allowed('service.travel.cost.create')<a href="{{ route('panel.travel_costs.create', ['group' => $group->getKey()]) }}" class="btn-secondary">+ {{ __('travel_costs.new') }}</a>@endallowed</p>
</section>
