{{-- M50.04 The reserve fund on paper, A4, for the board. Needs what ReserveFundController gives. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('funds.reserve.'.$k, $v); @endphp
@section('tools')<a class="alt" href="{{ route('panel.funds.reserve', ['fund' => $fund->getKey()]) }}">{{ $fund->name }}</a>@endsection
@section('body')
    <p style="margin:4px 0">{{ $w('as_of', ['date' => Display::date(now('Asia/Dhaka'))]) }}</p>
    <p style="margin:4px 0"><strong>{{ $w('holds') }}: {{ Money::signed($has) }}</strong></p>
    @if ($fund->target_paisa)<p style="margin:4px 0">{{ __('funds.target', ['target' => Money::show($fund->target_paisa), 'got' => Money::show($got), 'percent' => Display::number(min(100, intdiv($got * 100, $fund->target_paisa)))]) }}</p>@endif
    @include('funds::partials.reserve_tables', ['table' => 'grid', 'open' => false])
@endsection
