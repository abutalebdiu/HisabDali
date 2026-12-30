{{--
    M11.03 One purchase return: the purchase it came from, lines returned
    with value, how it was settled (off the balance owed / money back), the
    stock that went out, the ledger entry, and Reverse. Written by hand (batch 4).
--}}
@php
    use App\Support\Display;
    use App\Models\VoucherLine;
    use App\Modules\Stock\Support\Num;
    use App\Modules\Stock\Support\StockQty;

    $unitName = fn ($unit) => app()->getLocale() === 'en' ? ($unit?->name_en ?? $unit?->name_bn) : $unit?->name_bn;
    $refund = $voucher->lines->where('line_kind', VoucherLine::PAYMENT);
@endphp
<x-layouts.panel :title="$voucher->number">
    <a href="{{ route('panel.purchases.returns') }}" class="btn-link !px-0">← {{ __('purchase_returns.title') }}</a>

    <div class="grid gap-4 lg:grid-cols-3 mt-2">
        <div class="lg:col-span-2 space-y-4">
            <section class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('purchase_returns.singular') }} · {{ $voucher->party?->name ?? __('purchases.cash_purchase') }}</h1>
                        <p class="text-sm text-gray-600">{{ $voucher->number }} · {{ Display::date($voucher->voucher_date) }}@if ($voucher->creator) · {{ $voucher->creator->name }}@endif</p>
                        @if ($voucher->ref)
                            <p class="text-sm">{{ __('purchase_returns.from_purchase') }}: <a href="{{ route('panel.purchases.show', $voucher->ref) }}" class="btn-link !px-0">{{ $voucher->ref->number }}</a></p>
                        @endif
                    </div>
                    <div class="text-right">
                        <p class="text-xl font-semibold">{{ Display::money(Num::taka($voucher->total_paisa)) }}</p>
                        <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-700' => $voucher->isPosted(), 'bg-gray-200 text-gray-700' => $voucher->isReversed()])>{{ __('purchases.options.status.'.$voucher->status) }}</span>
                    </div>
                </div>
                @if ($voucher->notes)<p class="mt-2 text-sm"><span class="text-gray-500">{{ __('purchase_returns.fields.reason') }}:</span> {{ $voucher->notes }}</p>@endif
                <dl class="grid grid-cols-2 gap-2 mt-3 text-sm">
                    <div><dt class="text-gray-500">{{ __('purchase_returns.fields.settle_due') }}</dt><dd class="font-medium">{{ Display::money(Num::taka($voucher->total_paisa - $voucher->paid_paisa)) }}</dd></div>
                    {{-- M13.18 (batch 9, added by hand): input VAT taken back with the goods. --}}
                    @php $vat = \App\Modules\Vat\Support\VatLines::summary($voucher, $voucher->lines); @endphp
                    @if ($vat['vat'] > 0)
                        <div><dt class="text-gray-500">{{ __($vat['inclusive'] ? 'vat.input_vat_inside' : 'vat.input_vat') }}</dt><dd class="font-medium">{{ Display::money(Num::taka($vat['vat'])) }}</dd></div>
                    @endif
                    <div><dt class="text-gray-500">{{ __('purchase_returns.money_back') }}</dt><dd class="font-medium">{{ Display::money(Num::taka($voucher->paid_paisa)) }}@foreach ($refund as $r) · {{ $r->account?->label() }}@endforeach</dd></div>
                </dl>
                @if ($voucher->isReversed())
                    <p class="mt-2 text-sm text-gray-700 bg-gray-50 rounded-xl px-3 py-2">{{ __('purchases.reversed_on', ['date' => Display::day($voucher->reversed_at), 'reason' => $voucher->reversal_reason]) }}</p>
                @endif
            </section>

            <section class="card !p-0 overflow-hidden">
                <h2 class="px-4 pt-4 pb-2 font-semibold">{{ __('purchase_returns.lines') }}</h2>
                <ul class="divide-y divide-gray-100">
                    @php $serials = \App\Modules\Serials\Support\LineNumbers::of($voucher); @endphp
                    @foreach ($voucher->lines->where('line_kind', VoucherLine::ITEM) as $line)
                        <li class="px-4 py-3 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $line->item?->name }}</p>
                                @include('serials::partials.under', ['numbers' => $serials, 'lineId' => $line->id]) {{-- batch 38 (M63.01) --}}
                                <p class="text-sm text-gray-600">{{ Display::quantity($line->qty) }} {{ $unitName($line->unit) }} · {{ $line->store?->shownName() }}</p>
                            </div>
                            <p class="font-semibold shrink-0">{{ Display::money(Num::taka((int) $line->amount_paisa)) }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>

            @if ($movements->isNotEmpty())
                <section class="card !p-0 overflow-hidden">
                    <h2 class="px-4 pt-4 pb-2 font-semibold">{{ __('purchase_returns.stock_out') }}</h2>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($movements as $m)
                            <li class="px-4 py-2 flex items-center justify-between gap-3">
                                <span class="min-w-0 truncate">{{ __('stock.types.'.$m->movement_type) }} · {{ $m->item?->name }} · {{ $m->store?->shownName() }}</span>
                                <span @class(['shrink-0 font-medium', 'text-emerald-700' => (float) $m->qty_base > 0, 'text-rose-700' => (float) $m->qty_base < 0])>{{ (float) $m->qty_base > 0 ? '+' : '−' }}{{ StockQty::text($m->item, ltrim((string) $m->qty_base, '-'), \App\Support\Access\CurrentBusiness::get()) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            @include('purchases::partials.ledger', ['journal' => $journal])
            @if ($voucher->isPosted())
                @allowed('core.purchase.return.reverse')
                @include('purchases::partials.reverse', ['action' => route('panel.purchases.return_reverse', $voucher), 'confirm' => __('purchase_returns.messages.reverse_confirm', ['number' => $voucher->number])])
                @endallowed
            @endif
        </aside>
    </div>
</x-layouts.panel>
