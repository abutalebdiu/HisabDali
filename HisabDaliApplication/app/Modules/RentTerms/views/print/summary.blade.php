{{-- M55.02 "চুক্তির মূল কথা" on A4: what was agreed, with two lines to sign. It says itself that it is no deed. Needs $layout, $title, $agreement, $tenancy, $facts. Added by hand (batch 34). --}}
@extends('print_templates::layouts.sheet')
@section('tools')<a class="alt" href="{{ route('panel.rent_agreements.show', $agreement) }}">{{ __('rent_agreements.back') }}</a>@endsection
@section('body')
    <table class="grid">
        <tr><th style="width:38%">{{ __('rent_agreements.paper.unit') }}</th><td>{{ $tenancy->unit->fullLabel() }}</td></tr>
        <tr><th>{{ __('rent_agreements.paper.owner') }}</th><td>{{ $layout['business_name'] }}</td></tr>
        <tr><th>{{ __('rent_agreements.paper.tenant') }}</th><td>{{ $tenancy->party?->name }}</td></tr>
        @foreach ($facts as $key => $value)<tr><th>{{ __('rent_agreements.facts.'.$key) }}</th><td style="white-space:pre-line">{{ $value }}</td></tr>@endforeach
    </table>
    <p>{{ __('rent_agreements.paper.advance') }}</p>
    <p class="muted">{{ __('rent_agreements.paper.no_deed') }}</p>
    <div class="signatures"><div>{{ __('rent_agreements.paper.sign_owner') }}</div><div>{{ __('rent_agreements.paper.sign_tenant') }}</div></div>
@endsection
