{{-- M58.04 The costs of one cow. Needs $cow, $period, $money (CowCosts::one), $lines (UnitMoney::lines without income). Added by hand (batch 35). --}}
@php use App\Modules\DairyCosts\Support\CowCosts; use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="$cow->label()">
    <a href="{{ route('panel.dairy_costs.index', $period->query()) }}" class="btn-link !px-0">← {{ __('dairy_costs.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $cow->label() }}</h1>
    @include('dairy_costs::partials.period', ['url' => route('panel.dairy_costs.show', $cow->getKey())])
    <dl class="card mb-4 grid max-w-xl grid-cols-2 gap-x-4 gap-y-1 text-sm">@foreach (CowCosts::PARTS as $c)<dt class="text-gray-600">{{ __('dairy_costs.columns.'.$c) }}</dt><dd class="text-right">{{ Money::signed($money[$c]) }}</dd>@endforeach<dt class="font-semibold">{{ __('dairy_costs.columns.running') }}</dt><dd class="text-right font-semibold">{{ Money::show($money['running']) }}</dd></dl>
    @if ($money['bought'] !== 0)<p class="mb-3 text-sm text-gray-600">{{ __('dairy_costs.bought_apart', ['sum' => Money::show($money['bought'])]) }}</p>@endif
    <section class="card" aria-labelledby="cost-lines"><h2 id="cost-lines" class="font-semibold">{{ __('dairy_costs.lines') }}</h2>
        @if ($lines->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('dairy_costs.none') }}</p>@endif
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($lines as $l)<li class="flex justify-between gap-3 py-2"><span class="min-w-0"><span class="font-medium">{{ Display::date(CarbonImmutable::parse($l->day)) }}</span> · {{ $l->heading }}@if ($l->said)<span class="block text-gray-600">{{ $l->said }}</span>@endif @if ($l->voucher_id && VoucherAccess::canView($l->voucher_type))<a href="{{ route('panel.vouchers.show', $l->voucher_id) }}" class="btn-link !px-0 text-xs">{{ $l->number }}</a>@endif</span><span class="shrink-0">{{ Money::signed($l->paisa) }}</span></li>@endforeach</ul></section>
</x-layouts.panel>
