{{-- M68.06 What events left over (/panel/event_profits): one by one, by month, kind or hall, those without a bill, those called off, things lent. Needs what EventProfitController::index gives. Added by hand (batch 41). --}}
@php use App\Modules\EventProfit\Support\ProfitBook; use App\Modules\Ledger\Support\Money; use App\Support\Display; $keep = array_filter(['period' => request()->query('period'), 'from' => request()->query('from'), 'to' => request()->query('to')], 'is_string'); @endphp
<x-layouts.panel :title="__('event_profits.title')">
    @include('reports::partials.frame', ['keep' => ['by']])
    <nav class="mb-3 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('event_profits.show_word') }}">@foreach (ProfitBook::BY as $one)<a href="{{ route('panel.event_profits.index', ['by' => $one] + $keep) }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $by === $one, 'border-gray-200 bg-white text-gray-600' => $by !== $one]) @if ($by === $one) aria-current="page" @endif>{{ __('event_profits.tabs.'.$one) }}@if (($report['n'][$one] ?? 0) > 0) ({{ Display::number($report['n'][$one]) }})@endif</a>@endforeach</nav>
    <dl class="card mb-3 grid max-w-3xl grid-cols-2 gap-3 text-sm sm:grid-cols-4">@foreach ($report['whole'] as $k => $paisa)<div><dt class="text-gray-600">{{ __('event_profits.whole.'.$k) }}</dt><dd @class(['text-lg font-semibold tabular-nums', 'text-rose-700' => $paisa < 0])>{{ Money::signed($paisa) }}</dd></div>@endforeach</dl>
    @if ($by === 'event' && $report['best'])
        <ul class="mb-3 grid max-w-3xl gap-2 text-sm sm:grid-cols-2">@foreach (['best', 'worst'] as $k)<li><a href="{{ $report[$k]['url'] }}" class="card block !p-3 hover:border-emerald-300"><span class="text-gray-600">{{ __('event_profits.'.$k) }}</span><span class="flex justify-between gap-3 font-medium"><span class="min-w-0 break-words">{{ $report[$k]['name'] }}</span><span @class(['shrink-0 tabular-nums', 'text-rose-700' => $report[$k]['left'] < 0])>{{ Money::signed($report[$k]['left']) }}</span></span></a></li>@endforeach</ul>
    @endif
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('event_profits.help.'.$by) }}</p>
    @include('reports::partials.table', ['money' => true, 'empty' => __('event_profits.none')])
    <p class="max-w-3xl text-sm text-gray-600">{{ __('event_profits.not_in') }}</p>
</x-layouts.panel>
