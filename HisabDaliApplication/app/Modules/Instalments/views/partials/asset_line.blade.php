{{-- M13.10 On the page of an asset: is it bought in instalments, and what is left. Needs $asset. Added by hand (batch 21). --}}
@allowed('core.ledger.instalment.view')
@php
    $instPlan = $asset->isOwn() ? \App\Modules\Instalments\Models\InstalmentPlan::query()->where('asset_id', $asset->getKey())->where('state', '!=', \App\Modules\Instalments\Models\InstalmentPlan::CANCELLED)->with('rows')->orderByRaw("case when state = 'active' then 0 else 1 end")->latest('created_at')->first() : null;
@endphp
@if ($instPlan)
    @php $instMoney = \App\Modules\Instalments\Support\InstalmentMoney::of($instPlan); $instNext = \App\Modules\Instalments\Support\InstalmentMoney::next(\App\Modules\Instalments\Support\InstalmentMoney::rows($instPlan, $instMoney)); @endphp
    <p class="card !p-4 text-sm"><a href="{{ route('panel.instalments.show', $instPlan) }}" class="font-medium text-emerald-700 hover:underline">{{ __('instalments.line.asset') }}</a>:
        {{ $instPlan->isSettled() ? __('instalments.line.done') : __('instalments.line.left', ['amount' => \App\Modules\Ledger\Support\Money::show($instMoney['left'])]).($instNext ? ', '.__('instalments.line.next', ['date' => \App\Support\Display::date(\Carbon\CarbonImmutable::parse($instNext['due_on']))]) : '') }}</p>
@elseif ($asset->isOwn() && $asset->isActive() && $asset->purchase_cost_paisa === null && \App\Support\Access\Access::allows('core.ledger.instalment.create'))
    <p class="text-sm"><a href="{{ route('panel.instalments.create', ['asset' => $asset->getKey()]) }}" class="btn-link !px-0">{{ __('instalments.line.add') }}</a></p>
@endif
@endallowed
