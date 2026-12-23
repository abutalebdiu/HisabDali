{{-- M47.03 Money taken out of wallets (/panel/free_wallets/withdrawals?missing=1). Needs $rows, $missing. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('free_money.withdraw.list')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('free_money.withdraw.list') }}</h1>
    @include('free_money::partials.nav', ['at' => 'withdrawals'])
    <p class="mb-3 text-sm"><a href="{{ route('panel.free_wallets.withdrawals', $missing ? [] : ['missing' => 1]) }}" class="underline">{{ __('free_money.withdraw.'.($missing ? 'all' : 'only_missing')) }}</a></p>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('free_money.withdraw.none') }}</p>
    @else<ul class="card mb-3 divide-y divide-gray-100 !p-0">@foreach ($rows as $row)
        <li><a href="{{ route('panel.free_wallets.withdrawals.show', $row) }}" @class(['flex items-start justify-between gap-3 px-4 py-3 text-sm hover:bg-gray-50', 'text-gray-500 line-through' => $row->state === 'cancelled'])><span class="min-w-0"><span class="font-medium">{{ $row->wallet->label() }} → {{ $row->toLabel() }}</span>
            <span class="block text-xs text-gray-600">{{ Display::date($row->came_on ?? $row->left_on) }} · <span @class(['text-amber-800' => $row->state === 'way'])>{{ __('free_money.states.'.$row->state) }}</span>@if ($row->state === 'arrived' && $row->account_id && $row->wallet->currency !== Fx::TAKA) · <span @class(['text-amber-800' => ! $row->paper_on])>{{ __('free_money.withdraw.'.($row->paper_on ? 'paper_got' : 'paper_missing')) }}</span>@endif</span></span>
            <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Fx::show($row->minor, $row->wallet->currency) }}</span>@if ($row->state === 'arrived' && $row->account_id)<span class="block text-xs tabular-nums text-gray-600">{{ Money::show($row->got_paisa) }}</span>@endif</span></a></li>
    @endforeach</ul>{{ $rows->links() }}@endif
</x-layouts.panel>
