{{--
    M12.07 Make invoice from an order (or from a quotation the customer
    agrees to now): each line shows what is left; the quantity starts at
    all of it (one click: pick the store and save) and may be lowered for a
    part delivery. Money received now is optional; an advance already taken
    is set against this sale by itself. VAT is worked out by the sale
    (M13.18). Written by hand.
--}}
@php
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Stock\Support\Num;
    $oldPayments = array_values((array) old('payments', []));
@endphp
<x-layouts.panel :title="__('quotations.invoice.title', ['number' => $quotation->displayNumber()])">
    <a href="{{ route('panel.quotations.show', $quotation) }}" class="btn-link !px-0">← {{ $quotation->displayNumber() }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('quotations.invoice.title', ['number' => $quotation->displayNumber()]) }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ $quotation->customerName() }}@if (! $quotation->isOrder()) · {{ __('quotations.invoice.orders_first') }}@endif</p>

    <form method="POST" action="{{ route('panel.quotations.invoice_store', $quotation) }}" class="space-y-4 max-w-4xl" novalidate>
        @csrf

        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.text type="date" name="voucher_date" :label="__('quotations.invoice.date')" :value="old('voucher_date', $today)" required max="{{ $today }}" />
            @if ($advance > 0)
                <p class="text-sm self-end">{{ __('quotations.invoice.advance_note', ['amount' => Money::show($advance)]) }}</p>
            @endif
        </section>

        {{-- Batch 39 (M64.05): the site of a quotation for a big order. --}}
        @include('build_quotes::partials.on_invoice')

        <section class="card p-0">
            <h2 class="font-semibold px-4 pt-4">{{ __('quotations.items') }}</h2>
            @error('lines')<p class="error px-4">{{ $message }}</p>@enderror
            <div class="divide-y">
                @foreach ($lines as ['line' => $line, 'left' => $left, 'stocked' => $stocked])
                    @php $id = (string) $line->id; @endphp
                    <div class="grid gap-3 sm:grid-cols-12 px-4 py-3 items-end">
                        <div class="sm:col-span-4">
                            <p class="font-medium">{{ $line->description }}</p>
                            <p class="text-xs text-gray-600">
                                {{ __('quotations.invoice.ordered', ['qty' => Display::quantity($line->qty), 'unit' => $line->unitLabel()]) }}
                                · {{ __('quotations.invoice.left', ['qty' => Display::quantity(Num::format($left, 3)), 'unit' => $line->unitLabel()]) }}
                                · {{ Money::show((int) $line->rate_paisa) }}
                            </p>
                        </div>
                        @if ($left > 0)
                            <div class="sm:col-span-3">
                                <x-form.number name="lines[{{ $id }}][qty]" :label="__('quotations.invoice.qty_now')" :value="old('lines.'.$id.'.qty', rtrim(rtrim(Num::format($left, 3), '0'), '.'))" :decimals="3" />
                            </div>
                            <div class="sm:col-span-5">
                                @if ($stocked)
                                    <x-form.select name="lines[{{ $id }}][stock_location_id]" :label="__('quotations.invoice.store')" :value="old('lines.'.$id.'.stock_location_id', $defaultStore)" :options="$stores" />
                                @else
                                    <p class="text-xs text-gray-500">{{ __('quotations.invoice.no_stock') }}</p>
                                @endif
                            </div>
                        @else
                            <p class="sm:col-span-8 text-sm text-emerald-700">{{ __('quotations.invoice.done') }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="help px-4 pb-3">{{ __('quotations.invoice.help') }}</p>
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('quotations.invoice.payments') }}</h2>
            @error('payments')<p class="error">{{ $message }}</p>@enderror
            @include('parties::partials.credit_override')
            @for ($p = 0; $p < $paymentRows; $p++)
                <div class="grid gap-3 grid-cols-2" @if ($p > 0 && empty($oldPayments[$p])) hidden data-more-payment @endif>
                    <x-form.select name="payments[{{ $p }}][account_id]" :label="$p === 0 ? __('quotations.invoice.payment_account') : null" :value="$oldPayments[$p]['account_id'] ?? ($p === 0 ? $cashAccount : '')" :options="$accounts" />
                    <x-form.number name="payments[{{ $p }}][amount]" :label="$p === 0 ? __('quotations.invoice.payment_amount') : null" :value="$oldPayments[$p]['amount'] ?? null" :decimals="2" />
                </div>
            @endfor
            @if ($paymentRows > 1)
                <button type="button" class="btn-link !px-0" onclick="const n=this.parentElement.querySelector('[data-more-payment][hidden]'); if(n){n.hidden=false;} if(!this.parentElement.querySelector('[data-more-payment][hidden]')){this.hidden=true;}">+ {{ __('quotations.invoice.another_account') }}</button>
            @endif
            <p class="help">{{ __('quotations.invoice.payments_help') }}</p>
        </section>

        <section class="card">
            <x-form.textarea name="notes" :label="__('quotations.fields.notes')" :value="old('notes')" maxlength="500" rows="2" :help="__('quotations.invoice.notes_help')" />
        </section>

        <div class="flex flex-wrap gap-2 items-center">
            <button type="submit" class="btn-primary">{{ __('quotations.invoice.save') }}</button>
            <a href="{{ route('panel.quotations.show', $quotation) }}" class="btn-link">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
