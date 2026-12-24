{{-- M48.02 The list on paper for whoever collects. Needs $layout, $title, $docNumber, $docDate, $rows. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Ledger\Support\Money; use App\Modules\MosqueDonations\Support\Subscriptions; use App\Support\Display; $w = fn (string $k) => __('mosque_donations.subs.'.$k); $columns = ['no', 'name', 'village', 'rate', 'until', 'not_come', 'got', 'sign']; @endphp
@section('tools')<a class="alt" href="{{ route('panel.mosque_donations.subscriptions.index') }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid"><thead><tr>@foreach ($columns as $c)<th>{{ $w('columns.'.$c) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $i => $row)<tr style="height:32px"><td>{{ Display::number($row['person']?->number ?? '') }}</td><td>{{ $row['party']->name }}</td><td>{{ $row['party']->village }}</td><td>{{ Subscriptions::rate($row['now'] ?? $row['plans']->last()) }}</td><td>{{ Subscriptions::until($row) }}</td><td class="num">{{ $row['state']['owed'] > 0 ? Money::show($row['state']['owed']) : '' }}</td><td style="width:70px"></td><td style="width:80px"></td></tr>
        @empty<tr><td colspan="{{ count($columns) }}">{{ $w('sheet_none') }}</td></tr>@endforelse</tbody></table>
    <p style="margin-top:20px">{{ $w('by') }}</p>
@endsection
