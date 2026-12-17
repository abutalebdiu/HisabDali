{{--
    M12.07 Quotation / estimate / sales order print page, in the M12.08
    layout (contract 1: print_templates::layouts.sheet, doc type
    "quotation"; a stand-in layout is used while that module is missing).
    The customer, valid-until, lines with quantity, unit, rate, discount and
    amount, totals, the estimated VAT (only when there is some), advance
    taken on an order, notes and terms. Text in the layout's language.
    "PDF" is the browser's "Save as PDF". Written by hand.
--}}
@extends(\App\Modules\Quotations\Support\Bridges::hasPrintLayout() ? 'print_templates::layouts.sheet' : 'quotations::print.sheet')

@php
    use App\Modules\Quotations\Support\Bridges;
    $L = fn (string $key, array $values = []) => __('quotations.print.'.$key, $values, $lang);
    $m = fn ($paisa) => Bridges::money($layout, (int) $paisa);
    $isOrder = $quotation->isOrder();
@endphp

@section('body')
    <table style="border: 0; margin-bottom: 6px;">
        <tr>
            <td style="border: 0; width: 60%;">
                <strong>{{ $L('to') }}:</strong> {{ $quotation->customerName() }}
                @if ($quotation->customerMobile())<br>{{ Bridges::num($layout, $quotation->customerMobile()) }}@endif
                @if ($quotation->party?->village)<br>{{ $quotation->party->village }}@endif
            </td>
            <td style="border: 0;" class="num">
                @if ($isOrder)
                    {{ $L('quotation_no') }}: {{ Bridges::num($layout, $quotation->number) }}<br>
                @else
                    {{ $L('valid_until') }}: {{ Bridges::num($layout, $quotation->valid_until->format('d-m-Y')) }}
                @endif
            </td>
        </tr>
    </table>

    @if ($shared)
        <p class="muted" style="margin: 0 0 4px;">{{ $L('status') }}: {{ __('quotations.options.status.'.$quotation->status, [], $lang) }}</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>{{ $L('sl') }}</th>
                <th>{{ $L('item') }}</th>
                <th class="num">{{ $L('qty') }}</th>
                <th class="num">{{ $L('rate') }}</th>
                <th class="num">{{ $L('discount') }}</th>
                <th class="num">{{ $L('amount') }}</th>
                @if ($showVat)<th class="num">{{ $L('vat') }}</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $i => $line)
                <tr>
                    <td>{{ Bridges::num($layout, $i + 1) }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="num">{{ Bridges::qty($layout, (string) $line->qty) }} {{ $lang === 'en' ? ($line->unit?->symbol_en ?: $line->unit?->name_en) : ($line->unit?->symbol_bn ?: $line->unit?->name_bn) }}</td>
                    <td class="num">{{ $m($line->rate_paisa) }}</td>
                    <td class="num">{{ $line->allDiscountPaisa() > 0 ? $m($line->allDiscountPaisa()) : '—' }}</td>
                    <td class="num">{{ $m($line->netPaisa()) }}</td>
                    @if ($showVat)<td class="num">{{ $line->vat_paisa > 0 ? $m($line->vat_paisa) : '—' }}</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="width: 55%; margin-left: auto;">
        <tr><td>{{ $L('subtotal') }}</td><td class="num">{{ $m($quotation->subtotal_paisa) }}</td></tr>
        @if ($quotation->discount_paisa > 0)
            <tr><td>{{ $L('discount') }}</td><td class="num">{{ $m($quotation->discount_paisa) }}</td></tr>
        @endif
        <tr><td><strong>{{ $L('total') }}</strong></td><td class="num"><strong>{{ $m($quotation->total_paisa) }}</strong></td></tr>
        @if ($showVat)
            <tr><td>{{ $L('vat_estimate') }}</td><td class="num">{{ $m($quotation->vat_paisa) }}</td></tr>
            <tr><td><strong>{{ $L('grand') }}</strong></td><td class="num"><strong>{{ $m($quotation->grandPaisa()) }}</strong></td></tr>
        @endif
        @if ($advance > 0)
            <tr><td>{{ $L('advance') }}</td><td class="num">{{ $m($advance) }}</td></tr>
        @endif
    </table>

    @if ($showVat)
        <p class="muted">{{ $L('vat_note') }}</p>
    @endif
    @if ($quotation->notes)
        <p><strong>{{ $L('notes') }}:</strong> {{ $quotation->notes }}</p>
    @endif
    @if ($quotation->terms)
        <p style="white-space: pre-line;"><strong>{{ $L('terms') }}:</strong><br>{{ $quotation->terms }}</p>
    @endif
@endsection
