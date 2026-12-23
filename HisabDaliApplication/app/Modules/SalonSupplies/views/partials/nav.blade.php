{{-- M42.05 Links between the pages of cosmetics. Needs $at (uses, services, report). Added by hand (batch 26). --}}
@php use App\Support\Access\Access; $links = ['uses' => 'panel.salon_supplies.index', 'services' => 'panel.salon_supplies.services', 'report' => 'panel.salon_supplies.report'] + (Access::allows('core.inventory.stock.view') ? ['stock' => 'panel.stock.index'] : []) + (Access::allows('core.inventory.lot.view') ? ['expiry' => 'panel.lots.alerts'] : []); @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('salon_supplies.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('salon_supplies.nav.'.$key) }}</a>
    @endforeach
</nav>
