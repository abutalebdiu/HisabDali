{{-- M61 The tabs of a cold storage. $at: lots, outs, rents, rooms, seasons, advances, costs, licences or settings (what the business does; only here when it does not mill). Added by hand (batch 37). --}}
@php
    use App\Support\Access\Access;
    $tabs = [
        'lots' => ['panel.cold_lots.index', 'agri.rice_mill.storage.view'], 'outs' => ['panel.cold_outs.index', 'agri.rice_mill.storage.view'], 'rents' => ['panel.cold_rents.index', 'agri.rice_mill.rent.view'],
        'rooms' => ['panel.cold_rooms.index', 'agri.rice_mill.storage.view'], 'seasons' => ['panel.cold_seasons.index', 'agri.rice_mill.storage.view'], 'advances' => ['panel.sack_advances.index', 'agri.rice_mill.advance.view'],
        'costs' => ['panel.mill_costs.index', 'agri.rice_mill.cost.view'], 'licences' => ['panel.licences.index', 'core.document.document.view'],
    ] + (\App\Modules\MillRuns\Support\MillKinds::does(\App\Support\Access\CurrentBusiness::get(), 'mill') ? [] : ['settings' => ['panel.mill_settings.edit', 'agri.rice_mill.mill.manage']]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('cold_lots.nav.label') }}">
    @foreach ($tabs as $key => [$route, $may])
        @if (Route::has($route) && Access::allows($may))<a href="{{ route($route) }}" @if (($at ?? null) === $key) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? null) === $key, 'border-gray-200 bg-white text-gray-600' => ($at ?? null) !== $key])>{{ __('cold_lots.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
