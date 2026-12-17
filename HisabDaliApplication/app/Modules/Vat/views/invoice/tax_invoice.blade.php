{{--
    M13.18 Tax invoice (Mushak 6.3 style) for one sale, printed on package
    C's sheet (doc type "tax_invoice"). The field list is to be confirmed
    with a VAT consultant. Text is in the layout's language. Written by
    hand.
--}}
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $t = fn (string $key, array $r = []) => __('vat.invoice.'.$key, $r, $lang);
    $m = fn (int $p) => PrintLayout::money($layout, $p);
    $pct = fn (string $p) => PrintLayout::num($layout, rtrim(rtrim($p, '0'), '.')).'%';
    $title = $t('title');
    $docNumber = (string) $sale->number;
    $docDate = $issuedAt ? $issuedAt->format('d/m/Y') : PrintLayout::date($layout, $sale->voucher_date);
@endphp
@extends('print_templates::layouts.sheet')

@section('head')
    <style>
        .form-code { text-align: right; font-size: .85em; }
        .parties { display: flex; gap: 12px; margin: 6px 0; }
        .parties > div { flex: 1; border: 1px solid #999; padding: 4px 6px; }
        .parties h3 { margin: 0 0 2px; font-size: .95em; }
        .parties p { margin: 1px 0; }
        table.grid th, table.grid td { font-size: .86em; }
        .signer { margin-top: 36px; text-align: right; }
        .signer div { display: inline-block; min-width: 55mm; text-align: center; border-top: 1px solid #111; padding-top: 3px; }
    </style>
@endsection

@section('stamp')
    @if ($sale->isReversed())<div class="stamp">{{ $t('reversed') }}</div>@endif
@endsection

@section('body')
    <p class="form-code">{{ $form }}</p>

    <div class="parties">
        <div>
            <h3>{{ $t('seller') }}</h3>
            <p>{{ $layout['business_name'] }}</p>
            @if ($layout['address'] !== '')<p>{{ $layout['address'] }}</p>@endif
            <p>{{ $t('bin') }}: {{ $layout['bin'] !== '' ? PrintLayout::num($layout, $layout['bin']) : '—' }}</p>
        </div>
        <div>
            <h3>{{ $t('buyer') }}</h3>
            <p>{{ $buyer['name'] ?? $t('cash_buyer') }}</p>
            @if ($buyer['address'] !== '')<p>{{ $buyer['address'] }}</p>@endif
            <p>{{ $t('bin') }}: {{ $buyer['bin'] ? PrintLayout::num($layout, $buyer['bin']) : '—' }}</p>
        </div>
    </div>

    <p>{{ $t('invoice_number') }}: {{ PrintLayout::num($layout, $docNumber) }} · {{ $t('issued_at') }}: {{ $issuedAt ? PrintLayout::num($layout, $issuedAt->format('d/m/Y h:i A')) : $docDate }}</p>

    <table class="grid">
        <thead>
            <tr>
                <th>{{ $t('col.no') }}</th>
                <th>{{ $t('col.description') }}</th>
                <th>{{ $t('col.unit') }}</th>
                <th class="num">{{ $t('col.qty') }}</th>
                <th class="num">{{ $t('col.unit_price') }}</th>
                <th class="num">{{ $t('col.value') }}</th>
                @if ($showSd)
                    <th class="num">{{ $t('col.sd_rate') }}</th>
                    <th class="num">{{ $t('col.sd_amount') }}</th>
                @endif
                <th class="num">{{ $t('col.vat_rate') }}</th>
                <th class="num">{{ $t('col.vat_amount') }}</th>
                <th class="num">{{ $t('col.total') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ PrintLayout::num($layout, $row['no']) }}</td>
                    <td>{{ $row['description'] }}</td>
                    <td>{{ $row['unit'] }}</td>
                    <td class="num">{{ PrintLayout::num($layout, rtrim(rtrim((string) $row['qty'], '0'), '.')) }}</td>
                    <td class="num">{{ $m($row['unit_price']) }}</td>
                    <td class="num">{{ $m($row['value']) }}</td>
                    @if ($showSd)
                        <td class="num">—</td>
                        <td class="num">—</td>
                    @endif
                    <td class="num">{{ in_array($row['kind'], ['exempt', 'zero', 'none'], true) ? $t('kind.'.$row['kind']) : $pct($row['percent']) }}</td>
                    <td class="num">{{ $m($row['vat']) }}</td>
                    <td class="num">{{ $m($row['total']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="totals big">
                <td colspan="5">{{ $t('totals') }}</td>
                <td class="num">{{ $m($totals['value']) }}</td>
                @if ($showSd)
                    <td class="num"></td>
                    <td class="num">—</td>
                @endif
                <td class="num"></td>
                <td class="num">{{ $m($totals['vat']) }}</td>
                <td class="num">{{ $m($totals['total']) }}</td>
            </tr>
        </tfoot>
    </table>

    @if ($sale->discount_paisa > 0)
        <p class="muted">{{ $t('discount_note', ['amount' => $m((int) $sale->discount_paisa)]) }}</p>
    @endif

    <div class="signer">
        <div>
            {{ $t('signer') }}
            @if ($signer['name'])<br>{{ $signer['name'] }}@endif
            @if ($signer['title'])<br>{{ $signer['title'] }}@endif
        </div>
    </div>

    <p class="muted" style="margin-top:10px;font-size:.8em">{{ $t('to_confirm') }}</p>
@endsection
