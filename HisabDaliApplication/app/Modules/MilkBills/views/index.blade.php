{{-- M58.05 Bills of a month with what is paid and owed (out of the ledger). Needs $month, $before, $after, $bills, $money, $sums, $state, $undone, $open, $older, $from, $to, $formats, $mayManage. Added by hand (batch 36). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MilkBills\Support\BillPaper; use App\Support\Display; use Carbon\CarbonImmutable;
    $label = BillPaper::month($month); $l = fn ($v) => __('dairy_milk.litre', ['n' => Display::quantity($v)]);
@endphp
<x-layouts.panel :title="__('milk_bills.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('milk_bills.title') }}</h1>@if ($mayManage)<a class="btn-primary" href="{{ route('panel.milk_bills.create', ['from' => $from, 'to' => $to]) }}">{{ __('milk_bills.make') }}</a>@endif</div>
    @include('milk_rounds::partials.nav', ['at' => 'bills'])
    <nav class="mb-4 flex items-center gap-2" aria-label="{{ $label }}"><a class="btn-secondary" href="{{ route('panel.milk_bills.index', ['month' => $before]) }}" aria-label="{{ __('dairy_milk.month.prev') }}">←</a><span class="min-w-32 text-center font-semibold">{{ $label }}</span>@if ($after)<a class="btn-secondary" href="{{ route('panel.milk_bills.index', ['month' => $after]) }}" aria-label="{{ __('dairy_milk.month.next') }}">→</a>@endif</nav>
    @if ($open['litres'] > 0)<p class="card mb-3 max-w-3xl text-sm">{{ __('milk_bills.open', ['litre' => $l($open['litres']), 'sum' => Money::show($open['paisa'])]) }}</p>@endif
    @if ($older)<p class="card mb-3 max-w-3xl text-sm text-amber-900">{{ __('milk_bills.older', ['litre' => $l($older['litres']), 'day' => Display::date(CarbonImmutable::parse($older['from']))]) }}@if ($mayManage) <a class="btn-link !px-0" href="{{ route('panel.milk_bills.create', ['from' => $older['from'], 'to' => min(CarbonImmutable::parse($older['from'])->endOfMonth()->toDateString(), $to)]) }}">{{ __('milk_bills.make') }}</a>@endif</p>@endif
    @if ($sums['n'] > 0)
        <dl class="mb-4 grid max-w-3xl grid-cols-2 gap-2 sm:grid-cols-4">@foreach (['litres' => $l($sums['litres']), 'total' => Money::show($sums['total']), 'paid' => Money::show($sums['paid']), 'owed' => Money::show($sums['owed'])] as $k => $v)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('milk_bills.columns.'.$k) }}</dt><dd class="font-semibold">{{ $v }}</dd></div>@endforeach</dl>
    @endif
    @if ($sums['n'] > 0 || $undone > 0)
        <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('milk_bills.columns.state') }}">@foreach (array_filter([null, 'due', 'paid', $undone > 0 ? 'undone' : false], fn ($s) => $s !== false) as $s)<a href="{{ route('panel.milk_bills.index', array_filter(['month' => $month, 'state' => $s])) }}" @if ($s === $state) aria-current="true" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $s === $state, 'border-gray-200 bg-white text-gray-600' => $s !== $state])>{{ __('milk_bills.filter.'.($s ?? 'all')) }}</a>@endforeach</nav>
        @if ($sums['n'] > 0)<p class="mb-1 text-sm"><a class="btn-link !px-0" href="{{ route('panel.milk_bills.all', ['month' => $month]) }}" target="_blank" rel="noopener">{{ __('milk_bills.print_all') }}</a></p>@endif
        @include('livestock_books::partials.formats', ['formats' => $formats, 'url' => fn (string $f) => route('panel.milk_bills.index', array_filter(['month' => $month, 'state' => $state, 'export' => $f]))])
    @endif
    @if ($bills->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('milk_bills.none') }}</p>
    @else<ul class="max-w-3xl space-y-2">
        @foreach ($bills as $bill)
            @php $m = $money[(string) $bill->getKey()]; @endphp
            <li class="card !p-0"><a href="{{ route('panel.milk_bills.show', $bill) }}" class="flex items-center justify-between gap-3 p-4"><span class="min-w-0"><span class="block font-semibold">{{ $bill->customer->party->name }}</span><span class="block text-sm text-gray-600">{{ BillPaper::period($bill) }} · {{ $l($bill->litres) }}</span></span>
                <span class="text-right"><strong @class(['block', 'line-through text-gray-500' => $m['state'] === 'undone'])>{{ Money::show($bill->total_paisa) }}</strong><span @class(['block text-sm', 'text-emerald-800' => $m['state'] === 'paid', 'text-amber-800' => in_array($m['state'], ['due', 'part'], true), 'text-gray-600' => $m['state'] === 'undone'])>{{ $m['state'] === 'part' ? __('milk_bills.left', ['sum' => Money::show($m['owed'])]) : __('milk_bills.states.'.$m['state']) }}</span></span></a></li>
        @endforeach
    </ul><p class="help mt-2 max-w-3xl">{{ __('milk_bills.help.paid') }}</p>@endif
</x-layouts.panel>
