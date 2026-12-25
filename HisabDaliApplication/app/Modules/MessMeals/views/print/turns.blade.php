{{-- M54.03 Bazar turns of a month for the wall (A4). Needs $layout, $title, $turns, $month. Added by hand (batch 33). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\MessMeals\Controllers\MessTurnController; @endphp
@section('head')<style>.wall td, .wall th { font-size: 17px; padding: 7px 8px; } .wall .tick { width: 24mm; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.mess_turns.index', ['month' => $month]) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <table class="grid wall"><thead><tr><th>{{ __('mess_turns.columns.days') }}</th><th>{{ __('mess_turns.columns.who') }}</th><th class="tick">{{ __('mess_turns.columns.done') }}</th></tr></thead>
        <tbody>@forelse ($turns as $turn)<tr><td>{{ MessTurnController::days($turn) }}</td><td><strong>{{ $turn->member?->name() }}</strong></td><td class="center">{{ $turn->done_at !== null ? '✓' : '' }}</td></tr>@empty<tr><td colspan="3">{{ __('mess_turns.none') }}</td></tr>@endforelse</tbody></table>
@endsection
