{{-- M55.03 A bill on paper: a roll, A5 or A4. Needs what RentBillController::paper gives. Added by hand (batch 34). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\MessMoney\Support\Months; use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\RentBills\Support\RentBills;
    $lang = $layout['language']; $r = fn (string $k, array $v = []) => __('rent_bills.print.'.$k, $v, $lang); $m = fn (int $p) => PrintLayout::money($layout, $p); $t = $bill->tenancy; $pay = $bill->paisa() - $paid + $earlier; $num = fn ($v) => PrintLayout::num($layout, str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v);
    $month = __('mess.months.'.(int) substr($bill->month, 5, 2), [], $lang).' '.$num(substr($bill->month, 0, 4));
@endphp
@section('tools')@foreach (['thermal80', 'a5', 'a4'] as $size)@if ($size !== $paper)<a class="alt" href="{{ route('panel.rent_bills.print', [$bill, 'paper' => $size]) }}">{{ __('rent_bills.papers.'.$size) }}</a>@endif @endforeach <a class="alt" href="{{ route('panel.rent_bills.show', $bill) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if (! $bill->isLive())<div class="stamp">{{ __('rent_bills.state.undone', [], $lang) }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $r('to') }}</td><td class="num" style="white-space:normal"><strong>{{ $t->party?->name }}</strong></td></tr>
        <tr><td>{{ $r('unit') }}</td><td class="num" style="white-space:normal">{{ PrintLayout::code($layout, $t->unit->house?->name).', '.\App\Modules\Properties\Models\RentUnit::written((string) $t->unit->number, fn (string $n) => PrintLayout::num($layout, $n)) }}</td></tr>
        <tr><td>{{ $r('month') }}</td><td class="num">{{ $month }}</td></tr>
        @foreach ($content['lines'] as $l)<tr><td>{{ RentBills::called($l, $lang) }}@if (isset($l['units'], $l['price']))<br><span class="muted">@if (isset($l['was'])){{ __('rent_bills.form.stood', ['was' => $num($l['was']), 'is' => $num($l['is'])], $lang) }}; @endif{{ __('rent_bills.form.reading_line', ['units' => $num($l['units']), 'price' => $num($l['price'])], $lang) }}</span>@elseif (isset($l['days']) && $l['days'] < $l['of'])<br><span class="muted">{{ $num($l['days']) }}/{{ $num($l['of']) }}</span>@endif</td><td class="num">{{ $m((int) $l['paisa']) }}</td></tr>@endforeach
        <tr class="totals big"><td>{{ $r('total') }}</td><td class="num">{{ $m($bill->paisa()) }}</td></tr>
        @if ($content['less'] > 0)<tr><td>{{ $r('less') }}</td><td class="num">{{ $m($content['less']) }}</td></tr>@endif
        @if ($paid > 0)<tr><td>{{ $r('paid') }}</td><td class="num">- {{ $m($paid) }}</td></tr>@endif
        @if ($earlier > 0)<tr><td>{{ $r('earlier') }}</td><td class="num">{{ $m($earlier) }}</td></tr>@endif
        @if ($paid > 0 || $earlier > 0)<tr class="totals big"><td>{{ $r('pay') }}</td><td class="num">{{ $m($pay) }}</td></tr>@endif
        @if ($pay > 0)<tr><td>{{ $r('due_on') }}</td><td class="num">{{ PrintLayout::date($layout, $bill->due_on) }}</td></tr>@endif
    </table>
    @if ($content['words'])<p>{{ $content['words'] }}</p>@endif
    <div class="signatures"><div></div><div>{{ $r('sign') }}</div></div>
@endsection
