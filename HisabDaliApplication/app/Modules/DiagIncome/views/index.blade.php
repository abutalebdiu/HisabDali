{{-- M77.02 Income of a centre (/panel/diag_income): a day, or a month by day. No name and no number of a bill. Needs what DiagIncomeController gives. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $moved = $total['taken'] - ($total['same'] + $total['older'] - $total['back']); $line = 'flex justify-between gap-3 py-1.5'; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period])
    @if (! $period->error)
        <div class="mt-3 max-w-3xl space-y-4">
            <dl class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                <div class="card !p-3"><dt class="text-gray-600">{{ __('diag_income.columns.bills') }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Display::number($total['bills']) }}</dd></div>
                <div class="card !p-3"><dt class="text-gray-600">{{ __('diag_income.columns.taken') }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::signed($total['taken']) }}</dd></div>
                <div class="card !p-3"><dt class="text-gray-600">{{ __('diag_income.columns.owed') }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::show($total['owed']) }}</dd></div>
                @if ($seesLeft)<div class="card !p-3"><dt class="text-gray-600">{{ __('diag_income.columns.left') }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::signed($total['left']) }}</dd></div>@endif
            </dl>

            <div class="grid gap-4 sm:grid-cols-2">
                <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('diag_income.of_bills') }}</h2><ul class="mt-1 divide-y divide-gray-100">
                    <li class="{{ $line }}"><span>{{ __('diag_income.columns.tests') }}</span><span class="tabular-nums">{{ Display::number($total['tests']) }}</span></li>
                    @foreach (['gross', 'less'] as $k)<li class="{{ $line }}"><span>{{ __('diag_income.columns.'.$k) }}</span><span class="tabular-nums">{{ Money::show($total[$k]) }}</span></li>@endforeach
                    <li class="{{ $line }} font-semibold"><span>{{ __('diag_income.net') }}</span><span class="tabular-nums">{{ Money::show($total['gross'] - $total['less']) }}</span></li>
                    <li class="{{ $line }}"><span>{{ __('diag_income.columns.owed') }}</span><span class="tabular-nums">@if ($total['owed'] > 0)@allowed('health.diagnostic.bill.view')<a href="{{ route('panel.diag_bills.owed') }}" class="underline">{{ Money::show($total['owed']) }}</a>@else{{ Money::show($total['owed']) }}@endallowed @else{{ Money::show(0) }}@endif</span></li></ul></section>
                <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('diag_income.money') }}</h2><ul class="mt-1 divide-y divide-gray-100">
                    @foreach (['same', 'older', 'back'] as $k)<li class="{{ $line }}"><span>{{ __('diag_income.columns.'.$k) }}</span><span class="tabular-nums">{{ Money::signed($k === 'back' ? -$total[$k] : $total[$k]) }}</span></li>@endforeach
                    @if ($moved !== 0)<li class="{{ $line }}"><span>{{ __('diag_income.moved') }}</span><span class="tabular-nums">{{ Money::signed($moved) }}</span></li>@endif
                    <li class="{{ $line }} font-semibold"><span>{{ __('diag_income.columns.taken') }}</span><span class="tabular-nums">{{ Money::signed($total['taken']) }}</span></li></ul>
                    @if ($places !== [])<h3 class="mt-3 font-medium">{{ __('diag_income.places') }}</h3><ul class="divide-y divide-gray-100">@foreach ($places as $name => $paisa)<li class="{{ $line }}"><span>{{ $name }}</span><span class="tabular-nums">{{ Money::signed($paisa) }}</span></li>@endforeach</ul>@endif</section>
                @if ($income !== [])<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('diag_income.columns.income') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($income as $name => $paisa)<li class="{{ $line }}"><span>{{ $name }}</span><span class="tabular-nums">{{ Money::signed($paisa) }}</span></li>@endforeach</ul></section>@endif
                <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('diag_income.spent') }}</h2><ul class="mt-1 divide-y divide-gray-100">
                    @foreach ($costs as $name => $paisa)<li class="{{ $line }}"><span>{{ $name }}</span><span class="tabular-nums">{{ Money::signed($paisa) }}</span></li>@endforeach
                    @foreach (array_filter(['reagents' => true, 'referrers' => $seesReferrers, 'pay' => $seesPay]) as $k => $yes)@if ($total[$k] !== 0)<li class="{{ $line }}"><span>{{ __('diag_income.columns.'.$k) }}</span><span class="tabular-nums">{{ Money::signed($total[$k]) }}</span></li>@endif @endforeach</ul>
                    @if ($costs === [] && $total['reagents'] === 0)<p class="mt-1 text-gray-600">{{ __('diag_income.none') }}</p>@endif
                    @if ($costLinks !== [])<p class="mt-2 border-t border-gray-100 pt-2"><span class="text-gray-600">{{ __('diag_income.write_cost') }}:</span> @foreach ($costLinks as $words => $url)<a href="{{ $url }}" class="btn-link !px-0">{{ $words }}</a>{{ $loop->last ? '' : ' · ' }}@endforeach</p>@endif</section>
            </div>

            @if ($tests !== [])<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('diag_income.by_test') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($tests as $t)<li class="{{ $line }}"><span class="min-w-0 break-words">{{ $t['name'] }}<span class="block text-gray-600">{{ __('diag_income.n', ['n' => Display::number($t['n'])]) }}</span></span><span class="shrink-0 tabular-nums">{{ Money::show($t['paisa']) }}</span></li>@endforeach</ul></section>@endif
            @unless ($oneDay)<section><h2 class="mb-2 font-semibold">{{ __('diag_income.days') }}</h2>@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true, 'empty' => __('diag_income.nothing')])</section>@endunless
            <p class="flex flex-wrap gap-2">@if ($count)<a href="{{ $count }}" class="btn-secondary">{{ __('diag_income.count') }}</a>@endif @allowed('health.diagnostic.bill.view')<a href="{{ route('panel.diag_bills.index') }}" class="btn-secondary">{{ __('diag_bills.nav.index') }}</a>@endallowed</p>
            <p class="text-xs text-gray-600">{{ __('diag_income.help') }}@unless ($seesLeft) {{ __('diag_income.not_all') }}@endunless</p>
        </div>
    @endif
</x-layouts.panel>
