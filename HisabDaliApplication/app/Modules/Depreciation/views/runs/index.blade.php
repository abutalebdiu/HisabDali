{{-- M33.05 Periods that wait and periods that are written (/panel/depreciation/runs). Needs $waiting, $period, $runs. Added by hand (batch 25). --}}
@php use App\Modules\Depreciation\Support\Runs; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('depreciation.nav.runs')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('depreciation.nav.runs') }}</h1>
    <p class="mb-3 mt-1 text-sm text-gray-600">{{ __('depreciation.runs.intro_'.$period) }}</p>
    @include('depreciation::partials.nav', ['at' => 'runs'])
    @include('depreciation::partials.stuck')
    <section class="card mb-4" aria-labelledby="waits-title">
        <h2 id="waits-title" class="font-semibold">{{ __('depreciation.runs.waits') }}</h2>
        @if ($waiting['periods'] === [])<p class="mt-1 text-sm text-gray-600">{{ __('depreciation.runs.nothing') }}</p>
        @else
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($waiting['periods'] as $p)<li class="flex items-center justify-between gap-3 py-2"><span><span class="font-medium">{{ Runs::label($p['kind'], $p['starts_on'], $p['ends_on']) }}</span><span class="block text-xs text-gray-500">{{ trans_choice('depreciation.runs.assets', count($p['rows']), ['count' => Display::number(count($p['rows']))]) }}</span></span><span class="whitespace-nowrap">{{ Money::show($p['total']) }}</span></li>@endforeach</ul>
            @allowed('core.asset.depreciation.post')<a href="{{ route('panel.depreciation.runs.create') }}" class="btn-primary mt-2">{{ __('depreciation.see_and_post') }}</a>@endallowed
            @if (count($waiting['periods']) > 1)<p class="mt-2 text-xs text-gray-500">{{ __('depreciation.runs.oldest') }}</p>@endif
        @endif
    </section>
    <section class="card" aria-labelledby="done-title">
        <h2 id="done-title" class="font-semibold">{{ __('depreciation.runs.written') }}</h2>
        @if ($runs->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('depreciation.runs.none') }}</p>
        @else
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($runs as $run)<li class="flex items-center justify-between gap-3 py-2"><a href="{{ route('panel.depreciation.runs.show', $run) }}" class="min-w-0 hover:underline"><span class="font-medium">{{ Runs::label($run->period_kind, $run->starts_on->toDateString(), $run->ends_on->toDateString()) }}</span><span class="block text-xs text-gray-500">{{ trans_choice('depreciation.runs.assets', $run->lines_count, ['count' => Display::number($run->lines_count)]) }}@if ($run->voucher) · {{ $run->voucher->number }}@endif @if ($run->isUndone()) · {{ __('depreciation.runs.undone') }}@endif</span></a><span @class(['whitespace-nowrap', 'text-gray-400 line-through' => $run->isUndone()])>{{ Money::show($run->total_paisa) }}</span></li>@endforeach</ul>
            {{ $runs->links() }}
        @endif
    </section>
</x-layouts.panel>
