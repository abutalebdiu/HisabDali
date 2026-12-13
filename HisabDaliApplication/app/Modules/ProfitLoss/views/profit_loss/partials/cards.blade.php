{{--
    M13.06 Three cards: আয়, খরচ, লাভ (a negative profit shows as ক্ষতি in red,
    MSG-M13.06-02). Variable: $totals. Added by hand.
--}}
@php use App\Support\Display; use App\Modules\Stock\Support\Num; @endphp
<div class="grid grid-cols-3 gap-3 mb-4">
    <div class="card !p-4">
        <p class="text-xs text-gray-500">{{ __('profit_loss.cards.income') }}</p>
        <p class="text-base sm:text-lg font-semibold mt-0.5">{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($totals['income'])) }}</p>
    </div>
    <div class="card !p-4">
        <p class="text-xs text-gray-500">{{ __('profit_loss.cards.expense') }}</p>
        <p class="text-base sm:text-lg font-semibold mt-0.5">{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($totals['expense'])) }}</p>
    </div>
    <div @class(['card !p-4', 'border-red-200 bg-red-50/40' => $totals['profit'] < 0])>
        <p class="text-xs text-gray-500">{{ $totals['profit'] < 0 ? __('profit_loss.cards.loss') : __('profit_loss.cards.profit') }}</p>
        <p @class(['text-base sm:text-lg font-semibold mt-0.5', 'text-emerald-700' => $totals['profit'] >= 0, 'text-red-700' => $totals['profit'] < 0])>{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) (abs($totals['profit']))) }}</p>
    </div>
</div>
@if ($totals['income'] === 0 && $totals['expense'] === 0)
    <p class="card text-gray-600 mb-4">{{ __('profit_loss.msg.no_lines') }}</p>
@elseif ($totals['profit'] < 0)
    <p class="text-sm text-red-700 mb-4">{{ __('profit_loss.msg.loss', ['amount' => \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) (-$totals['profit']))]) }}</p>
@endif
