{{-- M55.03 The account of one tenant on A4. Needs what RentDueController::accountPaper gives. Added by hand (batch 34). --}}
@extends('print_templates::layouts.sheet')
@php $right = ['bill', 'paid', 'after']; $columns = ['date', 'what', 'number', 'bill', 'paid', 'after']; @endphp
@section('head')<style>table.grid { font-size: 12.5px; } table.grid tr { page-break-inside: avoid; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.rent_dues.show', $tenancy) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p><strong>{{ $tenancy->party?->name }}</strong>, {{ $tenancy->unit->fullLabel() }}</p>
    <table class="grid"><thead><tr>@foreach ($columns as $k)<th @class(['num' => in_array($k, $right, true)])>{{ __('rent_account.columns.'.$k) }}</th>@endforeach</tr></thead>
        <tbody>@forelse ($rows as $row)<tr>@foreach ($columns as $k)<td @class(['num' => in_array($k, $right, true)])>{{ $row[$k] }}</td>@endforeach</tr>@empty<tr><td colspan="6">{{ __('rent_account.none') }}</td></tr>@endforelse</tbody></table>
    <p class="big"><strong>{{ \App\Modules\RentBills\Controllers\RentDueController::standing($due) }}</strong></p>
@endsection
