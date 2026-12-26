{{-- M63.03 The slip for who leaves a thing here: number, thing, fault, what came with it, price told, advance, day, the shop's words; no mobile. Needs $layout, $paper, $title, $docNumber, $docDate, $ticket, $money, $set. Added by hand (batch 38). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('repairs.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa); $n = fn ($v) => PrintLayout::num($layout, $v);
    $look = [...array_map(fn ($m) => $t('marks.'.$m), (array) ($ticket->look['marks'] ?? [])), ...(isset($ticket->look['on']) ? [$t('on.'.$ticket->look['on'])] : []), ...(filled($ticket->look_words) ? [$ticket->look_words] : [])];
    $came = collect((array) $ticket->came)->filter(fn ($how) => $how === 'kept')->keys()->map(fn ($w) => $t('came.'.$w))->push($ticket->came_words)->filter()->implode(', ');
@endphp
@section('tools')<a class="alt" href="{{ route('panel.repairs.slip', ['repairTicket' => $ticket, 'paper' => $paper === 'a5' ? 'thermal80' : 'a5']) }}">{{ __('repairs.slip.papers.'.($paper === 'a5' ? 'thermal80' : 'a5')) }}</a> <a class="alt" href="{{ route('panel.repairs.show', $ticket) }}">{{ __('repairs.one', ['n' => $ticket->number()]) }}</a>@endsection
@section('stamp')@if ($ticket->state === 'cancelled')<div class="stamp">{{ $t('states.cancelled') }}</div>@endif @endsection
@section('body')
    <p style="font-weight:700;font-size:1.3em;margin:2px 0">{{ $t('one', ['n' => $n($ticket->serial)]) }}</p>
    <table>
        <tr><td>{{ $t('slip.customer') }}</td><td>{{ $ticket->name() }}</td></tr>
        <tr><td>{{ $t('slip.thing') }}</td><td>{{ $ticket->thing($l) }}</td></tr>
        @if ($ticket->imei)<tr><td>{{ $t('slip.number') }}</td><td>{{ $ticket->imei }}</td></tr>@endif
        <tr><td>{{ $t('slip.fault') }}</td><td>{{ $ticket->wrong($l) }}</td></tr>
        @if ($look !== [])<tr><td>{{ $t('slip.look') }}</td><td>{{ implode(', ', $look) }}</td></tr>@endif
        @if ($came !== '')<tr><td>{{ $t('slip.came') }}</td><td>{{ $came }}</td></tr>@endif
        <tr class="big"><td>{{ $t('slip.price') }}</td><td>{{ $ticket->price_paisa === null ? $t('slip.after_look') : ($ticket->price_paisa === 0 ? $t('no_charge') : $cash($ticket->price_paisa)) }}</td></tr>
        @if ($money['paid'] > 0)<tr><td>{{ $t('slip.advance') }}</td><td>{{ $cash($money['paid']) }}</td></tr>@endif
        @if ($ticket->due_on)<tr class="big"><td>{{ $t('slip.day') }}</td><td>{{ $n($ticket->due_on->format('d-m-Y')) }}</td></tr>@endif
    </table>
    <p style="margin-top:10px">{{ $t('slip.keep') }}@if ((int) $set['collect_days'] > 0) {{ $t('slip.collect', ['n' => $n($set['collect_days'])]) }}@endif</p>
    <p>{{ $t('lock') }}</p>
    @if (filled($set['terms']))<p style="white-space:pre-line">{{ $set['terms'] }}</p>@endif
@endsection
