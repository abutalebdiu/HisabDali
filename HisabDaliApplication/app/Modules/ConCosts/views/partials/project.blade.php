{{-- M45.02 On the page of a project: what it cost so far by kind. Needs $project. Added by hand (batch 28). --}}
@php
    use App\Modules\ConCosts\Support\CostBook; use App\Modules\Ledger\Support\Money;
    $sums = CostBook::sums((string) $project->business_id, [(string) $project->operation_id])[(string) $project->operation_id];
@endphp
<section class="card" aria-labelledby="costs-title">
    <h2 id="costs-title" class="flex justify-between gap-3 font-semibold"><span>{{ __('con_costs.partial.title') }}</span><span class="tabular-nums">{{ Money::signed($sums['cost']) }}</span></h2>
    @if (array_filter($sums) === [])<p class="mt-2 text-sm text-gray-600">{{ __('con_costs.partial.none') }}</p>
    @else<dl class="mt-2 grid grid-cols-2 gap-3 text-sm">@foreach ($sums as $kind => $paisa)@continue($kind === 'cost' || $paisa === 0)<div><dt class="text-gray-600">{{ __('con_costs.kinds.'.$kind) }}</dt><dd class="font-semibold tabular-nums">{{ Money::signed($paisa) }}</dd></div>@endforeach</dl>@endif
    <div class="mt-3 flex flex-wrap items-center gap-3">
        @if ($project->isOpen())@allowed('service.contractor.cost.create')<a href="{{ route('panel.con_costs.create', ['project' => $project->getKey()]) }}" class="btn-secondary !px-3 !py-1.5">{{ __('con_costs.new') }}</a>@endallowed @endif
        <a href="{{ route('panel.con_costs.index', ['project' => $project->getKey()]) }}" class="btn-link !px-0">{{ __('con_costs.partial.open') }}</a>
    </div>
</section>
