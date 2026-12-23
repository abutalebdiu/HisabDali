{{-- M23.07 The months with a budget, newest first (/panel/budgets/months). Needs $months (paginator of MonthList rows). Added by hand (batch 23). --}}
@php use App\Modules\Budgets\Support\Months; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('budgets.months')">
    <a href="{{ route('panel.budgets.index') }}" class="btn-link !px-0 text-sm">← {{ __('budgets.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('budgets.months') }}</h1>
    @if ($months->isEmpty())
        <p class="card text-gray-600">{{ __('budgets.no_months') }}</p>
    @else
        <ul class="grid gap-3">
            @foreach ($months as $m)
                <li class="card">
                    <a href="{{ route('panel.budgets.index', ['month' => $m['month']]) }}" class="flex items-baseline justify-between gap-3 hover:underline">
                        <strong>{{ Months::label($m['month']) }}</strong>
                        <span @class(['font-semibold', 'text-red-700' => $m['state'] === 'second', 'text-amber-700' => $m['state'] === 'first'])>{{ Display::number($m['percent']) }}%</span>
                    </a>
                    <p class="mt-1 text-sm text-gray-600">{{ __('budgets.used_of', ['used' => Money::signed($m['used']), 'limit' => Money::show($m['limit'])]) }} · {{ __($m['left'] < 0 ? 'budgets.too_much' : 'budgets.left', ['amount' => Money::show(abs($m['left']))]) }}</p>
                    <p class="text-xs text-gray-500">{{ __($m['whole'] ? 'budgets.month_whole' : 'budgets.month_headings', ['count' => Display::number($m['headings'])]) }}@if ($m['over'] > 0) · <span class="text-red-700">{{ __('budgets.month_over', ['count' => Display::number($m['over'])]) }}</span>@endif</p>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $months->links() }}</div>
    @endif
</x-layouts.panel>
