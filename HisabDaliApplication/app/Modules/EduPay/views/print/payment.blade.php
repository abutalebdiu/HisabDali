{{-- M74.04 The receipt of money given to a teacher, and its words to copy. Needs what EduPayGiveController::show gives. Added by hand (batch 44). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $s = fn (string $key, array $with = []) => __('edu_pay.receipt.'.$key, $with, $lang);
@endphp

@section('head')<style>.copy { margin: 12px auto; max-width: 148mm; } .copy textarea { width: 100%; min-height: 70px; font: inherit; padding: 8px; } @media print { .copy { display: none; } }</style>@endsection

@section('tools')<a class="alt" href="{{ route('panel.coaching_pay.teacher', $payment->teacher_id) }}">{{ __('ui.back_to_list') }}</a>@endsection

@unless ($payment->stands())@section('stamp')<div class="stamp">{{ $s('undone') }}</div>@endsection @endunless

@section('body')
    <table>
        <tr><td>{{ $s('to') }}</td><td><strong>{{ $payment->teacher->name() }}</strong></td></tr>
        <tr><td>{{ $s('way') }}</td><td>{{ $payment->account?->label() }}</td></tr>
        @if ($payment->reference)<tr><td>{{ $s('reference') }}</td><td>{{ $payment->reference }}</td></tr>@endif
        <tr class="big"><td>{{ $s('sum') }}</td><td>{{ PrintLayout::money($layout, $payment->amount_paisa) }}</td></tr>
    </table>
    <div class="signatures"><div>{{ $s('got') }}</div><div>{{ $s('gave') }}</div></div>
    @if ($payment->stands())<div class="copy"><label for="slip_text">{{ __('edu_pay.slip.copy') }}</label><textarea id="slip_text" readonly onclick="this.select()">{{ $text }}</textarea></div>@endif
@endsection
