{{-- M46.04 Links between the pages of paper and ink. Needs $at (list, uses, report, costs, prices). Added by hand (batch 29). --}}
@php
    use App\Support\Access\Access;
    $links = ['list' => 'panel.press_stock.index', 'uses' => 'panel.press_stock.uses.index', 'report' => 'panel.press_stock.report'] + (Access::allows('service.press.estimate.cost') ? ['costs' => 'panel.press_costs.index'] : []) + (Access::allows('service.press.rate.manage') ? ['prices' => 'panel.press_stock.prices'] : []);
@endphp
@include('press_rates::partials.nav', ['at' => 'stock'])
<nav class="mb-4 flex flex-wrap gap-x-4 gap-y-1 text-sm print:hidden" aria-label="{{ __('press_stock.title') }}">@foreach ($links as $key => $route)<a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['py-1', 'border-b-2 border-emerald-600 font-medium text-emerald-800' => $key === $at, 'text-gray-600 hover:underline' => $key !== $at])>{{ __('press_stock.nav.'.$key) }}</a>@endforeach</nav>
