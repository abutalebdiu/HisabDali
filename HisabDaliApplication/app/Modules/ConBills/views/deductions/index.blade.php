{{-- M45.05 VAT and income tax clients took off (/panel/con_bills/deductions?kind=&missing=1), by fiscal year. Needs what ConBillReportController::deductions() gives. Added by hand (batch 28). --}}
@php use App\Modules\ConBills\Support\BillReports; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $write = Access::allows('service.contractor.money.receive'); $keep = array_filter(['kind' => $kind, 'missing' => $missing ? 1 : null]); @endphp
<x-layouts.panel :title="__('con_bills.deduction.title')">
    @include('con_bills::partials.nav', ['at' => 'deductions'])
    @php ob_start(); @endphp
        <div><label for="d_kind" class="label">{{ __('con_bills.columns.what') }}</label><select id="d_kind" name="kind" class="input"><option value="">{{ __('con_bills.deduction.all') }}</option>@foreach (['vat', 'tax'] as $k)<option value="{{ $k }}" @selected($kind === $k)>{{ __('con_bills.deduction.'.$k.'_short') }}</option>@endforeach</select></div>
        <label class="flex items-center gap-2 py-2 text-sm"><input type="checkbox" name="missing" value="1" class="size-4" @checked($missing)>{{ __('con_bills.deduction.only_missing') }}</label>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @if (count($years) > 1)<p class="mb-3 flex flex-wrap items-center gap-2 text-sm">{{ __('con_bills.deduction.years') }}: @foreach ($years as $name => $query)<a href="{{ route('panel.con_bills.deductions', $query + $keep) }}" class="underline">{{ Display::digits($name) }}</a>@endforeach</p>@endif
    @include('con_bills::partials.undecided')
    <div class="mb-4 grid gap-3 sm:grid-cols-2">@foreach ($sums as $of => $sum)<section class="card"><h2 class="font-semibold">{{ __('con_bills.deduction.'.$of) }}</h2>
        <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">@foreach (['total', 'apart', 'done'] as $k)<div><dt class="text-xs text-gray-600">{{ __('con_bills.deduction.'.$k) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($sum[$k]) }}</dd></div>@endforeach</dl>
        @if ($sum['missing'] > 0)<p class="mt-2 text-sm text-amber-800">{{ __('con_bills.deduction.missing_n', ['n' => Display::number($sum['missing'])]) }}</p>@endif
        @allowed('service.contractor.money.manage')<p class="mt-2 text-sm"><a href="{{ route('panel.con_bills.deductions.settle_form', ['kind' => $of]) }}" class="underline">{{ __('con_bills.deduction.settle') }}</a></p>@endallowed</section>@endforeach</div>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('con_bills.deduction.none') }}</p>
    @else<ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $row)
        <li class="px-4 py-3"><div class="flex items-start justify-between gap-3 text-sm"><a href="{{ route('panel.con_bills.money.show', $row->entry_id) }}" class="min-w-0 hover:underline"><span class="font-medium">{{ __('con_bills.deduction.'.$row->kind.'_short') }}</span> · {{ $row->project->name }}<span class="block text-xs text-gray-600">{{ Display::date($row->entry->day) }} · {{ $row->project->party?->name }}</span>
            <span @class(['block text-xs', 'text-amber-800' => ! $row->hasPaper(), 'text-gray-600' => $row->hasPaper()])>{{ __('con_bills.deduction.'.($row->hasPaper() ? 'got' : 'missing')) }}@if ($row->paper_no): {{ $row->paper_no }}@endif</span></a>
            <span class="shrink-0 text-right"><span class="block font-semibold tabular-nums">{{ Money::show($row->amount_paisa) }}</span><span class="block text-xs text-gray-600">{{ __('con_bills.deduction.where.'.BillReports::where($row)) }}</span></span></div>
            @if ($write)@include('con_bills::deductions.paper')@endif</li>
    @endforeach</ul>@endif
</x-layouts.panel>
