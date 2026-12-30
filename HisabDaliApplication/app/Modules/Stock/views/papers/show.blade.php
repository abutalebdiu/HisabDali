{{--
    M09.01 / M09.02 One stock paper: lines, the movements it made, its
    ledger entry, and Reverse with a reason (MSG-M09.02-09). Papers are
    never edited (FR-M09.02-04). Written by hand (batch 3).
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
    use App\Modules\Stock\Support\StockQty;
@endphp
<x-layouts.panel :title="$stockEntry->number">
    <a href="{{ route('panel.stock.papers') }}" class="btn-link !px-0">← {{ __('stock.papers.title') }}</a>


    <div class="grid gap-4 lg:grid-cols-3 mt-2">
        <div class="lg:col-span-2 space-y-4">
            <section class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-xl sm:text-2xl font-semibold">{{ $stockEntry->kindLabel() }}</h1>
                        <p class="text-sm text-gray-600">{{ $stockEntry->number }} · {{ Display::date($stockEntry->entry_date) }}@if ($stockEntry->creator) · {{ $stockEntry->creator->name }}@endif</p>
                    </div>
                    <div class="text-right">
                        <p class="text-xl font-semibold">{{ Display::money(Num::taka($stockEntry->total_paisa)) }}</p>
                        <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-700' => ! $stockEntry->isReversed(), 'bg-gray-200 text-gray-700' => $stockEntry->isReversed()])>{{ __('stock.papers.statuses.'.$stockEntry->status) }}</span>
                    </div>
                </div>
                @if ($stockEntry->notes)<p class="mt-2 text-sm"><span class="text-gray-500">{{ __('stock.reason') }}:</span> {{ $stockEntry->notes }}</p>@endif
                @if ($stockEntry->isReversed())
                    <p class="mt-2 text-sm text-gray-700 bg-gray-50 rounded-xl px-3 py-2">{{ __('stock.voucher.reversed_on', ['date' => Display::date($stockEntry->reversed_on), 'reason' => $stockEntry->reversal_reason]) }}</p>
                @endif
                @if ($stockEntry->hasFlag('shortage'))
                    <p class="mt-2 text-sm text-rose-700 bg-rose-50 rounded-xl px-3 py-2">{{ __('stock.card.shortage_mark') }}</p>
                @endif
            </section>

            <section class="card !p-0 overflow-hidden">
                <h2 class="px-4 pt-4 pb-2 font-semibold">{{ __('stock.papers.lines') }}</h2>
                <ul class="divide-y divide-gray-100">
                    @foreach ($stockEntry->lines as $line)
                        <li class="px-4 py-3 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <a href="{{ route('panel.stock.card', $line->item_id) }}" class="font-medium btn-link !px-0">{{ $line->item?->name }}</a>
                                <p class="text-sm text-gray-600">
                                    {{ Display::quantity($line->qty) }} {{ app()->getLocale() === 'en' ? $line->unit?->name_en : $line->unit?->name_bn }}
                                    @if ((float) $line->factor !== 1.0) = {{ StockQty::text($line->item, $line->qty_base, $business) }} @endif
                                    · {{ $line->store?->shownName() }}@if ($line->toStore) → {{ $line->toStore->shownName() }}@endif
                                </p>
                                @if ($line->counted_qty_base !== null)
                                    <p class="text-xs text-indigo-800">{{ __('stock.movement.count_preview', ['book' => StockQty::text($line->item, $line->book_qty_base, $business), 'counted' => StockQty::text($line->item, $line->counted_qty_base, $business), 'difference' => StockQty::text($line->item, Num::format(Num::parse((string) $line->counted_qty_base, 3) - Num::parse((string) $line->book_qty_base, 3), 3), $business)]) }}</p>
                                @endif
                            </div>
                            <div class="text-right shrink-0">
                                <p class="font-semibold">{{ Display::money(Num::taka($line->amount_paisa)) }}</p>
                                @if ($line->rate !== null)<p class="text-xs text-gray-500">{{ Display::money($line->rate) }}/{{ app()->getLocale() === 'en' ? $line->unit?->symbol_en : $line->unit?->symbol_bn }}</p>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="card !p-0 overflow-hidden">
                <h2 class="px-4 pt-4 pb-2 font-semibold">{{ __('stock.title') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($movements as $m)
                        <li class="px-4 py-2 flex items-center justify-between gap-3">
                            <span class="min-w-0 truncate">{{ __('stock.types.'.$m->movement_type) }} · {{ $m->item?->name }} · {{ $m->store?->shownName() }}</span>
                            <span @class(['shrink-0 font-medium', 'text-emerald-700' => (float) $m->qty_base > 0, 'text-rose-700' => (float) $m->qty_base < 0])>{{ (float) $m->qty_base > 0 ? '+' : '−' }}{{ StockQty::text($m->item, ltrim((string) $m->qty_base, '-'), $business) }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>

        <aside class="space-y-4">
            <section class="card text-sm">
                <h2 class="font-semibold mb-2">{{ __('stock.papers.ledger') }}</h2>
                @if (! $journal)
                    <p class="text-gray-500">{{ __('stock.papers.no_ledger') }}</p>
                @else
                    <ul class="space-y-1">
                        @foreach ($journal->lines as $l)
                            <li class="flex justify-between gap-2">
                                <span class="truncate">{{ $l->account?->code }} {{ $l->account?->label() }}</span>
                                <span class="shrink-0">{{ $l->debit > 0 ? Display::money(Num::taka((int) $l->debit)).' Dr' : Display::money(Num::taka((int) $l->credit)).' Cr' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if (! $stockEntry->isReversed())
                @allowed('core.inventory.stock.reverse')
                <form method="POST" action="{{ route('panel.stock.paper_reverse', $stockEntry) }}" class="card space-y-3" onsubmit="return confirm(@js(__('stock.voucher.reverse_confirm', ['number' => $stockEntry->number])))">
                    @csrf
                    <x-form.textarea name="reason" :label="__('stock.voucher.reverse_reason')" :value="old('reason')" maxlength="250" required />
                    <button type="submit" class="btn-secondary w-full justify-center text-rose-700">{{ __('stock.voucher.reverse') }}</button>
                </form>
                @endallowed
            @endif
        </aside>
    </div>
</x-layouts.panel>
