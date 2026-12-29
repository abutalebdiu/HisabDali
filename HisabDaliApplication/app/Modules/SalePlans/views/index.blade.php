{{-- M63.05 Instalments of customers (/panel/sale_plans?tab=…&q=…). Needs $plans, $money (by plan), $sums, $words, $tab, $tabs. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\UsedPhones\Support\UsedBook; use App\Support\Display; @endphp
<x-layouts.panel :title="__('sale_plans.title')">
    @include('sale_plans::partials.nav', ['at' => 'list'])
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('sale_plans.title') }}</h1>
        @if (\App\Modules\SalePlans\Support\PlanShop::may('manage'))<a href="{{ route('panel.sale_plans.create') }}" class="btn-primary !py-3">+ {{ __('sale_plans.new') }}</a>@endif</div>
    <dl class="mb-4 grid max-w-3xl grid-cols-2 gap-2 sm:grid-cols-4">@foreach (['late', 'today', 'soon', 'open'] as $k)<div class="card !p-3"><dt class="text-sm text-gray-600">{{ __('sale_plans.sums.'.$k) }}</dt><dd @class(['font-semibold', 'text-rose-700' => $k === 'late' && $sums[$k] > 0])>{{ Money::show($sums[$k]) }}</dd></div>@endforeach</dl>
    <form method="GET" action="{{ route('panel.sale_plans.index') }}" class="mb-3 flex max-w-xl gap-2" role="search"><input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('sale_plans.search') }}" aria-label="{{ __('sale_plans.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($words !== '')<p class="mb-3 text-sm">{{ __('sale_plans.found', ['q' => $words]) }} · <a href="{{ route('panel.sale_plans.index') }}" class="btn-link !px-0">{{ __('ui.clear') }}</a></p>
    @else<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('sale_plans.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.sale_plans.index', ['tab' => $one]) }}" @if ($one === $tab) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-gray-800 text-white' => $one === $tab, 'bg-gray-100 text-gray-700' => $one !== $tab])>{{ __('sale_plans.tabs.'.$one) }}</a>@endforeach</nav>@endif
    @if ($plans->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $words === '' ? __('sale_plans.none.'.$tab) : __('sale_plans.not_found') }}</p>
    @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($plans as $plan)
        @php $m = $money[(string) $plan->getKey()]; $next = $m['next']; @endphp
        <li><a href="{{ route('panel.sale_plans.show', $plan) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
            <span class="min-w-0"><span class="block font-medium">{{ $plan->party->name }}</span><span class="block text-sm text-gray-600">{{ $plan->sale->number }}@if ($next) · {{ __('sale_plans.nth', ['no' => Display::number($next['no']), 'of' => Display::number(count($m['rows']))]) }}@endif</span>
                @if ($next)<span @class(['block text-sm', 'font-medium text-rose-700' => $next['state'] === 'late', 'text-gray-600' => $next['state'] !== 'late'])>{{ UsedBook::day($next['due_on']) }} · {{ __('sale_plans.row_states.'.$next['state'], ['n' => Display::number(max(0, $next['days']))]) }}</span>@else<span class="block text-sm text-gray-600">{{ __('sale_plans.states.'.$plan->state) }}</span>@endif</span>
            <span class="shrink-0 text-right">@if ($next)<span class="block font-semibold">{{ Money::show($next['left']) }}</span>@endif<span class="block text-sm text-gray-600">{{ __('sale_plans.left', ['sum' => Money::show($m['open'])]) }}</span></span></a></li>
    @endforeach</ul>@endif
</x-layouts.panel>
