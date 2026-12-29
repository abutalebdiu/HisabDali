{{-- M77.04 Links between the pages of reagents. Needs $at (list, uses, tests, report). Added by hand (batch 45). --}}
@php use App\Support\Access\Access; $links = ['list' => 'panel.diag_reagents.index', 'uses' => 'panel.diag_reagents.uses', 'tests' => 'panel.diag_reagents.tests', 'report' => 'panel.diag_reagents.report'] + (Access::allows('core.inventory.lot.view') ? ['alerts' => 'panel.lots.alerts'] : []); @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('diag_reagents.title') }}">
    @foreach ($links as $key => $route)<a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('diag_reagents.nav.'.$key) }}</a>@endforeach
</nav>
