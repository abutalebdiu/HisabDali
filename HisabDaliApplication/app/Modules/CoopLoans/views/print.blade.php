{{-- M49.03 The account of one loan on paper, for the member to sign. Needs what CoopLoanController::print gives. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; $day = fn (string $d) => Display::date(CarbonImmutable::parse($d)); $w = fn (string $k, array $v = []) => __('coop_loans.'.$k, $v); @endphp
@section('tools')<a class="alt" href="{{ route('panel.coop_loans.show', $loan) }}">{{ $loan->numberLabel() }}</a>@endsection
@section('body')
    <table><tr><td>{{ $w('paper.member') }}</td><td>{{ $loan->party?->name }}</td></tr>@if ($number)<tr><td>{{ $w('paper.member_number') }}</td><td>{{ Display::number($number) }}</td></tr>@endif
        <tr><td>{{ $w('terms.amount') }}</td><td>{{ Money::show($terms['amount']) }}</td></tr><tr><td>{{ $w('terms.charge') }}</td><td>{{ Money::show($terms['charge']) }}</td></tr><tr><td>{{ $w('terms.total') }}</td><td><strong>{{ Money::show($terms['total']) }}</strong></td></tr>
        @if ($loan->loan)<tr><td>{{ $w('paper.given') }}</td><td>{{ Display::date($loan->loan->started_on) }}</td></tr>@endif
        @if ($loan->guarantors->isNotEmpty())<tr><td>{{ $w('paper.sureties') }}</td><td>{{ $loan->guarantors->pluck('name')->implode(', ') }}</td></tr>@endif</table>
    <p style="margin:6px 0">@if ($terms['count'] === 1){{ $w('terms.once', ['sum' => Money::show($terms['last'])]) }}@else{{ $w('terms.plan', ['freq' => $w('freq.'.$terms['freq']), 'n' => Display::number($terms['count']), 'each' => Money::show($terms['each'])]) }}@if ($terms['last'] !== $terms['each']), {{ $w('terms.last', ['sum' => Money::show($terms['last'])]) }}@endif @endif</p>
    @if ($f && ! $f['undone'])
        <table class="grid"><thead><tr><th>{{ $w('columns.no') }}</th><th>{{ $w('columns.day') }}</th><th class="num">{{ $w('columns.amount') }}</th><th class="num">{{ $w('columns.paid') }}</th><th class="num">{{ $w('columns.left') }}</th></tr></thead>
            <tbody>@foreach ($f['rows'] as $row)<tr><td>{{ Display::number($row['no']) }}</td><td>{{ $day($row['day']) }}</td><td class="num">{{ Money::show($row['amount']) }}</td><td class="num">{{ $row['paid'] > 0 ? Money::show($row['paid']) : '' }}</td><td class="num">{{ $row['left'] > 0 ? Money::show($row['left']) : '' }}</td></tr>@endforeach</tbody></table>
        <h3 style="margin:14px 0 4px">{{ $w('show.entries') }}</h3>
        <table class="grid"><thead><tr><th>{{ $w('columns.day') }}</th><th>{{ $w('columns.words') }}</th><th class="num">{{ $w('columns.out') }}</th><th class="num">{{ $w('columns.in') }}</th></tr></thead>
            <tbody>@foreach ($entries as $row)<tr><td>{{ $day($row->day) }}</td><td>{{ $row->words }}@isset($row->off) ({{ Money::show($row->off) }})@endisset</td><td class="num">{{ $row->out > 0 ? Money::show($row->out) : '' }}</td><td class="num">{{ $row->in > 0 ? Money::show($row->in) : '' }}</td></tr>@endforeach</tbody></table>
        <p style="margin-top:8px"><strong>{{ $w('show.left') }}: {{ Money::show($f['left']) }}</strong> ({{ $w('paper.today', ['day' => $docDate]) }})</p>
    @endif
    <div class="signatures" style="margin-top:70px">@foreach ((array) $w('paper.signs') as $sign)<div>{{ $sign }}</div>@endforeach</div>
@endsection
