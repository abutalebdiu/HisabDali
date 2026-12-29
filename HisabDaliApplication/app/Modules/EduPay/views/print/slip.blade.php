{{-- M74.04 What a teacher earned in a month, on the centre's own print sheet, and its words to copy. Needs what EduPaySlipController::show gives. Added by hand (batch 44). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\EduPay\Support\Reckon;
    use App\Modules\EduPay\Support\Slips;
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $s = fn (string $key, array $with = []) => __('edu_pay.slip.'.$key, $with, $lang);
@endphp

@section('head')<style>.copy { margin: 12px auto; max-width: 148mm; } .copy textarea { width: 100%; min-height: 110px; font: inherit; padding: 8px; } @media print { .copy { display: none; } }</style>@endsection

@section('tools')<a class="alt" href="{{ route('panel.coaching_pay.teacher', $slip->teacher_id) }}">{{ __('ui.back_to_list') }}</a>@endsection

@unless ($slip->stands())@section('stamp')<div class="stamp">{{ $s('undone') }}</div>@endsection @endunless

@section('body')
    <p><strong>{{ $slip->teacher->name() }}</strong>, {{ Reckon::name($slip->month, $lang) }}</p>
    <table class="grid"><thead><tr>@foreach (['batch', 'many', 'rate', 'sum'] as $c)<th>{{ $s($c) }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($lines as $l)<tr><td>{{ $l['name'] }}</td><td>{{ $l['many'] }}</td><td class="num">{{ PrintLayout::money($layout, $l['rate']) }}</td><td class="num">{{ PrintLayout::money($layout, $l['sum']) }}</td></tr>@endforeach
            @if ($slip->more_paisa > 0)<tr><td colspan="3">{{ $s('plus') }}: {{ Slips::why('more', $slip->more_why, $lang) }}</td><td class="num">{{ PrintLayout::money($layout, $slip->more_paisa) }}</td></tr>@endif
            @if ($slip->less_paisa > 0)<tr><td colspan="3">{{ $s('minus') }}: {{ Slips::why('less', $slip->less_why, $lang) }}</td><td class="num">{{ PrintLayout::money($layout, $slip->less_paisa) }}</td></tr>@endif
        </tbody>
        <tfoot><tr><th colspan="3">{{ $s('total') }}</th><th class="num">{{ PrintLayout::money($layout, $slip->total_paisa) }}</th></tr></tfoot></table>
    <p class="muted">{{ $s('only_earned') }}</p>
    @if ($slip->stands())<div class="copy"><label for="slip_text">{{ __('edu_pay.slip.copy') }}</label><textarea id="slip_text" readonly onclick="this.select()">{{ $text }}</textarea></div>@endif
@endsection
