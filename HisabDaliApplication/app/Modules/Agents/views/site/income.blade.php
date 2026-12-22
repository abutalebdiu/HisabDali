{{-- M19.07 The agent's fees by day and month (/agent/income). Needs $agent, $month, $months, $days, $cash. Added by hand (batch 17). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $monthText = fn (string $m) => Display::digits(substr($m, 5, 2).'-'.substr($m, 0, 4));
    $dayText = fn (string $d) => Display::digits(implode('-', array_reverse(explode('-', $d))));
@endphp
<x-layouts.site :title="__('agent_money.income.title')">
    <section class="mx-auto max-w-2xl px-4 py-6">
        <h1 class="mb-3 text-2xl font-bold text-gray-900">{{ __('agent_money.income.title') }}</h1>
        @include('agents::site._nav', ['here' => 'income'])
        <p class="mb-4 text-sm text-gray-600">{{ __('agent_money.income.intro') }}</p>
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('agent_money.income.days', ['month' => $monthText($month)]) }}</h2><a href="{{ route('agent.income.csv', ['month' => $month]) }}" class="btn-secondary">CSV</a></div>
        @foreach ([['rows' => $days, 'head' => 'day', 'text' => $dayText], ['rows' => $months, 'head' => 'month', 'text' => $monthText]] as $table)
            @if ($table['head'] === 'month')<h2 class="mt-6 mb-2 text-lg font-bold">{{ __('agent_money.income.months') }}</h2>@endif
            @if ($table['rows']->isEmpty())
                <p class="rounded-2xl border border-gray-200 bg-white p-4 text-sm text-gray-600 shadow-sm">{{ __('agent_money.income.none') }}</p>
            @else
                <div class="overflow-x-auto rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <table class="table">
                        <thead><tr><th>{{ __('agent_money.income.'.$table['head']) }}</th><th class="text-right">{{ __('agent_money.income.jobs') }}</th><th class="text-right">{{ __('agent_money.income.earned') }}</th><th class="text-right">{{ __('agent_money.income.paid') }}</th><th class="text-right">{{ __('agent_money.income.left') }}</th></tr></thead>
                        <tbody>
                            @foreach ($table['rows'] as $r)
                                <tr><td class="whitespace-nowrap">@if ($table['head'] === 'month')<a href="{{ route('agent.income', ['month' => $r->when]) }}" class="text-emerald-700 hover:underline">{{ $table['text']($r->when) }}</a>@else{{ $table['text']($r->when) }}@endif</td>
                                    <td class="text-right">{{ Display::number($r->jobs) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($r->earned) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($r->paid) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($r->earned - $r->paid) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endforeach
        <p class="mt-4 text-sm text-gray-600">{{ __('agent_jobs.home.cash') }}: {{ Money::show($cash) }}. <a href="{{ route('agent.money') }}" class="text-emerald-700 hover:underline">{{ __('agent_jobs.home.money') }}</a></p>
    </section>
</x-layouts.site>
