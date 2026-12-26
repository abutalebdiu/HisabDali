{{-- M58.04 Treatment of one cow for everybody, and what she cost this month for who may see costs; on the page of a cow. Needs $cow (LivestockUnit). Added by hand (batch 35). --}}
@php
    use App\Modules\DairyCosts\Support\CowCosts; use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Models\LivestockRecord; use App\Support\Access\Access;
    $costToday = now('Asia/Dhaka'); $costSees = Access::allows('agri.livestock.profit.view');
    $cowMoney = $costSees ? CowCosts::one(\App\Support\Access\CurrentBusiness::get(), $cow, $costToday->copy()->startOfMonth()->toDateString(), $costToday->toDateString()) : null;
    $cowCare = LivestockRecord::query()->standing()->where('livestock_unit_id', $cow->getKey())->whereIn('kind', ['treatment', 'vaccine', 'worming'])->orderByDesc('done_on')->orderByDesc('created_at')->limit(3)->get();
@endphp
<section class="card mb-4" aria-labelledby="cow-health">
    <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="cow-health" class="font-semibold">{{ __('dairy_costs.health.last_lines') }}</h2><a href="{{ route('panel.dairy_health.index', ['cow' => $cow->getKey()]) }}" class="btn-link !px-0 text-sm">{{ __('dairy_costs.health.see') }}</a></div>
    @if ($cowCare->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('dairy_costs.health.none_cow') }}</p>@endif
    <ul class="divide-y divide-gray-100 text-sm">@foreach ($cowCare as $r)@include('dairy_costs::partials.line', ['r' => $r, 'named' => false])@endforeach</ul>
    @if ($cow->asset->isActive())@allowed('agri.livestock.record.create')<a href="{{ route('panel.dairy_health.create', ['cow' => $cow->getKey()]) }}" class="btn-secondary mt-3">{{ __('dairy_costs.health.write') }}</a>@endallowed @endif
</section>
@if ($costSees)
    <section class="card mb-4" aria-labelledby="cow-cost"><div class="flex flex-wrap items-center justify-between gap-2"><h2 id="cow-cost" class="font-semibold">{{ __('dairy_costs.this_month') }}: {{ Money::show($cowMoney['running']) }}</h2><a href="{{ route('panel.dairy_costs.show', $cow->getKey()) }}" class="btn-link !px-0 text-sm">{{ __('dairy_costs.more') }}</a></div>
        <p class="text-sm text-gray-600">{{ collect(CowCosts::PARTS)->map(fn ($c) => __('dairy_costs.columns.'.$c).' '.Money::signed($cowMoney[$c]))->implode(' · ') }}</p></section>
@endif
