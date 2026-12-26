{{-- M62.04 The slip of a reckoning for the tailor, on the business's own print sheet; no name of a customer. Needs what TailorWageReckonController::slip gives. Added by hand (batch 38). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('tailor_wages.slip.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v);
@endphp
@section('tools')
    @foreach (['a5', 'thermal80'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.tailor_wages.slip', ['run' => $run, 'paper' => $p]) }}">{{ __('tailor_orders.memo.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.tailor_wages.run', $run) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('stamp')@unless ($run->stands())<div class="stamp">{{ __('tailor_wages.undone', [], $l) }}</div>@endunless @endsection
@section('body')
    <p style="margin:2px 0"><strong>{{ $run->party->name }}</strong></p><p style="margin:2px 0">{{ $t('days') }}: {{ $n($run->from_on->format('d-m-Y')) }} – {{ $n($run->to_on->format('d-m-Y')) }}</p>
    <table><tbody>@foreach ($rows as $r)<tr><td>{{ $r['what'] }}@if ($r['n'] > 0) × {{ $n($r['n']) }}@endif</td><td class="num">{{ $cash($r['paisa']) }}</td></tr>@endforeach</tbody></table>
    <table>
        <tr class="big"><td>{{ $t('total') }}</td><td class="num">{{ $cash($run->total_paisa) }}</td></tr>
        @if ($run->stands())@if ($sums['before'] !== 0)<tr><td>{{ $t($sums['before'] > 0 ? 'before' : 'ahead') }}</td><td class="num">{{ $cash(abs($sums['before'])) }}</td></tr>@endif
        <tr><td>{{ $t('paid') }}</td><td class="num">{{ $cash($sums['paid']) }}</td></tr>
        <tr class="big"><td>{{ $t($sums['left'] < 0 ? 'left_ahead' : 'left') }}</td><td class="num">{{ $cash(abs($sums['left'])) }}</td></tr>@endif
    </table>
    <div class="signatures"><div>{{ $t('got') }}</div><div>{{ $t('gave') }}</div></div>
@endsection
