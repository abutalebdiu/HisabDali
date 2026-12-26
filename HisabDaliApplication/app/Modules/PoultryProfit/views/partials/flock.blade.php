{{-- M57.05 Money of one flock on its own page, only for who may see profit. Needs only $batch. Added by hand (batch 35). --}}
@php use App\Support\Access\Access; @endphp
@if (Access::allows('agri.livestock.profit.view') && Route::has('panel.poultry_profit.show'))
    @php
        $moneyBatch = \App\Modules\PoultryProfit\Support\FlockResult::of(\App\Support\Access\CurrentBusiness::get(), $batch); $moneyCells = \App\Modules\PoultryProfit\Support\FlockWords::cells($moneyBatch);
        $moneyKeys = array_filter(['cost', 'income', 'feed_kg', 'fcr', 'feed_per', 'live_kg', 'egg_cost', $moneyBatch['running'] ? null : 'per_bird'], fn ($k) => $k !== null && $moneyCells[$k] !== null);
        $moneyWord = $moneyBatch['profit'] >= 0 ? 'kept' : ($moneyBatch['running'] ? 'spent' : 'short');
    @endphp
    <section class="card mb-4 text-sm" aria-label="{{ __('poultry_profit.title') }}">
        <h2 class="font-semibold">{{ __('poultry_profit.title') }}</h2>
        <dl class="mt-1 divide-y divide-gray-100">@foreach ($moneyKeys as $k)<div class="flex justify-between gap-3 py-1"><dt>{{ __('poultry_profit.cells.'.$k) }}</dt><dd class="text-right">{{ $moneyCells[$k] }}</dd></div>@endforeach
            <div class="flex justify-between gap-3 py-1 font-semibold"><dt>{{ __('poultry_profit.'.$moneyWord) }}</dt><dd>{{ \App\Modules\Ledger\Support\Money::show(abs($moneyBatch['profit'])) }}</dd></div></dl>
        <p class="mt-2 flex flex-wrap gap-x-4"><a href="{{ route('panel.poultry_profit.show', $batch) }}" class="btn-link !px-0">{{ __('poultry_profit.open') }}</a>@if ($moneyBatch['running'] && $moneyBatch['now']['alive'] > 0)<a href="{{ route('panel.poultry_profit.show', $batch) }}#if" class="btn-link !px-0">{{ __('poultry_profit.if.title') }}</a>@endif</p>
    </section>
@endif
