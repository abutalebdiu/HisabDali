{{-- M55.06 On the page of a house or a unit: its repairs, costs and taxes. Needs $place (id of the asset), $house (id of the house), $active. Included by Properties. Added by hand (batch 34). --}}
@php use App\Support\Access\Access; $record = Access::allows('home.rent.repair.record') && $active; $view = Access::allows('home.rent.repair.view'); $unit = $place !== $house; @endphp
@if ($view || Access::allows('home.rent.tax.view') || Access::allows('home.rent.report.view'))
    <section class="card"><h2 class="font-semibold">{{ __('rent_repairs.nav.repairs') }}, {{ __('rent_repairs.nav.costs') }}</h2>
        <p class="mt-2 flex flex-wrap gap-2">
            @if ($record)<a href="{{ route('panel.rent_repairs.create', ['place' => $place]) }}" class="btn-secondary">+ {{ __('rent_repairs.singular') }}</a><a href="{{ route('panel.rent_costs.create', ['place' => $place]) }}" class="btn-secondary">+ {{ __('rent_costs.add') }}</a>@endif
            @if (! $unit && $view)<a href="{{ route('panel.rent_repairs.index', ['house' => $house]) }}" class="btn-link">{{ __('rent_repairs.nav.repairs') }}</a><a href="{{ route('panel.rent_costs.index', ['house' => $house]) }}" class="btn-link">{{ __('rent_repairs.nav.costs') }}</a>@endif
            @if (! $unit)@allowed('home.rent.tax.view')<a href="{{ route('panel.rent_taxes.index') }}" class="btn-link">{{ __('rent_repairs.nav.taxes') }}</a>@endallowed @allowed('home.rent.report.view')<a href="{{ route('panel.rent_profit.index') }}" class="btn-link">{{ __('rent_repairs.nav.profit') }}</a>@endallowed @endif
        </p></section>
@endif
