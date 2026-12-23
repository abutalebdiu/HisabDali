{{-- M47.04 The slip of one payment on the business's own print sheet, and its words to copy. Needs what TeamPayController::slip gives. Added by hand (batch 29). --}}
@extends('print_templates::layouts.sheet')

@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $s = fn (string $key, array $with = []) => __('free_team.slip.'.$key, $with, $lang);
@endphp

@section('head')<style>.copy { margin: 12px auto; max-width: 148mm; } .copy textarea { width: 100%; min-height: 70px; font: inherit; padding: 8px; } @media print { .copy { display: none; } }</style>@endsection

@unless ($payment->stands())@section('stamp')<div class="stamp">{{ $s('undone') }}</div>@endsection @endunless

@section('body')
    <table>
        <tr><td>{{ $s('to') }}</td><td><strong>{{ $payment->person->name() }}</strong> ({{ $payment->person->kindLabel($lang) }})</td></tr>
        <tr><td>{{ $s('way') }}</td><td>{{ $payment->run->account?->label() }}</td></tr>
        @if ($payment->run->reference)<tr><td>{{ $s('reference') }}</td><td>{{ $payment->run->reference }}</td></tr>@endif
        @if ($payment->run->note)<tr><td>{{ $s('note') }}</td><td>{{ $payment->run->note }}</td></tr>@endif
        <tr class="big"><td>{{ $s('sum') }}</td><td>{{ PrintLayout::money($layout, $payment->amount_paisa) }}</td></tr>
    </table>
    <div class="signatures"><div>{{ $s('got') }}</div><div>{{ $s('gave') }}</div></div>
    @if ($payment->stands())<div class="copy"><label for="slip_text">{{ __('free_team.slip.copy') }}</label><textarea id="slip_text" readonly onclick="this.select()">{{ $text }}</textarea></div>@endif
@endsection
