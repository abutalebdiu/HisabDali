{{-- M66.03 The book list of a class for parents, in the print layout of the shop: goods, how many, today's prices. Needs $list, $rates, $total, $unpriced, $books, $layout, $lang. Written by hand (batch 39). --}}
@extends(\App\Modules\Quotations\Support\Bridges::hasPrintLayout() ? 'print_templates::layouts.sheet' : 'quotations::print.sheet')

@php
    use App\Modules\Quotations\Support\Bridges;
    use App\Modules\Stock\Support\Num;
    $L = fn (string $key) => __('school_orders.print.'.$key, [], $lang);
    $withPublisher = $list->lines->contains(fn ($l) => filled($books[(string) $l->item_id]->publisher ?? null));
@endphp

@section('body')
    <p style="margin: 0 0 6px;"><strong>{{ $L('school') }}:</strong> {{ $list->school->label() }} &nbsp; <strong>{{ $L('year') }}:</strong> {{ Bridges::num($layout, (string) $list->year) }}</p>
    <table class="grid">
        <thead><tr><th>{{ $L('item') }}</th>@if ($withPublisher)<th>{{ $L('publisher') }}</th>@endif<th class="num">{{ $L('qty') }}</th><th class="num">{{ $L('rate') }}</th><th class="num">{{ $L('sum') }}</th></tr></thead>
        <tbody>@foreach ($list->lines as $l) @php $rate = $rates[(string) $l->item_id] ?? null; @endphp<tr><td>{{ $l->item?->name }}</td>@if ($withPublisher)<td>{{ $books[(string) $l->item_id]->publisher ?? '' }}</td>@endif<td class="num">{{ Bridges::qty($layout, (string) $l->qty) }}</td>@if ($rate === null)<td class="num" colspan="2">{{ $L('ask') }}</td>@else<td class="num">{{ Bridges::money($layout, $rate) }}</td><td class="num">{{ Bridges::money($layout, Num::mulDiv(Num::parse((string) $l->qty, Num::QTY), $rate, 1000)) }}</td>@endif</tr>@endforeach</tbody>
        <tfoot><tr class="big"><td colspan="{{ $withPublisher ? 4 : 3 }}">{{ $L('total') }}</td><td class="num">{{ Bridges::money($layout, $total) }}</td></tr></tfoot>
    </table>
    @if ($list->note)<p style="margin-top: 6px;">{{ $list->note }}</p>@endif
    <p class="muted" style="margin-top: 6px;">{{ $L('today') }} {{ $L('choose') }}</p>
@endsection
