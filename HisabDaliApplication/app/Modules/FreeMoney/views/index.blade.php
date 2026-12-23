{{-- M47.03 Wallets of a freelancer (/panel/free_wallets): what each holds, what is on the way. Needs what FreeWalletController::index() gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $manage = Access::allows('service.freelance.money.manage'); $total = array_sum(array_column($balances, 'paisa')); @endphp
<x-layouts.panel :title="__('free_money.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_money.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_money.help') }}</p></div>
        @if ($manage)<a href="{{ route('panel.free_wallets.create') }}" class="btn-primary">+ {{ __('free_money.index.new') }}</a>@endif</div>
    @include('free_money::partials.nav', ['at' => 'index'])
    @if ($way->isNotEmpty())
        <section class="card mb-4 !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('free_money.index.on_way') }}</h2><ul class="divide-y divide-gray-100">@foreach ($way as $row)
            <li><a href="{{ route('panel.free_wallets.withdrawals.show', $row) }}" class="flex items-start justify-between gap-3 px-4 py-3 text-sm hover:bg-gray-50"><span class="min-w-0">{{ __('free_money.index.way_row', ['wallet' => $row->wallet->label(), 'to' => $row->toLabel()]) }}<span class="block text-xs text-gray-600">{{ __('free_money.index.way_since', ['day' => Display::date($row->left_on)]) }}</span></span>
                <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Fx::show($row->minor, $row->wallet->currency) }}</span>@if ($manage)<span class="text-xs text-emerald-800 underline">{{ __('free_money.index.came') }}</span>@endif</span></a></li>
        @endforeach</ul></section>
    @endif
    @if ($missing > 0)<p class="mb-4 text-sm"><a href="{{ route('panel.free_wallets.withdrawals', ['missing' => 1]) }}" class="text-amber-800 underline">{{ __('free_money.index.missing', ['n' => Display::number($missing)]) }}</a></p>@endif
    @if ($wallets->isEmpty())<p class="card text-gray-600">{{ __('free_money.index.none') }}</p>
    @else
        <ul class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">@foreach ($wallets as $wallet)
            @php $has = $balances[(string) $wallet->getKey()] ?? ['minor' => 0, 'paisa' => 0]; $gone = $onWay[(string) $wallet->getKey()] ?? 0; @endphp
            <li @class(['card', 'opacity-70' => ! $wallet->active])><a href="{{ route('panel.free_wallets.show', $wallet) }}" class="block"><span class="flex items-start justify-between gap-2"><span class="font-semibold">{{ $wallet->name }}</span><span class="shrink-0 text-xs text-gray-600">{{ $wallet->active ? $wallet->kindLabel() : __('free_money.index.closed') }}</span></span>
                <span class="mt-1 block text-2xl font-semibold tabular-nums">{{ Fx::show($has['minor'], $wallet->currency) }}</span>
                @if ($wallet->currency !== Fx::TAKA)<span class="block text-sm text-gray-600">{{ $wallet->currency }} · {{ __('free_money.index.booked', ['amount' => Money::show($has['paisa'])]) }}</span>@endif
                @if ($gone > 0)<span class="block text-sm text-amber-800">{{ __('free_money.index.on_way') }}: {{ Fx::show($gone, $wallet->currency) }}</span>@endif</a>
                @if ($manage && $wallet->active && $has['minor'] - $gone > 0)<a href="{{ route('panel.free_wallets.withdraw', $wallet) }}" class="btn-secondary mt-3 w-full">{{ __('free_money.show.withdraw') }}</a>@endif</li>
        @endforeach</ul>
        <p class="card flex justify-between gap-3 text-sm"><span>{{ __('free_money.index.total') }}</span><span class="font-semibold tabular-nums">{{ Money::show($total) }}</span></p>
    @endif
</x-layouts.panel>
