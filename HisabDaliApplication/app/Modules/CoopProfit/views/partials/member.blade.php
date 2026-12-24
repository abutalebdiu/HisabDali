{{-- M49.05 Shared profit of a member on the member's own page (coop_members::show). Needs $party. Only for who may see it. Added by hand (batch 31). --}}
@php
    use App\Modules\CoopProfit\Models\ProfitPart; use App\Modules\CoopProfit\Models\ProfitShare; use App\Modules\CoopProfit\Support\Payouts; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $profitSees = Access::allows('community.association.profit.view');
    $profitParts = $profitSees ? ProfitPart::query()->where('party_id', $party->getKey())->whereHas('share', fn ($q) => $q->where('state', ProfitShare::BOOKED))->with('share')->get()->sortByDesc(fn ($p) => $p->share->starts_on)->values() : collect();
    $profitOpen = $profitSees ? Payouts::of($party) : 0;
@endphp
@if ($profitSees && ($profitParts->isNotEmpty() || $profitOpen !== 0))
    <section class="card mb-4 max-w-3xl" aria-labelledby="coop_profit_title">
        <div class="flex items-start justify-between gap-3"><h2 id="coop_profit_title" class="font-semibold">{{ __('coop_profit.member.title') }}</h2><span class="text-right text-sm">{{ __('coop_profit.member.open') }} <strong class="block text-lg tabular-nums">{{ Money::show($profitOpen) }}</strong></span></div>
        <ul class="mt-2 text-sm">@foreach ($profitParts as $p)<li class="flex justify-between gap-3 py-1"><a href="{{ route('panel.coop_profit.show', $p->share->starts_on->toDateString()) }}" class="underline">{{ __('coop_profit.year', ['year' => Display::digits($p->share->year_name)]) }}</a><span class="tabular-nums">{{ Money::show($p->paisa) }}</span></li>@endforeach</ul>
        @if ($profitOpen > 0 && Access::allows('community.association.profit.manage'))<p class="mt-2"><a href="{{ route('panel.coop_profit.pay', ['party' => $party->getKey()]) }}" class="btn-secondary">{{ __('coop_profit.member.pay') }}</a></p>@endif
    </section>
@endif
