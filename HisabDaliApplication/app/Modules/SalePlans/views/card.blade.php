{{-- M63.05 The card the customer takes home: days, sums, paid, left; no mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $plan, $money, $goods. Added by hand (batch 38). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('sale_plans.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v); $day = fn (string $d) => $n(\Carbon\CarbonImmutable::parse($d)->format('d-m-Y'));
@endphp
@section('tools')
    @foreach (['a5', 'thermal80'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.sale_plans.card', ['salePlan' => $plan, 'paper' => $p]) }}">{{ __('sale_plans.card.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.sale_plans.show', $plan) }}">{{ __('sale_plans.title') }}</a>
@endsection
@section('stamp')@if ($plan->state === 'ended')<div class="stamp">{{ $t('states.ended') }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('card.customer') }}: {{ $plan->party->name }}</p><p style="margin:2px 0">{{ $t('card.goods') }}: {{ $goods }}</p>
    <table><tr><td>{{ $t('figures.sale') }}</td><td class="num">{{ $cash((int) $plan->sale->total_paisa) }}</td></tr><tr><td>{{ $t('figures.down') }}</td><td class="num">{{ $cash((int) $plan->sale->paid_paisa + $plan->before_paisa) }}</td></tr></table>
    <table><thead><tr><th>{{ $t('card.no') }}</th><th>{{ $t('card.day') }}</th><th class="num">{{ $t('card.sum') }}</th><th class="num">{{ $t('card.left') }}</th></tr></thead>
        <tbody>@foreach ($money['rows'] as $r)<tr><td>{{ $n($r['no']) }}</td><td>{{ $day($r['due_on']) }}</td><td class="num">{{ $cash($r['amount']) }}</td><td class="num">{{ $r['left'] === 0 ? $t('row_states.paid') : $cash($r['left']) }}</td></tr>@endforeach</tbody></table>
    <table><tr><td>{{ $t('figures.paid') }}</td><td class="num">{{ $cash($money['paid']) }}</td></tr><tr class="big"><td>{{ $t('figures.open') }}</td><td class="num">{{ $cash($money['open']) }}</td></tr></table>
@endsection
