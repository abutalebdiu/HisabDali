{{-- M49.01 The list of members or the register of shares on paper. Needs $layout, $title, $rows, $columns, $back; $total for the register. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $num = ['shares', 'part', 'value', 'paid', 'due']; @endphp
@section('tools')<a class="alt" href="{{ $back }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach ($columns as $key)<th @class(['num' => in_array($key, $num, true)])>{{ __('coop_members.columns.'.$key) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $key)<td @class(['num' => in_array($key, $num, true)])>{{ $row[$key] }}</td>@endforeach</tr>@empty<tr><td colspan="{{ count($columns) }}">{{ __('community_people.none_former') }}</td></tr>@endforelse</tbody></table>
    <p style="margin-top:8px"><strong>{{ __('community_people.paper.total', ['n' => Display::number(count($rows))]) }}</strong>@isset($total) · {{ __('coop_members.shares.total', ['n' => Display::number($total['count'])]) }} · {{ __('coop_members.shares.paid') }} {{ Money::show($total['paisa']) }}@endisset</p>
    <p class="muted">{{ __('community_people.paper.private') }}</p>
@endsection
