{{-- M85.05 Month by month: rounds, spawn and fry made, sold, dead, moved, and money for who may see it. No profit by round (M85.06). Needs $months, $period, $money. Added by hand (batch 47). --}}
@php
    use App\Modules\Hatchery\Support\HatchFigures; use App\Modules\Hatchery\Support\HatchPapers; use App\Modules\Hatchery\Support\HatchWords; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $sums = ['cost', 'brood_cost', 'income', 'brood_income']; $say = fn (string $k, int $n) => in_array($k, $sums, true) ? Money::show($n) : (str_starts_with($k, 'spawn_') ? HatchWords::qty($n, 'gram') : (str_starts_with($k, 'fry_') ? HatchWords::qty($n, 'piece') : Display::number($n)));
    $label = fn (string $k) => preg_replace('/ \((কেজি|kg)\)$/u', '', __('hatchery.columns.'.$k));
@endphp
<x-layouts.panel :title="__('hatchery.report')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('hatchery.report') }}</h1>
    @include('hatchery::partials.nav', ['at' => 'report'])
    @include('mill_runs::partials.period', ['url' => route('panel.hatchery.report'), 'keep' => []])
    @if ($months === [])<p class="card max-w-xl text-gray-600">{{ __('hatchery.none_report') }}</p>
    @else
        @foreach ((count($months) > 1 ? ['' => HatchFigures::all($months)] : []) + $months as $month => $r)
            <section class="card mb-3 max-w-3xl text-sm" aria-label="{{ $month === '' ? __('hatchery.all') : HatchPapers::month($month) }}"><h2 class="mb-2 text-base font-semibold">{{ $month === '' ? __('hatchery.all') : HatchPapers::month($month) }}</h2>
                <dl class="grid grid-cols-2 gap-x-6 gap-y-1">@foreach ([...HatchFigures::COLUMNS, ...($money ? $sums : [])] as $k)@if (($r[$k] ?? 0) !== 0)<div class="contents"><dt class="text-gray-600">{{ $label($k) }}</dt><dd class="text-right font-medium">{{ $say($k, $r[$k]) }}</dd></div>@endif @endforeach</dl></section>
        @endforeach
        @include('hatchery::partials.papers', ['what' => 'report', 'keep' => $period->query()])
    @endif
</x-layouts.panel>
