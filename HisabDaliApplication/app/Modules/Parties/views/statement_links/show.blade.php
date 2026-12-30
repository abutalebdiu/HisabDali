{{-- M10.05 The account of one party behind the link of an SMS: the days, the kind and number of the paper, the sums; no notes, no mobile number of the party. Needs what StatementLinks::open gives. Added by hand (batch 50). --}}
@extends('qr_codes::public.layout')
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $day = fn (string $d) => Display::date(\Illuminate\Support\Carbon::parse($d));
    $side = fn (int $n) => $n > 0 ? __('party_links.statement.you_owe') : ($n < 0 ? __('party_links.statement.you_get') : __('party_links.statement.settled'));
@endphp
@section('title', $business->name)
@section('body')
<p class="kind">{{ __('statement_links.account_of', ['name' => $party->name]) }}</p>
<h1>{{ $business->name }}</h1>
<p class="trail"><strong>{{ $side($net) }}@if ($net !== 0) {{ Money::show(abs($net)) }}@endif</strong><br>{{ __('statement_links.as_of', ['date' => $day($to)]) }}</p>
<dl>
    <div class="fact"><dt>{{ __('statement_links.before', ['date' => $day($rows === [] ? $from : $rows[0]['date'])]) }}</dt><dd>{{ $side($opening) }}@if ($opening !== 0) {{ Money::show(abs($opening)) }}@endif</dd></div>
    @forelse ($rows as $row)
        <div class="fact"><dt>{{ $day($row['date']) }}@if ($row['description']) · {{ $row['description'] }}@endif @if ($row['number']) · {{ $row['number'] }}@endif</dt>
            <dd>{{ __($row['debit'] > 0 ? 'statement_links.added' : 'statement_links.taken_off', ['amount' => Money::show($row['debit'] ?: $row['credit'])]) }}<p class="note">{{ $side($row['running']) }}@if ($row['running'] !== 0) {{ Money::show(abs($row['running'])) }}@endif</p></dd></div>
    @empty
        <div class="fact"><dt>{{ __('party_links.statement.empty') }}</dt></div>
    @endforelse
</dl>
@endsection
@section('end')
<p>{{ __('statement_links.wrong', ['business' => $business->name]) }}</p>
<p>{{ __('statement_links.until', ['date' => Display::date($until->copy()->timezone('Asia/Dhaka'))]) }}</p>
@endsection
