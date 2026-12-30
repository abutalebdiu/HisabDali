{{-- M82.05 Close of the day (/panel/rest_day): a day, or a month by day. Needs what RestDayController gives. Added by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $line = 'flex justify-between gap-3 py-1.5'; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'keep' => []])
    @if (! $period->error)
        <div class="mt-3 max-w-4xl space-y-4">
            @if ($waiting->isNotEmpty())<p class="card border-amber-300 bg-amber-50 !py-3 text-sm">{{ __('rest_days.open_orders', ['n' => Display::number($waiting->count()), 'sum' => Money::show($waitingSum)]) }} @allowed('service.restaurant.bill.record')<a href="{{ route('panel.rest_bills.index') }}" class="underline">{{ __('rest_days.see') }}</a>@endallowed</p>@endif

            <dl class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                @foreach (['bills', 'total', 'taken', ...($seesLeft ? ['left'] : [])] as $k)<div class="card !p-3"><dt class="text-gray-600">{{ __('rest_days.columns.'.$k) }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ $k === 'bills' ? Display::number($total[$k]) : Money::signed($total[$k]) }}</dd></div>@endforeach
            </dl>

            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($sheet as $part => $lines)
                    @continue($lines === [])
                    <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('rest_days.parts.'.$part) }}</h2><ul class="mt-1 divide-y divide-gray-100">
                        @foreach ($lines as $r)<li class="{{ $line }}{{ ($r['strong'] ?? false) ? ' font-semibold' : '' }}"><span>{{ $r['words'] }}</span><span class="shrink-0 tabular-nums">{{ Money::signed($r['paisa']) }}</span></li>@endforeach
                    </ul>@if (\Illuminate\Support\Facades\Lang::has('rest_days.helps.'.$part))<p class="help">{{ __('rest_days.helps.'.$part) }}</p>@endif</section>
                @endforeach
                @if ($kinds !== [])<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('rest_days.by_kind') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($kinds as $kind => $r)<li class="{{ $line }}"><span>{{ __('rest_days.kinds.'.$kind) }} <span class="text-gray-600">({{ __('rest_days.n_bills', ['n' => Display::number($r['n'])]) }})</span></span><span class="shrink-0 tabular-nums">{{ Money::show($r['paisa']) }}</span></li>@endforeach</ul></section>@endif
                @if ($waiters !== [])<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('rest_days.by_waiter') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($waiters as $r)<li class="{{ $line }}"><span>{{ $r['name'] ?? __('rest_days.no_waiter') }}<span class="block text-gray-600">{{ __('rest_days.orders', ['n' => Display::number($r['orders'])]) }}@if ($r['guests'] > 0), {{ __('rest_days.guests', ['n' => Display::number($r['guests'])]) }}@endif</span></span><span class="shrink-0 tabular-nums">{{ Money::show($r['paisa']) }}</span></li>@endforeach</ul></section>@endif
            </div>
            <p class="help">{{ __('rest_days.food_help') }}</p>

            @if ($dishes !== [])
                <section class="card overflow-x-auto text-sm"><h2 class="text-base font-semibold">{{ __('rest_days.by_dish') }}</h2>
                    <table class="table mt-1"><thead><tr><th>{{ __('rest_bills.food') }}</th><th class="text-right">{{ __('rest_days.how_many') }}</th><th class="text-right">{{ __('rest_days.sum') }}</th>@if ($recipes)<th class="text-right">{{ __('rest_days.cost') }}</th><th class="text-right">{{ __('rest_days.over') }}</th>@endif</tr></thead><tbody>
                        @foreach ($dishes as $r)<tr><td>{{ $r['name'] }}</td><td class="text-right tabular-nums">{{ Display::quantity($r['qty']) }}</td><td class="text-right tabular-nums">{{ Money::show($r['paisa']) }}</td>@if ($recipes)<td class="text-right tabular-nums">{{ $r['cost'] === null ? '—' : Money::show($r['cost']) }}</td><td class="text-right tabular-nums">{{ $r['cost'] === null ? '—' : Money::signed($r['paisa'] - $r['cost']) }}</td>@endif</tr>@endforeach
                    </tbody></table>
                    @if ($recipes)<p class="help">{{ __('rest_days.cost_help') }}</p>@endif
                </section>
            @endif

            @if (count($hours) > 1)<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('rest_days.by_hour') }}</h2><ul class="mt-1 grid gap-x-6 sm:grid-cols-2">@foreach ($hours as $hour => $r)<li class="{{ $line }}"><span>{{ Display::digits(sprintf('%02d:00', $hour)) }} <span class="text-gray-600">({{ __('rest_days.n_bills', ['n' => Display::number($r['n'])]) }})</span></span><span class="tabular-nums">{{ Money::show($r['paisa']) }}</span></li>@endforeach</ul></section>@endif

            @unless ($one)<section><h2 class="mb-2 font-semibold">{{ __('rest_days.days') }}</h2>@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true, 'empty' => __('rest_days.nothing')])</section>@endunless

            @if ($drawers->isNotEmpty())
                <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('rest_days.drawer') }}</h2>
                    <ul class="mt-1 divide-y divide-gray-100">@foreach ($drawers as $d)<li class="{{ $line }}"><span>{{ $d['outlet']->name }}<span class="block text-gray-600">{{ $d['shift'] ? __('rest_days.shift_open', ['time' => Display::digits($d['shift']->opened_at->timezone('Asia/Dhaka')->format('d-m-Y H:i'))]) : __('rest_days.shift_none') }}</span></span>
                        @if ($d['shift'])<a href="{{ route('panel.pos_shifts.show', $d['shift']) }}" class="btn-link !px-0">{{ __('rest_days.shift_count') }}</a>@else @allowed('commerce.pos.shift.open')<a href="{{ route('panel.pos_shifts.create') }}" class="btn-link !px-0">{{ __('rest_days.shift_start') }}</a>@endallowed @endif</li>@endforeach</ul>
                    <p class="help">{{ __('rest_days.drawer_help') }}</p>
                </section>
            @endif
            @unless ($seesLeft)<p class="text-xs text-gray-600">{{ __('rest_days.no_pay') }}</p>@endunless
        </div>
    @endif
</x-layouts.panel>
