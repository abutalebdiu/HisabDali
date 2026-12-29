{{-- M72.04 The paper of the driver, in the layout of the challan: truck, driver, place, classes and numbers. Never a price, never a mobile. Needs $sale, $lines, $layout, $lang. Added by hand (batch 43). --}}
@extends(\App\Modules\Quotations\Support\Bridges::hasPrintLayout() ? 'print_templates::layouts.sheet' : 'quotations::print.sheet')

@php
    use App\Modules\Quotations\Support\Bridges;
    $L = fn (string $key) => __('brick_sales.slip.'.$key, [], $lang);
    $rows = array_filter([$L('buyer') => $sale->voucher->party?->name, $L('place') => $sale->place, $L('truck') => $sale->truck, $L('driver') => $sale->driver]);
@endphp

@section('body')
    <table style="border: 0; margin-bottom: 6px;">@foreach ($rows as $k => $v)<tr><td style="border: 0; width: 28%;"><strong>{{ $k }}</strong></td><td style="border: 0;">{{ $v }}</td></tr>@endforeach</table>
    @unless ($sale->voucher->isPosted())<p style="margin: 0 0 4px; font-weight: 700;">{{ $L('cancelled') }}</p>@endunless
    <table>
        <thead><tr><th>{{ $L('class') }}</th><th class="num">{{ $L('qty') }}</th></tr></thead>
        <tbody>@foreach ($lines as $l)<tr><td>{{ $l['name'] }}</td><td class="num">{{ Bridges::qty($layout, $l['pieces']) }}</td></tr>@endforeach</tbody>
        <tfoot><tr><td><strong>{{ $L('all') }}</strong></td><td class="num"><strong>{{ Bridges::qty($layout, array_sum(array_column($lines, 'pieces'))) }}</strong></td></tr></tfoot>
    </table>
    <p class="muted" style="margin-top: 6px;">{{ $L('got') }}</p>
    <div class="signs"><div>{{ $L('buyer_sign') }}</div><div>{{ $L('driver_sign') }}</div><div>{{ $L('kiln_sign') }}</div></div>
@endsection
