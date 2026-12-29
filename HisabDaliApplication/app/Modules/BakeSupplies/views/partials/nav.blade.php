{{-- M67.04 The tabs of the round. $at: round, outlets, money or report. Added by hand (batch 40). --}}
@php $may = \App\Support\Access\Access::allows('commerce.bakery.supply.view'); $tabs = ['round' => ['panel.bake_supplies.index', true], 'outlets' => ['panel.bake_outlets.index', $may], 'money' => ['panel.bake_supplies.money', $may && \App\Support\Access\Access::allows('core.sales.collection.create')], 'report' => ['panel.bake_supplies.report', $may]]; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('bake_supplies.title') }}">
    @foreach ($tabs as $key => [$route, $on])@continue (! $on)<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('bake_supplies.nav.'.$key) }}</a>@endforeach
</nav>
