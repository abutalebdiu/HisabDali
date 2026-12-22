{{-- M13.10 On the page of a party: what was bought from it in instalments and is not paid off. Needs $party. Added by hand (batch 21). --}}
@allowed('core.ledger.instalment.view')
@php
    $instPlans = \App\Modules\Instalments\Models\InstalmentPlan::query()->running()->where('party_id', $party->getKey())->with('asset')->latest('bought_on')->get();
    $instMoney = \App\Modules\Instalments\Support\InstalmentMoney::ofMany($instPlans);
@endphp
@if ($instPlans->isNotEmpty())
    <section class="card text-sm"><h2 class="font-semibold">{{ __('instalments.line.party') }}</h2>
        <ul class="mt-2 space-y-1">@foreach ($instPlans as $p)<li class="flex justify-between gap-2"><a href="{{ route('panel.instalments.show', $p) }}" class="text-emerald-700 hover:underline">{{ $p->asset->name }}</a><span>{{ __('instalments.line.left', ['amount' => \App\Modules\Ledger\Support\Money::show($instMoney[(string) $p->id]['left'])]) }}</span></li>@endforeach</ul></section>
@endif
@endallowed
