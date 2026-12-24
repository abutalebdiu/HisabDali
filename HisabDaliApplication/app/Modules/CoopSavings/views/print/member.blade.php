{{-- M49.02 All savings of a member with the balance after each. Needs $layout, $party, $number, $lines. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\PrintTemplates\Support\PrintLayout; $lang = $layout['language']; $s = fn (string $key, array $with = []) => __('coop_savings.paper.'.$key, $with, $lang); $left = 0; @endphp
@section('tools')<a class="alt" href="{{ route('panel.coop_savings.member', $party) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p><strong>{{ $number ? PrintLayout::num($layout, $number).'. ' : '' }}{{ $party->name }}</strong></p>
    <table class="grid"><thead><tr><th>{{ $s('day') }}</th><th>{{ $s('what') }}</th><th class="num">{{ $s('in') }}</th><th class="num">{{ $s('out') }}</th><th class="num">{{ $s('left') }}</th></tr></thead>
        <tbody>@forelse ($lines as $l) @php $left += $l->in - $l->out; @endphp<tr><td>{{ PrintLayout::date($layout, $l->day) }}</td><td>{{ $l->words }}</td><td class="num">{{ $l->in > 0 ? PrintLayout::money($layout, $l->in) : '' }}</td><td class="num">{{ $l->out > 0 ? PrintLayout::money($layout, $l->out) : '' }}</td><td class="num">{{ PrintLayout::money($layout, $left) }}</td></tr>@empty<tr><td colspan="5">{{ $s('none') }}</td></tr>@endforelse</tbody></table>
    <div class="signatures"><div>{{ $s('member') }}</div><div>{{ $s('treasurer') }}</div></div>
@endsection
