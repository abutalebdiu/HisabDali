{{--
    M12.09 Delivery challan print page, in the M12.08 layout (contract 1:
    print_templates::layouts.sheet, doc type "challan"; a stand-in layout is
    used while that module is missing). Goods and quantities only, never
    prices; receiver, address, vehicle; signature lines for the receiver
    and the sender. Text in the layout's language. Written by hand.
--}}
@extends(\App\Modules\Quotations\Support\Bridges::hasPrintLayout() ? 'print_templates::layouts.sheet' : 'quotations::print.sheet')

@php
    use App\Modules\Quotations\Support\Bridges;
    $L = fn (string $key, array $values = []) => __('challans.print.'.$key, $values, $lang);
@endphp

@section('body')
    <table style="border: 0; margin-bottom: 6px;">
        <tr>
            <td style="border: 0; width: 60%;">
                <strong>{{ $L('to') }}:</strong> {{ $challan->delivered_to_name }}
                @if ($challan->delivered_to_mobile)<br>{{ Bridges::num($layout, $challan->delivered_to_mobile) }}@endif
                @if ($challan->delivered_to_address)<br>{{ $challan->delivered_to_address }}@endif
                @if ($challan->party && $challan->party->name !== $challan->delivered_to_name)<br>{{ $L('customer') }}: {{ $challan->party->name }}@endif
            </td>
            <td style="border: 0;" class="num">
                {{ __('challans.source_types.'.$challan->source_type, [], $lang) }}: {{ Bridges::num($layout, $challan->sourceNumber()) }}
                @if ($challan->vehicle_note)<br>{{ $L('vehicle') }}: {{ $challan->vehicle_note }}@endif
            </td>
        </tr>
    </table>

    @if ($challan->status === 'cancelled')
        <p style="margin: 0 0 4px; font-weight: 700;">{{ $L('cancelled') }}</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>{{ $L('sl') }}</th>
                <th>{{ $L('item') }}</th>
                <th class="num">{{ $L('qty') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $i => $line)
                <tr>
                    <td>{{ Bridges::num($layout, $i + 1) }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="num">{{ Bridges::qty($layout, (string) $line->qty) }} {{ $line->unitLabel($lang) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($challan->notes)
        <p style="margin-top: 8px;"><strong>{{ $L('notes') }}:</strong> {{ $challan->notes }}</p>
    @endif
    <p class="muted" style="margin-top: 6px;">{{ $L('received_ok') }}</p>

    <div class="signs">
        <div>{{ $L('receiver_sign') }}</div>
        <div>{{ $L('sender_sign') }}</div>
    </div>
@endsection
