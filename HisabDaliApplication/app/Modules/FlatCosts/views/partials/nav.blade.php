{{-- M50.03 The pages of costs. Needs $at (index, ask, meters). Added by hand (batch 31). --}}
@php
    use App\Support\Access\Access; use Illuminate\Support\Facades\Route; $ask = Access::allows('community.building.charge.manage');
    $pages = array_filter(['panel.flat_costs.index' => 'index', 'panel.building_works.index' => 'works', 'panel.flat_costs.ask' => $ask ? 'ask' : null, 'panel.flat_costs.meters' => $ask && Access::allows('core.ledger.meter.view') ? 'meters' : null]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('flat_costs.title') }}">
    @foreach ($pages as $name => $key) @continue(! Route::has($name))
        <a href="{{ route($name) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('flat_costs.nav.'.$key) }}</a>
    @endforeach
</nav>
