{{--
    M11.03 Return goods to the supplier, from one purchase. Each line shows
    what was bought, already returned and still returnable; the box takes
    the unit it was bought in. The value comes off what is owed (FR-M11.03-02),
    the rest comes back as money. Written by hand (batch 4).
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
    use App\Modules\Stock\Support\StockQty;

    $biz = \App\Support\Access\CurrentBusiness::get();
    $serialsHere = \App\Modules\Serials\Support\PageSale::here($purchase); // batch 38 (M63.01)
    $unitName = fn ($unit) => app()->getLocale() === 'en' ? ($unit?->name_en ?? $unit?->name_bn) : $unit?->name_bn;
@endphp
<x-layouts.panel :title="__('purchase_returns.new')">
    <a href="{{ route('panel.purchases.show', $purchase) }}" class="btn-link !px-0">← {{ $purchase->number }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('purchase_returns.new') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('purchase_returns.intro', ['number' => $purchase->number, 'party' => $purchase->party?->name ?? __('purchases.cash_purchase')]) }}</p>

    <form method="POST" action="{{ route('panel.purchases.return_store', $purchase) }}" class="space-y-4 max-w-3xl" novalidate data-return-form>
        @csrf
        @error('form')<p class="alert-error">{{ $message }}</p>@enderror
        @error('lines')<p class="alert-error">{{ $message }}</p>@enderror

        <section class="card">
            <x-form.text type="date" name="voucher_date" :label="__('purchase_returns.fields.voucher_date')" :value="old('voucher_date', now('Asia/Dhaka')->toDateString())" required min="{{ $purchase->voucher_date->toDateString() }}" max="{{ now('Asia/Dhaka')->toDateString() }}" />
        </section>

        @foreach ($rows as $row)
            @php $line = $row['line']; @endphp
            <fieldset class="card grid gap-3 grid-cols-2 sm:grid-cols-4" data-return-line data-unit-value="{{ $row['unit_value'] }}">
                <legend class="text-sm font-medium px-1">{{ $line->item?->name }}</legend>
                <p class="col-span-2 sm:col-span-4 text-sm text-gray-600">
                    {{ __('purchase_returns.bought_line', [
                        'qty' => Display::quantity($line->qty).' '.$unitName($line->unit),
                        'rate' => Display::money(data_get($line->meta, 'rate', Num::taka((int) $line->rate_paisa))),
                        'returned' => StockQty::text($line->item, Num::format($row['returned'], 3), $biz),
                        'left' => StockQty::text($line->item, Num::format($row['left'], 3), $biz),
                    ]) }}
                </p>
                @if ($row['left'] > 0)
                    @if ($lot !== null && $lotLine === (string) $line->id)<input type="hidden" name="lines[{{ $line->id }}][lot_id]" value="{{ $lot->id }}"><p class="col-span-2 sm:col-span-4 text-sm text-gray-700">{{ __('expiry_watch.this_lot', ['no' => $lot->lot_no, 'qty' => StockQty::text($line->item, $lot->qty_balance, $biz)]) }}</p>@endif {{-- batch 37 (M60.04) --}}
                    <x-form.number name="lines[{{ $line->id }}][qty]" :label="__('purchase_returns.fields.qty_in', ['unit' => $unitName($line->unit)])" :value="old('lines.'.$line->id.'.qty')" :decimals="3" :help="__('purchase_returns.max_help', ['qty' => Display::quantity($row['left_in_unit'])])" data-return-qty />
                    <x-form.select name="lines[{{ $line->id }}][store_id]" :label="__('purchase_returns.fields.store_id')" :value="old('lines.'.$line->id.'.store_id', $line->stock_location_id)" :options="$stores" />
                    <p class="col-span-2 text-sm text-right self-end">{{ __('purchase_returns.value') }}: <span data-return-value>—</span></p>
                    @include('serials::partials.choose', ['units' => $serialsHere[(string) $line->item_id] ?? null, 'lineId' => $line->id]) {{-- batch 38 (M63.01) --}}
                @else
                    <p class="col-span-2 sm:col-span-4 text-sm text-gray-500">{{ __('purchase_returns.all_returned') }}</p>
                @endif
            </fieldset>
        @endforeach

        <section class="card space-y-3">
            <p class="text-sm">{{ __('purchase_returns.total_value') }}: <span class="font-semibold" data-return-total>—</span></p>
            @if ($purchase->party_id)
                <p class="text-sm text-gray-600">{{ $owedUnseen ? __('supplier_payments.owed_unseen', ['party' => $purchase->party->name]) : ($owed > 0 ? __('purchase_returns.owed_now', ['party' => $purchase->party->name, 'amount' => Display::money(Num::taka($owed))]) : __('purchase_returns.nothing_owed', ['party' => $purchase->party->name])) }}</p>
                <x-form.number name="settle_due" :label="__('purchase_returns.fields.settle_due')" :value="old('settle_due')" :help="__('purchase_returns.help.settle_due')" />
            @endif
            <x-form.select name="refund_account_id" :label="__('purchase_returns.fields.refund_account_id')" :value="old('refund_account_id', $cashAccount)" :options="$paymentAccounts" :help="__('purchase_returns.help.refund')" />
            <x-form.textarea name="reason" :label="__('purchase_returns.fields.reason')" :value="old('reason')" required minlength="5" maxlength="200" rows="2" :placeholder="__('purchase_returns.reason_placeholder')" />
            <div class="flex gap-2">
                <button type="submit" class="btn-primary">{{ __('purchase_returns.save') }}</button>
                <a href="{{ route('panel.purchases.show', $purchase) }}" class="btn-link">{{ __('ui.cancel') }}</a>
            </div>
        </section>
    </form>

    <script>
        (() => {
            const form = document.querySelector('[data-return-form]');
            if (! form) return;
            const bn = @json(app()->getLocale() !== 'en');
            const toEn = (s) => String(s ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '');
            const money = (n) => { const t = '৳' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); return bn ? t.replace(/[0-9]/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : t; };
            const recalc = () => {
                let total = 0;
                form.querySelectorAll('[data-return-line]').forEach((line) => {
                    const q = parseFloat(toEn(line.querySelector('[data-return-qty]')?.value)) || 0;
                    const v = Math.round(q * Number(line.dataset.unitValue)) / 100;
                    total += v;
                    const out = line.querySelector('[data-return-value]');
                    if (out) out.textContent = v > 0 ? money(v) : '—';
                });
                form.querySelector('[data-return-total]').textContent = money(total);
            };
            form.addEventListener('input', recalc);
            recalc();
        })();
    </script>
</x-layouts.panel>
