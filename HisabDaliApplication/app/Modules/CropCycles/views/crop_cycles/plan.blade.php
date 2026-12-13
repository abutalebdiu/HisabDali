{{--
    M06.01 Season plan (FR-M06.01-07): plots down, the three seasons of a
    crop year across; each cell lists its cycles or offers to start one
    (MSG-M06.01-09). Phones get one card per plot. Written by hand.
--}}
@php
    use App\Modules\CropCycles\Support\CropSeasons;
    use App\Modules\Operations\Support\StatusFlow;
    $seasonKeys = CropSeasons::KEYS;
    $view = 'plan';
    $canCreate = \App\Support\Access\Access::allows('agri.crop_cycle.cycle.create');
    $startFor = fn (string $s) => CropSeasons::window($s, $year)[0]->toDateString();
@endphp

<x-layouts.panel :title="__('crop_cycles.views.plan')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('crop_cycles.plan_title', ['year' => CropSeasons::yearLabel($year)]) }}</h1>
        <div class="flex gap-2">
            <a href="{{ route('panel.crop_cycles.index', ['view' => 'plan', 'year' => $year - 1]) }}" class="btn-secondary" aria-label="{{ CropSeasons::yearLabel($year - 1) }}">‹ {{ CropSeasons::yearLabel($year - 1) }}</a>
            <a href="{{ route('panel.crop_cycles.index', ['view' => 'plan', 'year' => $year + 1]) }}" class="btn-secondary" aria-label="{{ CropSeasons::yearLabel($year + 1) }}">{{ CropSeasons::yearLabel($year + 1) }} ›</a>
        </div>
    </div>

    @include('crop_cycles::crop_cycles._views')

    @if ($plots->isEmpty())
        <p class="card text-gray-600">{{ __('crop_cycles.msg.no_plot') }}</p>
    @else
        <div class="grid gap-3 sm:hidden">
            @foreach ($plots as $plotRow)
                <section class="card !p-4">
                    <h2 class="font-medium mb-2">{{ $plotRow->label() }}</h2>
                    @foreach ($seasonKeys as $s)
                        <div class="border-t border-gray-100 py-2 text-sm">
                            <p class="text-xs text-gray-500">{{ CropSeasons::label($s) }}</p>
                            @include('crop_cycles::crop_cycles._plan_cell', ['list' => $cycles->get($plotRow->getKey().'|'.$s, collect()), 'plotId' => $plotRow->getKey(), 's' => $s])
                        </div>
                    @endforeach
                </section>
            @endforeach
        </div>

        <div class="card !p-0 overflow-x-auto hidden sm:block">
            <table class="w-full text-sm">
                <thead class="text-left text-gray-500 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-2.5 font-normal">{{ __('crop_cycles.plan_plot') }}</th>
                        @foreach ($seasonKeys as $s)
                            <th class="px-4 py-2.5 font-normal">{{ CropSeasons::label($s) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plots as $plotRow)
                        <tr class="border-b border-gray-50 align-top">
                            <td class="px-4 py-2.5 font-medium">{{ $plotRow->label() }}</td>
                            @foreach ($seasonKeys as $s)
                                <td class="px-4 py-2.5">
                                    @include('crop_cycles::crop_cycles._plan_cell', ['list' => $cycles->get($plotRow->getKey().'|'.$s, collect()), 'plotId' => $plotRow->getKey(), 's' => $s])
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.panel>
