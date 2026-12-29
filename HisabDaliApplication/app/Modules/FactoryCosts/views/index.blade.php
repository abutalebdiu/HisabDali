{{-- M70.04 "পণ্য ধরে খরচ": what one piece of each product costs, what names no order, and how that is shared. Needs $r (ProductCosts::report), $period, $mayRecord, $formats. Written by hand (batch 42). --}}
@php
    use App\Modules\CoreReports\Support\Fmt; use App\Modules\FactoryCosts\Support\ProductCosts; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $days = $period === null ? ['period' => 'all'] : $period->query(); $c = $r['common']; $has = $r['pool'] !== 0 || $c['kinds'] !== [] || $c['unrated'] > 0;
@endphp
<x-layouts.panel :title="__('factory_costs.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('factory_costs.title') }}</h1>
    @include('factory_costs::partials.nav', ['at' => 'products'])
    @if ($mayRecord)@include('factory_costs::partials.buttons')@endif
    @include('factory_costs::partials.period', ['url' => route('panel.factory_costs.index')])
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.factory_costs.index', $days + ['export' => $f])])
    @if ($r['products'] === [] && ! $has)<p class="card max-w-3xl text-gray-600">{{ __('factory_costs.none') }}</p>@endif
    <div class="max-w-3xl space-y-3">
        @foreach ($r['products'] as $x) @php $unit = $x['item']->unitSymbol(); @endphp
            <section class="card"><div class="flex items-start justify-between gap-3"><div class="min-w-0"><h2 class="font-semibold"><a class="underline decoration-gray-300" href="{{ route('panel.factory_costs.show', [$x['item']->id] + ($period === null ? [] : $days)) }}">{{ $x['item']->name }}</a></h2><p class="text-sm text-gray-600">{{ __('factory_costs.made', ['qty' => Fmt::qty($x['good'], $unit)]) }}</p></div>
                @if ($x['one'] !== null)<p class="shrink-0 text-right"><span class="block text-xs text-gray-600">{{ __('factory_costs.one', ['unit' => $unit]) }}</span><span class="text-xl font-semibold tabular-nums">{{ Money::show($x['one']) }}</span></p>@endif</div>
                @if ($x['one'] === null)<p class="text-sm text-amber-800">{{ __('factory_costs.no_good') }}</p>@endif
                <details class="mt-1"><summary class="cursor-pointer text-sm text-emerald-700">{{ __('factory_costs.parts.total') }}: {{ Money::signed($x['total']) }}</summary>@include('factory_costs::partials.parts', ['c' => $x])</details></section>
        @endforeach
        @if ($has)
            <section class="card text-sm"><h2 class="font-semibold">{{ __('factory_costs.common.title') }}</h2><p class="text-gray-600">{{ __('factory_costs.common.help') }}</p>
                <dl class="mt-1 divide-y divide-gray-100">
                    @foreach (['wages', 'open', 'hand'] as $k)@if ($c[$k] !== 0)<div class="flex justify-between gap-3 py-1.5"><dt>{{ __('factory_costs.common.'.$k) }}</dt><dd class="tabular-nums">{{ Money::signed($c[$k]) }}</dd></div>@endif @endforeach
                    @foreach ($c['kinds'] as $k => $v)<div class="flex justify-between gap-3 py-1.5"><dt>{{ __('factory_costs.kinds.'.$k) }}</dt><dd class="tabular-nums">{{ Money::signed($v) }}</dd></div>@endforeach
                    <div class="flex justify-between gap-3 py-1.5 font-semibold"><dt>{{ __('factory_costs.parts.total') }}</dt><dd class="tabular-nums">{{ Money::signed($r['pool']) }}</dd></div>
                </dl>
                @if ($c['unrated'] > 0)<p class="text-amber-800">{{ __('factory_costs.unrated', ['n' => Display::number($c['unrated'])]) }}</p>@endif
                <p class="mt-1">{{ __('factory_costs.common.'.($r['share'] === ProductCosts::NONE ? 'left' : ($r['shared'] === $r['pool'] ? 'done' : 'nobody'))) }}</p><p class="help">{{ __('factory_costs.common.days') }}</p></section>
        @endif
        @if ($r['products'] !== [] || $has)<p class="flex justify-between border-t border-gray-300 px-4 pt-2 text-lg font-semibold"><span>{{ __('factory_costs.total') }}</span><span class="tabular-nums">{{ Money::signed($r['sums']['total'] + $r['pool'] - $r['shared']) }}</span></p>@endif
        @if ($mayRecord)
            <details class="card text-sm print:hidden" @error('share') open @enderror><summary class="cursor-pointer font-medium">{{ __('factory_costs.sharing.title') }}: {{ __('factory_costs.sharing.'.$r['share']) }}</summary>
                <form method="POST" action="{{ route('panel.factory_costs.sharing') }}" class="mt-2 space-y-2">@csrf @foreach (ProductCosts::SHARES as $s)<label class="flex min-h-11 items-center gap-2"><input type="radio" name="share" value="{{ $s }}" class="h-5 w-5" @checked($s === $r['share'])> {{ __('factory_costs.sharing.'.$s) }}</label>@endforeach @error('share')<p class="error">{{ $message }}</p>@enderror<p class="help">{{ __('factory_costs.sharing.help') }}</p><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>
        @endif
        <div class="space-y-1 text-sm text-gray-600"><p>{{ __('factory_costs.twice') }}</p><p>{{ __('factory_costs.help') }}</p>@if ($r['elsewhere'] !== 0)<p>{{ __('factory_costs.elsewhere', ['sum' => Money::signed($r['elsewhere'])]) }}</p>@endif</div>
    </div>
</x-layouts.panel>
