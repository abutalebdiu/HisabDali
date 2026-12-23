{{-- M30.02 One purchase, sale, home use or gift in a list. Needs $trade (with lines, party), $who (label or null). Added by hand (batch 25). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\LivestockBooks\Support\TradeWords; use App\Support\Display; $due = $trade->relationLoaded('voucher') && ! $trade->isUndone() && in_array($trade->kind, ['buy', 'sale'], true) ? (int) $trade->voucher?->duePaisa() : 0; @endphp
<li @class(['py-2.5', 'opacity-60' => $trade->isUndone()])>
    <a href="{{ route('panel.livestock_books.trades.show', $trade) }}" class="flex items-start justify-between gap-3">
        <span class="min-w-0"><span class="font-medium">{{ __('livestock_books.trades.'.$trade->kind) }}: {{ $trade->lines->map(fn ($l) => TradeWords::line($l))->implode(', ') }}</span>
            <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([Display::date($trade->done_on), $who, $trade->party?->name, $trade->isUndone() ? __('livestock_books.trade.cancelled') : null])) }}</span></span>
        <span class="shrink-0 text-right"><span @class(['font-medium', 'line-through' => $trade->isUndone()])>{{ $trade->total_paisa > 0 ? Money::show($trade->total_paisa) : '' }}</span>@if ($due > 0)<span class="block text-xs text-amber-800">{{ __('livestock_books.columns.due') }} {{ Money::show($due) }}</span>@endif</span>
    </a>
</li>
