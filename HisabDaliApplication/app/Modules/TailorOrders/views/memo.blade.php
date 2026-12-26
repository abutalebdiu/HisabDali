{{-- M62.02 The memo of an order for the customer: clothes, charge, paid, left, days; no measurements, no mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $order, $money, $terms. Added by hand (batch 37). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('tailor_orders.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v); $day = fn ($d) => $n($d->format('d-m-Y'));
@endphp
@section('tools')
    @foreach (['a5', 'thermal80'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.tailor_orders.memo', ['tailorOrder' => $order, 'paper' => $p]) }}">{{ __('tailor_orders.memo.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.tailor_orders.show', $order) }}">{{ __('tailor_orders.one', ['n' => $order->number()]) }}</a>
@endsection
@section('stamp')@if ($order->state === 'cancelled')<div class="stamp">{{ $t('states.cancelled') }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('memo.customer') }}: {{ $order->name() }}</p>
    <p style="margin:2px 0;font-weight:700">{{ $t('fields.due_on') }}: {{ $day($order->due_on) }}@if ($order->trial_on) · {{ $t('fields.trial_on') }}: {{ $day($order->trial_on) }}@endif</p>
    <table><tbody>@foreach ($order->lines as $line)<tr><td>{{ $line->label($l) }} × {{ $n($line->pieces) }}<div class="muted">{{ $order->pieces->where('line_id', $line->id)->map(fn ($p) => $n($p->tag))->implode(', ') }}@if ($line->model) · {{ $line->model }}@endif @if ($line->cloth_words) · {{ $line->cloth_words }}@endif</div></td><td class="num">{{ $cash($line->amountPaisa()) }}</td></tr>@endforeach</tbody></table>
    <table>
        @if ($order->urgent_paisa > 0)<tr><td>{{ $t('fields.urgent_sum') }}</td><td class="num">{{ $cash($order->urgent_paisa) }}</td></tr>@endif
        @if ($order->discount_paisa > 0)<tr><td>{{ $t('figures.discount') }}</td><td class="num">- {{ $cash($order->discount_paisa) }}</td></tr>@endif
        @if ($money['cloth'] > 0)<tr><td>{{ $t('figures.cloth') }}</td><td class="num">{{ $cash($money['cloth']) }}</td></tr>@endif
        <tr class="big"><td>{{ $t('figures.total') }}</td><td class="num">{{ $cash($money['total']) }}</td></tr>
        <tr><td>{{ $t('figures.paid') }}</td><td class="num">{{ $cash($money['paid']) }}</td></tr>
        <tr class="big"><td>{{ $t('figures.due') }}</td><td class="num">{{ $cash($money['due']) }}</td></tr>
    </table>
    @if ($terms !== '')<p style="white-space:pre-line">{{ $terms }}</p>@endif
@endsection
