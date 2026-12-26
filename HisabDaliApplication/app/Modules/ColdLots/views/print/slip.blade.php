{{-- M61.02 The slip of a lot: on an A4 one copy for the farmer and one for the storage, on an A5 the farmer's only. No mobile and no address of the farmer. Needs $layout, $title, $docNumber, $docDate, $lot, $paper, $rent, $copies. Added by hand (batch 37). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $lang = $layout['language']; $s = fn (string $key, array $with = []) => __('cold_lots.slip.'.$key, $with, $lang); $n = fn ($v) => PrintLayout::num($layout, $v);
    $kilos = $lot->kilos === null ? null : rtrim(rtrim((string) $lot->kilos, '0'), '.');
@endphp
@section('head')
    <style>.copy + .copy { margin-top: 18mm; border-top: 1px dashed #777; padding-top: 8mm; } .copy .who { text-align: right; font-weight: 600; } .copy .again { font-weight: 700; } .copy .sign { display: flex; justify-content: space-between; gap: 16px; margin-top: 40px; } .copy .sign span { flex: 1; text-align: center; border-top: 1px solid #111; padding-top: 3px; }</style>
@endsection
@section('tools')
    <a class="alt" href="{{ route('panel.cold_lots.slip', $paper === 'a5' ? $lot : [$lot, 'paper' => 'a5']) }}">{{ __('cold_lots.slip.'.($paper === 'a5' ? 'both' : 'one')) }}</a>
    <a class="alt" href="{{ route('panel.cold_lots.show', $lot) }}">{{ __('ui.back_to_list') }}</a>
@endsection
@section('body')
    @foreach ($copies as $copy)
        <div class="copy">
            <p class="who">{{ $s('copy_'.$copy) }}@if ($lot->slip_copies > 0) · <span class="again">{{ $s('second') }}@if ($lot->slip_copies > 1) ({{ $n($lot->slip_copies) }})@endif</span>@endif</p>
            <table class="grid">
                <tr class="big"><td>{{ $s('number') }}</td><td>{{ $n($lot->slip_no) }}</td><td>{{ $s('season') }}</td><td>{{ $lot->season->name }}</td></tr>
                <tr><td>{{ $s('farmer') }}</td><td colspan="3"><strong>{{ $lot->party?->name }}</strong></td></tr>
                <tr><td>{{ $s('goods') }}</td><td>{{ $lot->goodsLabel() }}</td><td>{{ $s('mark') }}</td><td>{{ $lot->mark }}</td></tr>
                <tr class="big"><td>{{ $s('sacks') }}</td><td>{{ $n($lot->sacks) }}</td><td>{{ $s('kilos') }}</td><td>{{ $kilos === null ? '' : $n($kilos).' '.$s('kg') }}</td></tr>
                <tr><td>{{ $s('room') }}</td><td>{{ \App\Modules\ColdLots\Support\ColdLots::where($lot) }}</td><td>{{ $s('day') }}</td><td>{{ PrintLayout::date($layout, $lot->in_on) }}</td></tr>
                <tr><td>{{ $s('rent') }}</td><td>{{ $rent === null ? $s('rent_none') : PrintLayout::money($layout, $rent) }}</td><td>{{ $s('sum') }}</td><td>{{ $rent === null ? '' : PrintLayout::money($layout, $rent * $lot->sacks) }}</td></tr>
                <tr class="big"><td>{{ $s('last_day') }}</td><td colspan="3">{{ PrintLayout::date($layout, $lot->season->ends_on) }}</td></tr>
            </table>
            <p class="muted">{{ $s('bring') }}</p>
            <div class="sign"><span>{{ $s('sign_farmer') }}</span><span>{{ $s('sign_storage') }}</span></div>
        </div>
    @endforeach
@endsection
