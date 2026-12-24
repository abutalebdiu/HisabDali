{{-- M52.01 "আজকের হিসাব" (/panel/home_money). Needs $total, $month, $monthLabel, $days, $soon, $budget, $start. Added by hand (batch 32). --}}
@php
    use App\Modules\HomeMoney\Support\EntryList;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Access\Access;
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('home_money.'.$k, $v);
    $record = Access::allows('home.personal.money.record');
    $manage = Access::allows('home.personal.money.manage');
    $left = $month['in'] - $month['out'];
    $bar = ['ok' => 'bg-emerald-600', 'first' => 'bg-amber-500', 'second' => 'bg-red-600'];
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>

    @if ($start || $days === [])
        <section class="card mb-4 !border-emerald-200 bg-emerald-50">
            <h2 class="font-semibold">{{ $w('first.title') }}</h2>
            <p class="mt-1 text-sm text-gray-700">{{ $w('first.text') }}</p>
            <ol class="mt-3 space-y-2 text-sm">
                @if ($manage && $start)<li><a href="{{ route('panel.home_accounts.start') }}" class="btn-primary">{{ $w('first.start') }}</a></li>@endif
                @if ($record)<li><a href="{{ route('panel.home_money.create') }}" class="btn-secondary bg-white">{{ $w('first.write') }}</a></li>@endif
            </ol>
        </section>
    @endif

    @unless ($start && $total === 0)
        <section class="card mb-4">
            <p class="text-sm text-gray-500">{{ $w('have') }}</p>
            <p class="text-3xl font-semibold">{{ Money::signed($total) }}</p>
            <p class="mt-1 text-sm"><a href="{{ route('panel.home_accounts.index') }}" class="btn-link !px-0">{{ $w('where') }} →</a></p>
            <h2 class="mt-4 text-sm font-medium text-gray-500">{{ $monthLabel }}</h2>
            <dl class="mt-1 grid grid-cols-3 gap-2 text-sm">
                <div><dt class="text-gray-500">{{ $w('came') }}</dt><dd class="font-semibold text-emerald-700">{{ Money::signed($month['in']) }}</dd></div>
                <div><dt class="text-gray-500">{{ $w('went') }}</dt><dd class="font-semibold">{{ Money::signed($month['out']) }}</dd></div>
                <div><dt class="text-gray-500">{{ $w('left') }}</dt><dd class="font-semibold">{{ Money::signed($left) }}</dd></div>
            </dl>
        </section>
    @endunless

    @if ($record)
        <div class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-3">
            <a href="{{ route('panel.home_money.create', ['kind' => 'expense']) }}" class="btn-primary justify-center !py-4 !text-base">@include('site.partials.icon', ['name' => 'minus', 'class' => 'h-5 w-5']) {{ $w('write.expense') }}</a>
            <a href="{{ route('panel.home_money.create', ['kind' => 'income']) }}" class="btn-secondary justify-center !py-4 !text-base">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-5 w-5']) {{ $w('write.income') }}</a>
            <a href="{{ route('panel.home_accounts.move') }}" class="btn-secondary justify-center !py-4 !text-base">@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-5 w-5']) {{ $w('write.move') }}</a>
        </div>
    @endif

    @if ($budget)
        <a href="{{ route('panel.budgets.index') }}" class="card mb-4 block hover:border-gray-300">
            <span class="flex flex-wrap justify-between gap-2 text-sm"><strong>{{ $w('budget.title') }}</strong>
                <span @class(['text-red-700 font-medium' => $budget['left'] < 0])>{{ $w($budget['left'] < 0 ? 'budget.line_over' : 'budget.line', ['limit' => Money::show($budget['limit']), 'amount' => Money::show(abs($budget['left']))]) }}</span></span>
            <span class="mt-2 block h-2.5 overflow-hidden rounded-full bg-gray-100"><span class="block h-full {{ $bar[$budget['state']] }}" style="width: {{ min(100, $budget['percent']) }}%"></span></span>
        </a>
    @elseif (Access::allows('core.report.budget.manage') && $days !== [])
        <p class="mb-4 text-sm text-gray-600">{{ $w('budget.none') }} <a href="{{ route('panel.home_money.first_budget') }}" class="btn-link">{{ $w('budget.make') }}</a></p>
    @endif

    @if ($soon !== [])
        <section class="card mb-4">
            <h2 class="font-semibold">{{ $w('soon') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($soon as $s)
                    <li class="flex items-start justify-between gap-3 py-2">
                        <span class="min-w-0 break-words">@if ($s['url'])<a href="{{ $s['url'] }}" class="text-emerald-700 hover:underline">{{ $s['title'] }}</a>@else{{ $s['title'] }}@endif @if ($s['sum'])<span class="text-gray-500">{{ $s['sum'] }}</span>@endif</span>
                        <span @class(['shrink-0', 'text-amber-700 font-medium' => $s['late'], 'text-gray-500' => ! $s['late']])>{{ EntryList::dayLabel($s['day']) }}@if ($s['late']) · {{ $w('late') }}@endif</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($days !== [])
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold">{{ $w('latest') }}</h2>
            <span class="text-sm"><a href="{{ route('panel.home_money.expenses') }}" class="btn-link">{{ $w('titles.expense') }}</a><a href="{{ route('panel.home_money.incomes') }}" class="btn-link">{{ $w('titles.income') }}</a></span>
        </div>
        @include('home_money::partials.days', ['days' => $days])
    @endif
</x-layouts.panel>
