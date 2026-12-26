{{-- M59.01 Lots of animals: list. Generated with hisab:crud, changed by hand (batch 36). --}}
<x-layouts.panel :title="__('fat_lots.title')">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-xl font-semibold">{{ __('fat_lots.title') }}</h1>
        @allowed('agri.livestock.unit.manage')
        <a href="{{ route('panel.fat_lots.create') }}" class="btn-primary">+ {{ __('ui.add_new', ['item' => __('fat_lots.singular')]) }}</a>
        @endallowed
    </div>

    @include('fat_cattle::partials.nav', ['at' => 'cattle'])

    <form method="GET" action="{{ route('panel.fat_lots.index') }}" class="flex gap-2 mb-4" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('ui.search_placeholder') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')
            <a href="{{ route('panel.fat_lots.index') }}" class="btn-link">{{ __('ui.clear') }}</a>
        @endif
    </form>

    @if ($fatLots->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('ui.empty', ['item' => __('fat_lots.singular')]) : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('fat_lots.fields.name') }}</th>
                        <th>{{ __('fat_lots.fields.starts_on') }}</th>
                        <th>{{ __('fat_lots.fields.sell_on') }}</th>
                        <th class="text-right">{{ __('fat_lots.animals') }}</th>
                        <th class="text-right">{{ __('ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($fatLots as $fatLot)
                        <tr>
                            <td>{{ $fatLot->name }}</td>
                            <td>{{ \App\Support\Display::date($fatLot->starts_on) }}</td>
                            <td>{{ \App\Support\Display::date($fatLot->sell_on) }}</td>
                            <td class="text-right"><a class="hover:underline" href="{{ route('panel.fat_cattle.index', ['lot' => $fatLot->id]) }}">{{ \App\Support\Display::number($fatLot->animals_count) }}</a></td>
                            <td class="text-right whitespace-nowrap">
                                <a href="{{ route('panel.fat_lots.show', $fatLot) }}" class="btn-link">{{ __('ui.view') }}</a>
                                @allowed('agri.livestock.unit.manage')
                                <a href="{{ route('panel.fat_lots.edit', $fatLot) }}" class="btn-link">{{ __('ui.edit') }}</a>
                                @endallowed
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $fatLots->links() }}</div>
    @endif
</x-layouts.panel>
