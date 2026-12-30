{{-- M59.02 Treatment of one animal for everybody, and what it cost so far for who may see costs; on the page of an animal. Needs $unit (LivestockUnit). Added by hand (batch 36). --}}
@php
    use App\Modules\FatProfit\Support\AnimalResult; use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Models\LivestockRecord; use App\Support\Access\Access;
    $fatCare = LivestockRecord::query()->standing()->where('livestock_unit_id', $unit->getKey())->whereIn('kind', ['treatment', 'vaccine', 'worming'])->orderByDesc('done_on')->orderByDesc('created_at')->limit(3)->get();
    $fatMoney = Access::allows('agri.livestock.profit.view') ? AnimalResult::of(\App\Support\Access\CurrentBusiness::get(), $unit) : null;
@endphp
<section class="card mb-4" aria-labelledby="fat-health">
    <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="fat-health" class="font-semibold">{{ __('dairy_costs.health.last_lines') }}</h2><a href="{{ route('panel.fat_costs.health.index', ['cow' => $unit->getKey()]) }}" class="btn-link !px-0 text-sm">{{ __('dairy_costs.health.see') }}</a></div>
    @if ($fatCare->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('fat_costs.health.none_animal') }}</p>@endif
    <ul class="divide-y divide-gray-100 text-sm">@foreach ($fatCare as $r)@include('dairy_costs::partials.line', ['r' => $r, 'named' => false])@endforeach</ul>
    @if ($unit->asset->isActive())@allowed('agri.livestock.record.create')<a href="{{ route('panel.fat_costs.health.create', ['cow' => $unit->getKey()]) }}" class="btn-secondary mt-3">{{ __('dairy_costs.health.write') }}</a>@endallowed @elseif (in_array($unit->asset->status, ['sold', 'retired'], true))@allowed('core.ledger.expense.create')<a href="{{ route('panel.expenses.create', ['asset' => $unit->asset_id]) }}" class="btn-secondary mt-3">{{ __('livestock.late_write.bill') }}</a>@endallowed @endif
</section>
@if ($fatMoney !== null)
    <section class="card mb-4" aria-labelledby="fat-cost"><div class="flex flex-wrap items-center justify-between gap-2"><h2 id="fat-cost" class="font-semibold">{{ __('fat_costs.so_far') }}: {{ Money::signed($fatMoney['cost']) }}</h2>@if (Route::has('panel.fat_profit.show'))<a href="{{ route('panel.fat_profit.show', $unit->getKey()) }}" class="btn-link !px-0 text-sm">{{ __('dairy_costs.more') }}</a>@endif</div>
        <p class="text-sm text-gray-600">{{ collect(AnimalResult::COSTS)->filter(fn ($c) => $fatMoney[$c] !== 0)->map(fn ($c) => __('fat_costs.columns.'.$c).' '.Money::signed($fatMoney[$c]))->implode(' · ') }}</p></section>
@endif
