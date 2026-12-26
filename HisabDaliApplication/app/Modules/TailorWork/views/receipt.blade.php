{{-- M62.03 The receipt of a delivery: what went, what it came to, what is left. No measurements, no mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $bill, $order, $money. Added by hand (batch 37). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __($key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.tailor_deliveries.receipt', ['tailorBill' => $bill, 'paper' => $paper === 'a5' ? 'thermal80' : 'a5']) }}">{{ __('tailor_orders.memo.papers.'.($paper === 'a5' ? 'thermal80' : 'a5')) }}</a> <a class="alt" href="{{ route('panel.tailor_orders.show', $order) }}">{{ __('tailor_orders.one', ['n' => $order->number()]) }}</a>@endsection
@section('stamp')@unless ($bill->stands())<div class="stamp">{{ $t('tailor_orders.show.gone') }}</div>@endunless @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('tailor_orders.memo.customer') }}: {{ $order->name() }} · {{ $t('tailor_orders.one', ['n' => $n($order->serial)]) }}</p>
    <table><tbody>@foreach ($bill->given as $piece)<tr><td>{{ $n($piece->tag) }} · {{ $piece->line->label($l) }}</td><td class="num">{{ $cash($piece->line->price_paisa) }}</td></tr>@endforeach</tbody></table>
    <table>@if ($bill->urgent_paisa > 0)<tr><td>{{ $t('tailor_orders.fields.urgent_sum') }}</td><td class="num">{{ $cash($bill->urgent_paisa) }}</td></tr>@endif
        @if ($bill->discount_paisa > 0)<tr><td>{{ $t('tailor_orders.figures.discount') }}</td><td class="num">- {{ $cash($bill->discount_paisa) }}</td></tr>@endif
        <tr class="big"><td>{{ $t('tailor_work.receipt.now') }}</td><td class="num">{{ $cash((int) ($bill->voucher?->total_paisa ?? 0)) }}</td></tr></table>
    <table class="totals"><tr><td>{{ $t('tailor_work.receipt.whole') }}</td><td class="num">{{ $cash($money['total']) }}</td></tr><tr><td>{{ $t('tailor_orders.figures.paid') }}</td><td class="num">{{ $cash($money['paid']) }}</td></tr><tr class="big"><td>{{ $t('tailor_orders.figures.due') }}</td><td class="num">{{ $cash($money['due']) }}</td></tr></table>
@endsection
