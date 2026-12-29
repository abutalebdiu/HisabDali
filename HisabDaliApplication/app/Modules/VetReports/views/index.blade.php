{{-- M78 Income and costs of a vet clinic (/panel/vet_report): a day, or a month by day. No name of an owner. Needs what VetReportController::index gives. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $line = 'flex justify-between gap-3 py-1.5'; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period])
    @if (! $period->error)
        <div class="mt-3 max-w-3xl space-y-4">
            <dl class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
                @foreach (['visits' => Display::number($total['clinic'] + $total['farm']), 'taken' => Money::signed($total['taken']), 'owed' => Money::show($owed)] + ($seesPay ? ['left' => Money::signed($total['left'])] : []) as $k => $v)<div class="card !p-3"><dt class="text-gray-600">{{ __('vet_report.top.'.$k) }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ $v }}</dd></div>@endforeach
            </dl>
            <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('vet_report.sum') }}</h2>
                <ul class="mt-1 divide-y divide-gray-100">
                    @foreach (['fees' => 1, 'goods' => 1, 'other' => 1, 'back' => -1, 'cost' => -1, 'spent' => -1] as $k => $sign)@if ($total[$k] !== 0 || in_array($k, ['fees', 'goods', 'spent'], true))<li class="{{ $line }}"><span>{{ __('vet_report.columns.'.$k) }}</span><span class="tabular-nums">{{ Money::signed($sign * $total[$k]) }}</span></li>@endif @endforeach
                    @if ($seesPay)<li class="{{ $line }} font-semibold"><span>{{ __('vet_report.top.left') }}</span><span class="tabular-nums">{{ Money::signed($total['left']) }}</span></li>@endif
                </ul>
                @if ($total['less'] !== 0)<p class="mt-2 text-gray-600">{{ __('vet_report.less', ['sum' => Money::show($total['less'])]) }}</p>@endif</section>
            <div class="grid gap-4 sm:grid-cols-2">
                <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('vet_report.places') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach (['clinic', 'farm'] as $k)<li class="{{ $line }}"><span>{{ __('vet_report.columns.'.$k) }}</span><span class="tabular-nums">{{ Display::number($total[$k]) }}</span></li>@endforeach</ul>
                    @if ($farms)<p class="mt-2"><a href="{{ route('panel.vet_report.farm') }}" class="btn-link !px-0">{{ __('vet_report.farm.title') }}</a></p>@endif</section>
                <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('vet_report.species') }}</h2>@if ($species === [])<p class="mt-1 text-gray-600">{{ __('vet_report.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100">@foreach ($species as $r)<li class="{{ $line }}"><span>{{ __('vet_animals.options.species.'.$r['species']) }}</span><span class="tabular-nums">{{ __('vet_report.visits', ['n' => Display::number($r['visits'])]) }}@if ($r['heads'] !== $r['visits']) · {{ __('vet_animals.heads', ['n' => Display::number($r['heads'])]) }}@endif</span></li>@endforeach</ul>@endif</section>
                <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('vet_report.columns.fees') }}</h2>@if ($kinds === [] && $rest === 0)<p class="mt-1 text-gray-600">{{ __('vet_report.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100">@foreach ($kinds as $kind => $r)<li class="{{ $line }}"><span>{{ __('vet_visits.lines.'.$kind) }} × {{ Display::quantity($r['n']) }}</span><span class="tabular-nums">{{ Money::show($r['sum']) }}</span></li>@endforeach @if ($rest !== 0)<li class="{{ $line }}"><span>{{ __('vet_report.rest') }}</span><span class="tabular-nums">{{ Money::signed($rest) }}</span></li>@endif</ul>@endif</section>
                <section class="card text-sm"><h2 class="text-base font-semibold">{{ __('vet_report.columns.goods') }}</h2>@if ($goods === [])<p class="mt-1 text-gray-600">{{ __('vet_report.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100">@foreach ($goods as $r)<li class="{{ $line }}"><span>{{ $r['name'] }} × {{ Display::quantity($r['qty']) }}</span><span class="tabular-nums">{{ Money::show($r['sum']) }}</span></li>@endforeach</ul>@endif</section>
                @foreach (['costs' => $costs, 'other' => $other] as $k => $sums)@if ($k === 'costs' || $sums !== [])<section class="card text-sm"><h2 class="text-base font-semibold">{{ __('vet_report.columns.'.($k === 'costs' ? 'spent' : 'other')) }}</h2>@if ($sums === [])<p class="mt-1 text-gray-600">{{ __('vet_report.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100">@foreach ($sums as $name => $paisa)<li class="{{ $line }}"><span>{{ $name }}</span><span class="tabular-nums">{{ Money::signed($paisa) }}</span></li>@endforeach</ul>@endif @if ($k === 'costs' && $cost)<p class="mt-2"><a href="{{ $cost }}" class="btn-link !px-0">+ {{ __('vet_report.write_cost') }}</a></p>@endif</section>@endif @endforeach
            </div>
            @unless ($oneDay)<section><h2 class="mb-2 font-semibold">{{ __('vet_report.days') }}</h2>@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true, 'empty' => __('vet_report.none')])</section>@endunless
            <p class="text-xs text-gray-600">{{ __('vet_report.help') }}@unless ($seesPay) {{ __('vet_report.no_pay') }}@endunless</p>
        </div>
    @endif
</x-layouts.panel>
