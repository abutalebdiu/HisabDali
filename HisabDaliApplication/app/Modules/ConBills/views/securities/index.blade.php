{{-- M45.05 What clients hold (/panel/con_bills/securities?all=1): retention by project, securities, guarantees. Needs what ConSecurityController::index() gives. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $take = Access::allows('service.contractor.money.receive'); @endphp
<x-layouts.panel :title="__('con_bills.security.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_bills.security.title') }}</h1>
        <div class="flex flex-wrap gap-2">@include('con_bills::partials.formats') @allowed('service.contractor.money.manage')<a href="{{ route('panel.con_bills.securities.create') }}" class="btn-primary">+ {{ __('con_bills.security.new') }}</a>@endallowed</div></div>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @include('con_bills::partials.nav', ['at' => 'securities'])
    <h2 class="mb-2 flex justify-between gap-3 font-semibold"><span>{{ __('con_bills.security.retention_title') }}</span><span class="tabular-nums">{{ Money::show($sums['retention']) }}</span></h2>
    @if ($retentions === [])<p class="card mb-4 text-gray-600">{{ __('con_bills.security.none_retention') }}</p>
    @else<ul class="card mb-4 divide-y divide-gray-100 !p-0">@foreach ($retentions as $row)
        <li class="flex items-start justify-between gap-3 px-4 py-3 text-sm"><a href="{{ route('panel.con_bills.project', $row['project']) }}" class="min-w-0 hover:underline"><span class="font-medium">{{ $row['project']->name }}</span><span class="block text-gray-700">{{ $row['project']->party->name }}</span><span @class(['block text-xs', 'text-red-700' => $row['late'], 'text-gray-600' => ! $row['late']])>{{ $row['due_on'] ? __('con_bills.security.due_on', ['day' => Display::date($row['project']->defects_until)]) : __('con_bills.security.due_later') }}@if ($row['late']) · {{ __('con_bills.security.late') }}@endif</span></a>
            <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Money::show($row['held']) }}</span>@if ($take)<a href="{{ route('panel.con_bills.money.create', ['project' => $row['project']->getKey(), 'kind' => 'retention']) }}" class="text-xs text-emerald-800 underline">{{ __('con_bills.security.got') }}</a>@endif</span></li>
    @endforeach</ul>@endif
    <h2 class="mb-2 flex justify-between gap-3 font-semibold"><span>{{ __('con_bills.security.given_title') }}</span><span class="text-right text-sm tabular-nums">{{ __('con_bills.security.forms.money') }} {{ Money::show($sums['money']) }}@if ($sums['guarantee'] > 0)<br>{{ __('con_bills.security.forms.guarantee') }} {{ Money::show($sums['guarantee']) }}@endif</span></h2>
    @if ($rows->isEmpty())<p class="card mb-3 text-gray-600">{{ __('con_bills.security.none') }}</p>
    @else<ul class="card mb-3 divide-y divide-gray-100 !p-0">@foreach ($rows as $row)@include('con_bills::securities.row', ['security' => $row['row'], 'held' => $row['held'], 'state' => $row['state'], 'withProject' => true])@endforeach</ul>@endif
    <p class="text-sm"><a href="{{ route('panel.con_bills.securities', $all ? [] : ['all' => 1]) }}" class="underline">{{ __('con_bills.security.'.($all ? 'show_open' : 'show_all')) }}</a></p>
</x-layouts.panel>
