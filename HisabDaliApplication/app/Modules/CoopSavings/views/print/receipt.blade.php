{{-- M49.02 The receipt of a member: 80 mm or A5, in the language of the society's papers. Needs what SheetController::receipt gives. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\CoopSavings\Support\Savings;
    use App\Modules\StaffLeaving\Support\MoneyWords;
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language'];
    $r = fn (string $key, array $with = []) => __('coop_savings.receipt.'.$key, $with, $lang);
    $total = (int) $rows->sum('saving_paisa') + (int) $rows->sum('fine_paisa');
@endphp
@section('tools')
    @foreach (['thermal80', 'a5'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.coop_savings.receipt', [$row, 'paper' => $p]) }}">{{ __('coop_savings.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.coop_savings.sheet', $row->sheet_id) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('stamp')@if (! $row->stands())<div class="stamp">{{ $r('undone') }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $r('member') }}</td><td class="num" style="white-space:normal">{{ $row->party?->name }}</td></tr>
        @foreach ($rows as $x)@if ($x->saving_paisa > 0)<tr><td>{{ $x->series === Savings::MAIN ? $r('saving') : ($names[$x->series] ?? $r('saving')) }}</td><td class="num">{{ PrintLayout::money($layout, $x->saving_paisa) }}</td></tr>@endif @endforeach
        @if ((int) $rows->sum('fine_paisa') > 0)<tr><td>{{ $r('fine') }}</td><td class="num">{{ PrintLayout::money($layout, (int) $rows->sum('fine_paisa')) }}</td></tr>@endif
        <tr class="totals big"><td>{{ $r('total') }}</td><td class="num">{{ PrintLayout::money($layout, $total) }}</td></tr>
        <tr><td>{{ $r('way') }}</td><td class="num" style="white-space:normal">{{ $lang === 'en' ? $row->sheet?->account?->name_en : $row->sheet?->account?->name_bn }}</td></tr>
        <tr class="totals"><td>{{ $r('balance') }}</td><td class="num">{{ PrintLayout::money($layout, $balance) }}</td></tr>
    </table>
    <p class="muted" style="margin-top:6px">{{ MoneyWords::of($total, $lang) }}</p>
    <p class="muted">{{ $r('by', ['name' => $row->sheet?->creator?->name ?? '']) }}</p>
@endsection
