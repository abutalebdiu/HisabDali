{{-- M59.03 The weights of one animal on its page: how much it grew, a little line, each weighing. Needs $unit. Added by hand (batch 36). --}}
@php
    use App\Modules\FatWeights\Support\Weights; use App\Modules\FatWeights\Support\WeightSheet; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; use Carbon\CarbonImmutable;
    $fwList = Weights::series(CurrentBusiness::get(), [(string) $unit->getKey()])[(string) $unit->getKey()]; $fwAll = Weights::figures($fwList); $fwStep = Weights::step($fwList); $fwLine = WeightSheet::line($fwList); $fwN = fn ($v) => Display::quantity($v);
@endphp
<section class="card mb-4" aria-labelledby="weights-title">
    <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="weights-title" class="font-semibold">{{ __('fat_weights.title') }}</h2>@if ($unit->asset->isActive() && Access::allows('agri.livestock.record.create'))<a class="btn-link !px-0 text-sm" href="{{ route('panel.fat_weights.index') }}">{{ __('fat_weights.write') }}</a>@endif</div>
    @if ($fwList === [])<p class="mt-1 text-sm text-gray-600">{{ __('fat_weights.not_yet') }}</p>
    @else
        @if ($fwAll['gain'] !== null)<p class="mt-1 text-sm">{{ __('fat_weights.since', ['n' => $fwN($fwAll['gain']), 'days' => Display::number($fwAll['days']), 'day' => $fwN($fwAll['per_day'])]) }}@if (in_array(true, Weights::estimates($fwList), true)) {{ __('fat_weights.look.about') }}@endif</p>@endif
        @if ($fwStep && count($fwList) > 2)<p class="text-sm">{{ __($fwStep['gain'] < 0 ? 'fat_weights.step_less' : 'fat_weights.step', ['n' => $fwN(abs($fwStep['gain'])), 'days' => Display::number($fwStep['days'])]) }}</p>@endif
        @if ($fwLine !== '')<svg viewBox="0 0 100 40" preserveAspectRatio="none" class="mt-2 h-24 w-full max-w-xl text-emerald-700" role="img" aria-label="{{ __('fat_weights.line', ['first' => $fwN($fwAll['first']), 'last' => $fwN($fwAll['last'])]) }}"><polyline points="{{ $fwLine }}" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" /></svg>@endif
        <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach (array_reverse($fwList) as $w)<li class="flex justify-between gap-3 py-2"><span>{{ Display::date(CarbonImmutable::parse($w['on'])) }} <span class="text-gray-600">{{ $w['from'] === 'weight' ? '' : __('fat_weights.froms.'.$w['from']) }}</span></span><span>{{ __('fat_weights.kg', ['n' => $fwN($w['kg'])]) }}@if ($w['how']) <span class="text-gray-600">({{ __('fat_weights.hows.'.$w['how']) }})</span>@endif</span></li>@endforeach</ul>
    @endif
</section>
