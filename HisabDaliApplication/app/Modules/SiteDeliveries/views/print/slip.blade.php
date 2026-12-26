{{-- M64.03 The slip of a delivery to a site, in the layout of the challan: site, place, who receives, goods, vehicle, driver. Never a price; the mobile only when it was asked for by whoever may see it. Needs $d, $lines, $layout, $lang, $mobile. Written by hand (batch 38). --}}
@extends(\App\Modules\Quotations\Support\Bridges::hasPrintLayout() ? 'print_templates::layouts.sheet' : 'quotations::print.sheet')

@php
    use App\Modules\Quotations\Support\Bridges;
    $L = fn (string $key) => __('site_deliveries.slip.'.$key, [], $lang);
    $rows = array_filter([$L('site') => $d->site->name, $L('place') => $d->site->place, $L('customer') => $d->site->party?->name, $L('mobile') => $mobile ? Bridges::num($layout, $mobile) : null, $L('receiver') => $d->challan->delivered_to_name, $L('vehicle') => $d->vehicleLabel(), $L('driver') => $d->driverLabel(), $L('sale') => Bridges::num($layout, (string) $d->sale->number), $L('note') => $d->note]);
@endphp

@section('body')
    <table style="border: 0; margin-bottom: 6px;">@foreach ($rows as $k => $v)<tr><td style="border: 0; width: 28%;"><strong>{{ $k }}</strong></td><td style="border: 0;">{{ $v }}</td></tr>@endforeach</table>
    @if ($d->state === 'cancelled')<p style="margin: 0 0 4px; font-weight: 700;">{{ $L('cancelled') }}</p>@endif
    <table>
        <thead><tr><th>{{ $L('item') }}</th><th class="num">{{ $L('qty') }}</th></tr></thead>
        <tbody>@foreach ($lines as $l)<tr><td>{{ $l['name'] }}</td><td class="num">{{ $l['qty'] }} {{ $l['beside'] }}</td></tr>@endforeach</tbody>
    </table>
    <p class="muted" style="margin-top: 6px;">{{ $L('got') }}</p>
    <div class="signs"><div>{{ $L('receiver_sign') }}</div><div>{{ $L('sender_sign') }}</div></div>
@endsection
