{{-- M44.05 The account of one group: what stays, planned and real costs, every cost. Needs what TravelCostController::show gives. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\TravelBookings\Support\BookingWords; use App\Modules\TravelCosts\Models\TravelCost; use App\Modules\TravelCosts\Support\CostReport; use App\Modules\TravelCosts\Support\Profit; use App\Support\Access\Access; use App\Support\Display;
    $w = fn (string $k) => __('travel_costs.columns.'.$k); $gone = $group->state === 'cancelled'; $before = in_array($group->state, ['planned', 'active'], true);
    $lines = array_filter(['income' => $row['income'], 'kept' => $row['kept'], 'air' => (int) $row['air'], 'more' => $row['more']], fn ($n, $k) => $n !== 0 || $k === 'income', ARRAY_FILTER_USE_BOTH);
    $spent = array_filter(['tickets' => $row['tickets'], 'stay' => $row['stay'], 'other' => $row['other'], 'lost' => $row['lost'], 'extra' => $row['extra']], fn ($n) => $n !== 0);
    $planned = $row['planned'] > 0 || array_sum(array_map(array_sum(...), $plan)) > 0;
@endphp
<x-layouts.panel :title="__('travel_costs.title').': '.$group->name">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.travel_costs.index') }}" class="btn-link !px-0">← {{ __('travel_costs.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $group->name }}</h1><p class="text-gray-700">{{ $group->daysText() }}</p><p class="text-sm text-gray-600">{{ Display::digits($group->number()) }} · {{ $group->package->name }} · {{ $group->stateLabel() }}</p></div>
        <div class="flex flex-wrap gap-2 print:hidden">
            @allowed('service.travel.cost.create')<a href="{{ route('panel.travel_costs.create', ['group' => $group->getKey()]) }}" class="btn-primary">+ {{ __('travel_costs.new') }}</a>@endallowed
            @foreach ($formats as $f)<a href="{{ route('panel.travel_costs.show', [$group, 'export' => $f]) }}" class="btn-secondary" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>{{ __('reports.export.formats.'.$f) }}</a>@endforeach
        </div>
    </div>
    @if (session('report_error'))<p class="alert-error" role="alert">{{ session('report_error') }}</p>@endif
    <section class="card mb-4" aria-labelledby="result-title">
        <h2 id="result-title" class="font-semibold">{{ __('travel_costs.one.result') }}</h2>
        <dl class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($lines as $key => $sum)<div class="flex justify-between gap-3 py-1.5"><dt>{{ $w($key) }}</dt><dd class="tabular-nums">{{ $sum < 0 ? '- '.Money::show(-$sum) : Money::show($sum) }}</dd></div>@endforeach
            @foreach ($spent as $key => $sum)<div class="flex justify-between gap-3 py-1.5"><dt class="text-gray-600">{{ $w($key) }}</dt><dd class="tabular-nums text-gray-700">- {{ Money::show($sum) }}</dd></div>@endforeach
            <div class="flex justify-between gap-3 py-2 text-base font-semibold"><dt>{{ $w($row['profit'] < 0 ? 'loss' : 'profit') }}</dt><dd @class(['tabular-nums', 'text-rose-700' => $row['profit'] < 0])>{{ Money::show(abs($row['profit'])) }}</dd></div>
        </dl>
        <dl class="mt-2 grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 text-sm sm:grid-cols-4">
            <div><dt class="text-gray-600">{{ $w('people') }}</dt><dd class="font-semibold">{{ Display::number($row['people']) }}</dd></div>
            @if (Profit::each($row) !== null)<div><dt class="text-gray-600">{{ $w('each') }}</dt><dd class="font-semibold">{{ $row['profit'] < 0 ? '- ' : '' }}{{ Money::show(abs(Profit::each($row))) }}</dd></div>@endif
            @if (Profit::percent($row) !== null)<div><dt class="text-gray-600">{{ $w('percent') }}</dt><dd class="font-semibold">{{ Profit::percent($row) }}</dd></div>@endif
            <div><dt class="text-gray-600">{{ $w('left') }}</dt><dd class="font-semibold">{{ Money::show($row['left']) }}</dd></div>
            <div><dt class="text-gray-600">{{ $w('owed') }}</dt><dd class="font-semibold">{{ Money::show($row['owed']) }}</dd></div>
            @if ($row['held'] > 0)<div><dt class="text-gray-600">{{ $w('held') }}</dt><dd class="font-semibold text-amber-800">{{ Money::show($row['held']) }}</dd></div>@endif
        </dl>
        @if ($before)<p class="help mt-3">{{ __('travel_costs.so_far') }}</p>@elseif ($row['waiting_income'] > 0)<p class="help mt-3">{{ __('travel_costs.only_agreed', ['amount' => Money::show($row['waiting_income'])]) }}</p>@endif
        @if ($airTickets > 0)<p class="help">{{ __($air ? 'travel_costs.air_n' : 'travel_costs.air_hidden', ['n' => Display::number($airTickets)]) }}</p>@endif
    </section>

    <section id="plan" class="card mb-4" aria-labelledby="plan-title">
        <h2 id="plan-title" class="font-semibold">{{ __('travel_costs.plan.title') }}</h2><p class="help">{{ __('travel_costs.plan.help') }}</p>
        @if ($planned)
            <p class="mt-1 text-sm text-gray-700">{{ $row['people'] > 0 ? __('travel_costs.plan.for', ['n' => Display::number($row['people'])]) : __('travel_costs.one.no_people') }}</p>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach (TravelCost::KINDS as $kind)
                    @php $was = CostReport::planned($plan, $kind, $row['people']); $over = $row[$kind] - $was; @endphp
                    <li class="flex items-start justify-between gap-3 py-2"><span>{{ __('travel_costs.kinds.'.$kind) }}<span class="block text-xs text-gray-600">{{ __('travel_costs.plan.planned') }} {{ Money::show($was) }}</span></span>
                        <span class="text-right">{{ __('travel_costs.plan.real') }} <span class="font-semibold tabular-nums">{{ Money::show($row[$kind]) }}</span><span @class(['block text-xs', 'text-rose-700' => $over > 0, 'text-gray-600' => $over <= 0])>{{ __('travel_costs.plan.'.($over > 0 ? 'more' : ($over < 0 ? 'less' : 'even')), ['amount' => Money::show(abs($over))]) }}</span></span></li>
                @endforeach
            </ul>
        @endif
        @allowed('service.travel.cost.create')
            <details class="mt-2 print:hidden" @if (collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'plan'))) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('travel_costs.plan.edit') }}</summary>
                <form method="POST" action="{{ route('panel.travel_costs.plan', $group) }}" class="mt-3 max-w-xl space-y-3" novalidate>@csrf @method('PUT')
                    @foreach (TravelCost::KINDS as $kind)
                        <fieldset><legend class="text-sm font-medium">{{ __('travel_costs.kinds.'.$kind) }}</legend><div class="mt-1 grid grid-cols-2 gap-3">@foreach (['each', 'fixed'] as $part)<x-form.number :name="'plan['.$kind.']['.$part.']'" :label="__('travel_costs.plan.'.$part)" :value="$plan[$kind][$part.'_paisa'] ? BookingWords::short($plan[$kind][$part.'_paisa']) : null" />@endforeach</div></fieldset>
                    @endforeach
                    <button type="submit" class="btn-secondary">{{ __('travel_costs.plan.save') }}</button>
                </form>
            </details>
        @endallowed
    </section>

    <section class="card mb-4" aria-labelledby="costs-title">
        <h2 id="costs-title" class="font-semibold">{{ __('travel_costs.one.title') }}</h2>
        @if ($costs->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('travel_costs.one.none') }}</p>
        @else
            <ul class="divide-y divide-gray-100">
                @foreach ($costs as $cost)
                    @php $sums = $cost->sums(); $stands = $cost->stands(); @endphp
                    <li><a href="{{ route('panel.travel_costs.cost', $cost) }}" class="flex items-start justify-between gap-3 py-3 hover:bg-gray-50">
                        <span class="min-w-0"><span class="block font-medium">{{ $cost->what }}</span><span class="block text-xs text-gray-600">{{ $cost->kindLabel() }} · {{ Display::date($cost->spent_on) }} · {{ $cost->party?->name ?? __('travel_costs.one.at_once') }}</span>
                            @if ($cost->people && $cost->each_paisa)<span class="block text-xs text-gray-600">{{ __('travel_costs.one.people', ['n' => Display::number($cost->people), 'each' => Money::show($cost->each_paisa)]) }}</span>@endif</span>
                        <span class="shrink-0 text-right text-sm"><span @class(['block font-semibold tabular-nums', 'text-gray-400 line-through' => ! $stands])>{{ Money::show($cost->total_paisa) }}</span>@if (! $stands)<span class="block text-xs text-gray-600">{{ __('travel_costs.one.gone') }}</span>@endif
                            @if ($sums['back'] > 0)<span class="block text-xs text-gray-600">{{ __('travel_costs.one.came_back', ['amount' => Money::show($sums['back'])]) }}</span>@endif @if ($sums['lost'] > 0)<span class="block text-xs text-rose-700">{{ __('travel_costs.one.lost', ['amount' => Money::show($sums['lost'])]) }}</span>@endif</span>
                    </a></li>
                @endforeach
            </ul>
        @endif
        <p class="help mt-2">{{ __('travel_costs.air_rule') }}</p>
        @unless ($left || $gone)<p class="help">{{ __('travel_costs.one.ahead') }}</p>@endunless
    </section>
    <div class="flex flex-wrap gap-2 print:hidden">
        @allowed('service.travel.package.view')<a href="{{ route('panel.travel_packages.groups.show', $group) }}" class="btn-secondary">{{ __('travel_costs.one.open_group') }}</a>@endallowed
        @if ($before || ($gone && ($row['held'] > 0 || $row['tickets'] + $row['stay'] + $row['other'] > 0)))@allowed('service.travel.cost.manage')<a href="{{ route('panel.travel_costs.cancel', $group) }}" class="btn-secondary">{{ __('travel_costs.one.cancel') }}</a>@endallowed @endif
    </div>
</x-layouts.panel>
