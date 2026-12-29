{{-- M76.03 Income of a chamber (/panel/chamber_income): a day, or a month by day. No name and no serial. Needs what ChamberIncomeController gives. Added by hand (batch 44). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $gone = $total['fees'] - array_sum(array_column($kinds, 'fees')); @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('chamber_places::partials.choose', ['all' => true, 'closed' => true])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period])
    @if (! $period->error)
        <div class="mt-3 max-w-3xl space-y-4">
            <dl @class(['grid gap-2 text-sm', 'grid-cols-3' => $seesPay, 'grid-cols-2' => ! $seesPay])>
                <div class="card !p-3"><dt class="text-gray-600">{{ __('chamber_income.came') }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::signed($total['fees']) }}</dd></div>
                <div class="card !p-3"><dt class="text-gray-600">{{ __('chamber_income.'.($seesPay ? 'spent' : 'spent_only')) }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::signed($total['costs'] + ($seesPay ? $total['pay'] : 0)) }}</dd></div>
                @if ($seesPay)<div class="card !p-3"><dt class="text-gray-600">{{ __('chamber_income.left') }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::signed($total['left']) }}</dd></div>@endif
            </dl>

            <section class="card"><h2 class="font-semibold">{{ __('chamber_income.kinds') }}</h2>
                <div class="overflow-x-auto"><table class="mt-2 w-full text-sm"><thead><tr class="border-b border-gray-200 text-left text-gray-600"><th class="py-1.5 pr-2 font-medium">{{ __('chamber_income.kind') }}</th>@foreach (['patients', 'free', 'less', 'fees'] as $k)<th class="py-1.5 pl-2 text-right font-medium">{{ __('chamber_income.columns.'.$k) }}</th>@endforeach</tr></thead>
                    <tbody class="divide-y divide-gray-100">@foreach ($kinds as $kind => $r)<tr><td class="py-2 pr-2">{{ __('chamber_fee_rates.options.kind.'.$kind) }}</td><td class="py-2 pl-2 text-right tabular-nums">{{ Display::number($r['patients']) }}</td><td class="py-2 pl-2 text-right tabular-nums">{{ Display::number($r['free']) }}</td><td class="py-2 pl-2 text-right tabular-nums">{{ Money::show($r['less']) }}</td><td class="py-2 pl-2 text-right tabular-nums">{{ Money::show($r['fees']) }}</td></tr>@endforeach</tbody></table></div>
                @if ($total['untaken'] > 0)<p class="mt-2 text-sm text-amber-800">{{ __('chamber_income.untaken', ['n' => Display::number($total['untaken'])]) }} @allowed('health.chamber.fee.view')<a href="{{ route('panel.chamber_fees.unpaid') }}" class="underline">{{ __('chamber_income.see') }}</a>@endallowed</p>@endif
                @if ($gone !== 0)<p class="mt-2 text-sm text-gray-600">{{ __('chamber_income.other_day', ['sum' => Money::signed($gone)]) }}</p>@endif
            </section>

            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['places' => $places, 'income' => $income, 'costs' => $costs] as $title => $sums)
                    @if ($title !== 'income' || $sums !== [])<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('chamber_income.'.$title) }}</h2>
                        @if ($sums === [])<p class="mt-1 text-gray-600">{{ __('chamber_income.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100">@foreach ($sums as $name => $paisa)<li class="flex justify-between gap-3 py-1.5"><span>{{ $name }}</span><span class="tabular-nums">{{ Money::signed($paisa) }}</span></li>@endforeach</ul>@endif
                        @if ($title === 'costs' && $costLinks !== [])<p class="mt-2 border-t border-gray-100 pt-2"><span class="text-gray-600">{{ __('chamber_income.write_cost') }}:</span> @foreach ($costLinks as $words => $url)<a href="{{ $url }}" class="btn-link !px-0">{{ $words }}</a>{{ $loop->last ? '' : ' · ' }}@endforeach</p>@endif
                    </section>@endif
                @endforeach
                @if ($seesPay && $total['pay'] !== 0)<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('chamber_income.pay') }}</h2><p class="mt-1 flex justify-between"><a href="{{ route('panel.chamber_pay.index') }}" class="underline">{{ __('panel.menu.chamber_pay') }}</a><span class="tabular-nums">{{ Money::signed($total['pay']) }}</span></p></section>@endif
            </div>

            @unless ($oneDay)<section><h2 class="mb-2 font-semibold">{{ __('chamber_income.days') }}</h2>@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true, 'empty' => __('chamber_income.nothing')])</section>@endunless
            <p class="flex flex-wrap gap-2">@if ($several)<a href="{{ route('panel.chamber_places.report', ['period' => 'this_month']) }}" class="btn-secondary">{{ __('chamber_places.report.title') }}</a>@endif @if ($count)<a href="{{ $count }}" class="btn-secondary">{{ __('chamber_income.count') }}</a>@endif @allowed('health.chamber.serial.view')<a href="{{ route('panel.chamber_serials.index') }}" class="btn-secondary">{{ __('chamber_income.serials') }}</a>@endallowed</p>
            <p class="text-xs text-gray-600">{{ __('chamber_income.help') }}@unless ($seesPay) {{ __('chamber_income.no_pay') }}@endunless</p>
        </div>
    @endif
</x-layouts.panel>
