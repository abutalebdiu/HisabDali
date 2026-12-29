{{-- M72.03 What was agreed with a sardar for a season and the money given ahead for it, for both to sign. Never a mobile number; the rate only for who may see wages, else room to write it by hand. Needs what BrickDealController::paper gives. Added by hand (batch 42). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout;
    $l = $layout['language']; $t = fn (string $key, array $v = []) => __('brick_dadons.paper.'.$key, $v, $l); $cash = fn (int $paisa) => PrintLayout::money($layout, $paisa);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.brick_sardars.show', $sardar) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p style="margin:2px 0">{{ $t('season') }}: <strong>{{ $season->name }}</strong></p><p>{{ $t('between', ['name' => $sardar->party?->name]) }}:</p>
    <table class="grid"><thead><tr><th>{{ $t('work') }}</th><th class="num">{{ $t('people') }}</th><th class="num">{{ $t('rate') }}</th></tr></thead><tbody>
        @forelse ($deals as $d)<tr><td>{{ $d->workLabel($l) }}</td><td class="num">{{ $d->people === null ? $t('blank') : PrintLayout::num($layout, (string) $d->people) }}</td><td class="num">{{ $wages && $d->rate_paisa !== null ? $cash($d->rate_paisa) : $t('blank') }}</td></tr>
        @empty<tr><td>{{ $sardar->worksText($l) }}</td><td class="num">{{ $t('blank') }}</td><td class="num">{{ $t('blank') }}</td></tr>@endforelse</tbody></table>
    @foreach ($deals->filter(fn ($d) => filled($d->words)) as $d)<p><strong>{{ $t('more') }}</strong> ({{ $d->workLabel($l) }}): {{ $d->words }}</p>@endforeach
    <h3>{{ $t('given') }}</h3>
    @if ($rows->isEmpty())<p>{{ $t('given_none') }}</p>
    @else<table>@foreach ($rows as $r)<tr><td>{{ PrintLayout::date($layout, $r['dadon']->loan->started_on) }}</td><td class="num">{{ $cash($r['given']) }}</td></tr>@endforeach<tr class="big"><td>{{ $t('total') }}</td><td class="num">{{ $cash((int) $rows->sum('given')) }}</td></tr></table>@endif
    <ol>@foreach ((array) __('brick_dadons.paper.terms', [], $l) as $line)<li>{{ $line }}</li>@endforeach</ol>
    <p class="muted">{{ $t('lawyer') }}</p>
    <div class="signatures"><div>{{ $t('sardar') }}, {{ $t('date') }}</div><div>{{ $t('kiln') }}, {{ $t('date') }}</div></div>
@endsection
