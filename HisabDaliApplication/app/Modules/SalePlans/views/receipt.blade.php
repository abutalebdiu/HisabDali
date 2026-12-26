{{-- M63.05 The receipt of money taken for instalments, with what is open now; no mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $plan, $money, $taken. Added by hand (batch 38). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('sale_plans.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('tools')
    @foreach (['a5', 'thermal80'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.sale_plans.receipt', ['salePlan' => $plan, 'collection' => $taken['voucher'], 'paper' => $p]) }}">{{ __('sale_plans.card.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.sale_plans.show', $plan) }}">{{ __('sale_plans.title') }}</a>
@endsection
@section('stamp')@if ($taken['voucher']->status !== 'posted')<div class="stamp">{{ $t('show.gone') }}</div>@endif @endsection
@section('body')
    <p style="margin:2px 0">{{ $t('card.customer') }}: {{ $plan->party->name }}</p><p style="margin:2px 0">{{ $t('card.of', ['number' => $n((string) $plan->sale->number)]) }}</p>
    <table><tr class="big"><td>{{ $t('receipt.got') }}</td><td class="num">{{ $cash($taken['paisa']) }}</td></tr><tr><td>{{ $t('receipt.left_now') }}</td><td class="num">{{ $cash($money['open']) }}</td></tr>
        @if ($money['next'])<tr><td>{{ $t('receipt.next') }}</td><td class="num">{{ $n(\Carbon\CarbonImmutable::parse($money['next']['due_on'])->format('d-m-Y')) }}: {{ $cash($money['next']['left']) }}</td></tr>@endif</table>
@endsection
