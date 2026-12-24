{{-- M48.04 One work of building or repair on paper, for the committee. Needs what MosqueProjectController::paper() gives. Added by hand (batch 30). --}}
@extends('print_templates::layouts.sheet')
@php use App\Models\VoucherLine; use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mosque_costs.'.$k, $v); $p = $project; @endphp
@section('tools')<a class="alt" href="{{ route('panel.mosque_costs.projects.show', $p) }}">{{ $p->name }}</a>@endsection
@section('body')
    <p style="margin:4px 0">{{ $p->stateLabel() }} · {{ $w($p->ends_on ? 'projects.days' : 'projects.day', ['from' => Display::date($p->starts_on), 'until' => Display::date($p->ends_on)]) }}</p>
    <table class="grid"><tbody>
        @if ($p->budget_paisa)<tr><td>{{ $w('fields.budget') }}</td><td style="text-align:right">{{ Money::show($p->budget_paisa) }}</td></tr>@endif
        <tr><td>{{ $w('projects.given') }}</td><td style="text-align:right">{{ Money::signed($given) }}</td></tr>
        <tr><td>{{ $w('projects.spent') }}</td><td style="text-align:right">{{ Money::signed($spent) }}</td></tr>
        <tr><td>{{ $w('projects.in_fund', ['fund' => $fundName]) }}</td><td style="text-align:right">{{ Money::signed($fundHas) }}</td></tr>
    </tbody></table>
    @if ($heads !== [])<table class="grid" style="margin-top:10px"><thead><tr><th>{{ $w('by_heads') }}</th><th style="text-align:right">{{ $w('fields.amount') }}</th></tr></thead><tbody>@foreach ($heads as $h)<tr><td>{{ $h['name'] }}</td><td style="text-align:right">{{ Money::signed($h['paisa']) }}</td></tr>@endforeach</tbody></table>@endif
    <table class="grid" style="margin-top:10px"><thead><tr><th style="width:18%">{{ $w('fields.day') }}</th><th>{{ $w('list') }}</th><th style="text-align:right">{{ $w('fields.amount') }}</th></tr></thead>
        <tbody>@forelse ($costs as $v)@php $line = $v->lines->firstWhere('line_kind', VoucherLine::ACCOUNT); @endphp<tr><td>{{ Display::date($v->voucher_date) }}</td><td>{{ trim((string) $line?->description) ?: $line?->account?->label() }}@if ($v->notes): {{ $v->notes }}@endif</td><td style="text-align:right">{{ Money::show((int) $v->total_paisa) }}</td></tr>@empty<tr><td colspan="3">{{ $w('projects.no_costs') }}</td></tr>@endforelse</tbody></table>
@endsection
