{{-- M45.05 What clients owe on passed bills, by age (/panel/con_bills/dues). Needs what ConBillReportController::dues() gives. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $take = Access::allows('service.contractor.money.receive'); @endphp
<x-layouts.panel :title="__('con_bills.dues.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_bills.dues.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('con_bills.dues.help') }}</p></div>@include('con_bills::partials.formats')</div>
    @if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
    @include('con_bills::partials.nav', ['at' => 'dues'])
    @if ($rows === [])<p class="card text-gray-600">{{ __('con_bills.dues.none') }}</p>
    @else
        <dl class="card mb-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4"><div><dt class="text-gray-600">{{ __('con_bills.dues.total') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($total) }}</dd></div>
            @foreach ($buckets as $bucket => $sum)<div><dt class="text-gray-600">{{ __('con_bills.buckets.'.$bucket) }}</dt><dd @class(['tabular-nums', 'text-red-700' => $bucket === '91_plus' && $sum > 0])>{{ Money::show($sum) }}</dd></div>@endforeach</dl>
        @foreach (collect($rows)->groupBy('party') as $party => $of)
            <section class="card mb-3 !p-0"><h2 class="flex items-start justify-between gap-3 px-4 pt-3 font-semibold"><span>{{ $of[0]['client'] }}</span><span class="tabular-nums">{{ Money::show($of->sum('due')) }}</span></h2>
                @isset($less[$party])<p class="px-4 pt-1 text-sm text-amber-800">{{ __('con_bills.dues.less', ['client' => $of[0]['client'], 'amount' => Money::show(max(0, $less[$party]))]) }}</p>@endisset
                <ul class="divide-y divide-gray-100">@foreach ($of as $row)
                    <li class="flex items-start justify-between gap-3 px-4 py-3 text-sm"><a href="{{ route('panel.con_bills.show', $row['bill']) }}" class="min-w-0 hover:underline">{{ $row['project']->name }}, {{ $row['bill']->label() }}<span @class(['block text-xs', 'text-gray-600' => $row['bucket'] !== '91_plus', 'text-red-700' => $row['bucket'] === '91_plus'])>{{ Display::date($row['bill']->certified_on) }} · {{ __('con_bills.dues.days', ['n' => Display::number($row['days'])]) }}</span></a>
                        <span class="shrink-0 text-right"><span class="block font-medium tabular-nums">{{ Money::show($row['due']) }}</span>@if ($take)<a href="{{ route('panel.con_bills.money.create', ['project' => $row['project']->getKey(), 'bill' => $row['bill']->getKey()]) }}" class="text-xs text-emerald-800 underline">{{ __('con_bills.take_money') }}</a>@endif</span></li>
                @endforeach</ul></section>
        @endforeach
    @endif
    @if (Route::has('panel.dues.index'))@allowed('core.ledger.dues.view')<p class="mt-3 text-sm"><a href="{{ route('panel.dues.index') }}" class="underline">{{ __('con_bills.dues.all') }}</a></p>@endallowed @endif
</x-layouts.panel>
