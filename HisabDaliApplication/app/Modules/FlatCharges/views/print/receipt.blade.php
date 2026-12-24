{{-- M50.02 The slip for who paid: 80 mm or A5, in the language of the papers. Needs what TakeController::slip gives. Added by hand (batch 31). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\FlatCharges\Support\Charges; use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\StaffLeaving\Support\MoneyWords;
    $lang = $layout['language']; $r = fn (string $key, array $with = []) => __('flat_charges.receipt.'.$key, $with, $lang); $total = (int) $parts->sum('paisa');
@endphp
@section('tools')@foreach (['thermal80', 'a5'] as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.flat_charges.receipt.print', [$receipt, 'paper' => $p]) }}">{{ __('flat_charges.papers.'.$p) }}</a>@endif @endforeach <a class="alt" href="{{ route('panel.flat_charges.receipt', $receipt) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('stamp')@if (! $receipt->stands())<div class="stamp">{{ $r('undone') }}</div>@endif @endsection
@section('body')
    <table>
        <tr><td>{{ $r('flat') }}</td><td class="num">{{ PrintLayout::num($layout, ($receipt->flat->block === null ? '' : $receipt->flat->block.', ').$receipt->flat->number) }}</td></tr>
        @if ($receipt->party)<tr><td>{{ $r('party') }}</td><td class="num" style="white-space:normal">{{ $receipt->party->name }}</td></tr>@endif
        @foreach ($parts as $p)<tr><td>{{ $p->kind === Charges::EXTRA && $p->words ? $p->words : __('flat_charges.kinds.'.$p->kind, [], $lang) }}@if ($p->words && $p->kind !== Charges::EXTRA && $lang === 'bn')<br><span class="muted">{{ $p->words }}</span>@endif</td><td class="num">{{ PrintLayout::money($layout, $p->paisa) }}</td></tr>@endforeach
        <tr class="totals big"><td>{{ $r('total') }}</td><td class="num">{{ PrintLayout::money($layout, $total) }}</td></tr>
        <tr><td>{{ $r('way') }}</td><td class="num" style="white-space:normal">{{ $lang === 'en' ? $receipt->account?->name_en : $receipt->account?->name_bn }}</td></tr>
        @if ($state['owed'] > 0 || $state['ahead'] > 0)<tr class="totals"><td>{{ $r($state['owed'] > 0 ? 'owed' : 'ahead') }}</td><td class="num">{{ PrintLayout::money($layout, $state['owed'] > 0 ? $state['owed'] : $state['ahead']) }}</td></tr>@endif
    </table>
    <p class="muted" style="margin-top:6px">{{ MoneyWords::of($total, $lang) }}</p>
    <p class="muted">{{ $r('by', ['name' => $receipt->writer?->name ?? '']) }}</p>
@endsection
