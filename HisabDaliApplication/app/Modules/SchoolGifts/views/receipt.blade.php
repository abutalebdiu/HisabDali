{{-- M73.05 Receipt of money given to a school or madrasa: A5 or 80 mm, in the language of its papers. Needs $layout, $lang, $title, $docNumber, $docDate, $g, $v, $fund, $paper. Added by hand (batch 43). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\SchoolGifts\Support\GiftList; use App\Modules\StaffLeaving\Support\MoneyWords;
    $r = fn (string $k) => __('school_gifts.receipt.'.$k, [], $lang); $wide = 'white-space:normal';
@endphp
@section('tools')
    @foreach (GiftList::PAPERS as $p)@if ($p !== $paper)<a class="alt" href="{{ route('panel.school_gifts.receipt', [$g, 'paper' => $p]) }}">{{ __('school_gifts.papers.'.$p) }}</a>@endif @endforeach
    <a class="alt" href="{{ route('panel.school_gifts.show', $g) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('stamp')@unless ($g->counts())<div class="stamp">{{ $r('back') }}</div>@endunless @endsection
@section('body')
    <table>
        <tr><td>{{ $r('giver') }}</td><td class="num" style="{{ $wide }}">{{ GiftList::giver($g, $lang) }}</td></tr>
        <tr><td>{{ $r('kind') }}</td><td class="num" style="{{ $wide }}">{{ $g->kindLabel($lang) }}@if ($fund) ({{ $fund }})@endif</td></tr>
        <tr class="totals big"><td>{{ $r('sum') }}</td><td class="num">{{ PrintLayout::money($layout, (int) $v->total_paisa) }}</td></tr>
        <tr><td>{{ $r('in_words') }}</td><td class="num" style="{{ $wide }}">{{ MoneyWords::of((int) $v->total_paisa, $lang) }}</td></tr>
        <tr class="totals"><td>{{ $r('by') }}</td><td class="num" style="{{ $wide }}">{{ $g->creator?->name }}</td></tr>
    </table>
    <p class="center" style="margin-top:8px">{{ $r('thanks') }}</p>
@endsection
