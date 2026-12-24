{{-- M49.05 Head of the pages of one year: the way back, the year, the steps. Needs $year, $at (show, keep, way, parts, agree). Added by hand (batch 31). --}}
@php $steps = ['show', 'keep', 'way', 'parts', 'agree']; $here = array_search($at, $steps, true); @endphp
<p class="mb-1 text-sm"><a href="{{ route('panel.coop_profit.index') }}" class="btn-link !px-0">← {{ __('coop_profit.title') }}</a></p>
<h1 class="text-xl font-semibold sm:text-2xl">{{ __('coop_profit.title') }}: {{ __('coop_profit.year', ['year' => \App\Support\Display::digits($year['name'])]) }}</h1>
<ol class="my-3 flex gap-2 overflow-x-auto pb-1 text-sm" aria-label="{{ __('coop_profit.steps.label') }}">
    @foreach ($steps as $i => $step)<li @if ($i === $here) aria-current="step" @endif @class(['shrink-0 rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $i === $here, 'border-gray-200 text-gray-700' => $i < $here, 'border-gray-100 text-gray-400' => $i > $here])>@if ($i < $here && ($may ?? true))<a href="{{ route('panel.coop_profit.'.$step, $year['starts_on']) }}">{{ __('coop_profit.steps.'.$step) }}</a>@else{{ __('coop_profit.steps.'.$step) }}@endif</li>@endforeach
</ol>
