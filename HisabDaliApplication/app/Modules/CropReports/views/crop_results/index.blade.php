{{--
    M23.01 RPT-11 "ফসলের খরচ ও ফলন" (PG-A56 on the web, PG-W19 tab). Added by hand (a report, no hisab:crud
    definition). Filters of M08.04 (crop year, season, crop, plot, status) with "একসাথে দেখুন" (cycle, crop,
    plot, season, crop year), export buttons for the formats the user may export, the registry's shared table
    (phone cards + wide table) with the total row, and the notes under the table (factor line, running mark,
    farm cost not on any crop). Money columns only for core.ledger.ledger.view (FR-M08.04-17).
--}}
@php
    use App\Support\Display;
    use App\Modules\CropCycles\Support\CropSeasons;
    $base = array_filter([
        'group_by' => $f['group_by'],
        'crop_year' => $f['crop_year'] ?? 'all',
        'season' => $f['season'],
        'crop_id' => $f['crop_id'],
        'asset_id' => $f['asset_id'],
    ], fn ($v) => $v !== null && $v !== '');
    $query = fn (array $over = []) => array_merge($base, ['status' => $f['statuses']], $f['group_by'] === 'crop_year' ? ['years' => $f['years']] : [], $over);
@endphp
<x-layouts.panel :title="__('crop_reports.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ __('crop_reports.title') }}</h1>
            <p class="text-sm text-gray-600">{{ $business->name }} · {{ __('crop_reports.as_of', ['time' => Display::digits($asOf->format('d-m-Y H:i'))]) }}</p>
        </div>
        @if ($formats !== [])
            <div class="flex flex-wrap gap-2">
                @foreach ($formats as $fmt)
                    <a href="{{ route('panel.reports.crop_results', $query(['export' => $fmt])) }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'download', 'class' => 'h-4 w-4']) {{ __('crop_reports.export.'.$fmt) }}</a>
                @endforeach
            </div>
        @endif
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('crop_reports.intro') }}</p>

    @if (session('error'))
        <p class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ session('error') }}</p>
    @endif

    @unless ($money)
        <p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('crop_reports.quantities_only') }}</p>
    @endunless

    {{-- "একসাথে দেখুন" chips --}}
    <nav class="flex gap-2 overflow-x-auto pb-1 mb-3" aria-label="{{ __('crop_reports.group_by_label') }}">
        @foreach ($groups as $g)
            <a href="{{ route('panel.reports.crop_results', $query(['group_by' => $g])) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $f['group_by'] === $g, 'border-gray-200 text-gray-700' => $f['group_by'] !== $g])>{{ __('crop_reports.group_by.'.$g) }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('panel.reports.crop_results') }}" class="card mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <input type="hidden" name="group_by" value="{{ $f['group_by'] }}">

        @if ($f['group_by'] === 'crop_year')
            <fieldset class="sm:col-span-2 lg:col-span-4">
                <legend class="label">{{ __('crop_reports.filters.years') }}</legend>
                <div class="flex flex-wrap gap-3">
                    @foreach ($years as $y)
                        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="years[]" value="{{ $y }}" @checked(in_array($y, $f['years'], true))> {{ CropSeasons::yearLabel($y) }}</label>
                    @endforeach
                </div>
            </fieldset>
        @else
            <div>
                <label for="crop_year" class="label">{{ __('crop_reports.filters.crop_year') }}</label>
                <select id="crop_year" name="crop_year" class="input">
                    <option value="all" @selected($f['crop_year'] === null)>{{ __('crop_reports.filters.all_years') }}</option>
                    @foreach ($years as $y)
                        <option value="{{ $y }}" @selected($f['crop_year'] === $y)>{{ CropSeasons::yearLabel($y) }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div>
            <label for="season" class="label">{{ __('crop_reports.filters.season') }}</label>
            <select id="season" name="season" class="input">
                <option value="">{{ __('crop_reports.filters.all_seasons') }}</option>
                @foreach ($seasons as $key => $label)
                    <option value="{{ $key }}" @selected($f['season'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="crop_id" class="label">{{ __('crop_reports.filters.crop') }}</label>
            <select id="crop_id" name="crop_id" class="input">
                <option value="">{{ __('crop_reports.filters.all_crops') }}</option>
                @foreach ($crops as $id => $label)
                    <option value="{{ $id }}" @selected($f['crop_id'] === $id)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="asset_id" class="label">{{ __('crop_reports.filters.plot') }}</label>
            <select id="asset_id" name="asset_id" class="input">
                <option value="">{{ __('crop_reports.filters.all_plots') }}</option>
                @foreach ($plots as $id => $label)
                    <option value="{{ $id }}" @selected($f['asset_id'] === $id)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <fieldset class="sm:col-span-2 lg:col-span-3">
            <legend class="label">{{ __('crop_reports.filters.status') }}</legend>
            <div class="flex flex-wrap gap-3">
                @foreach (\App\Modules\CropReports\Support\CropResults::statuses() as $status)
                    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="status[]" value="{{ $status }}" @checked(in_array($status, $f['statuses'], true))> {{ __('operations.status.'.$status) }}</label>
                @endforeach
            </div>
        </fieldset>
        <div class="flex items-end">
            <button type="submit" class="btn-primary w-full">{{ __('crop_reports.filters.show') }}</button>
        </div>
    </form>

    @if ($table['empty'])
        <p class="card text-gray-600">{{ __('crop_reports.msg.empty') }}</p>
    @else
        @include('reports::partials.table', ['columns' => $table['columns'], 'rows' => $table['rows'], 'totals' => $table['totals'], 'money' => $money])

        @if ($f['group_by'] === 'cycle')
            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                <span class="text-gray-600">{{ __('crop_reports.open_cycles') }}:</span>
                @foreach ($cycles as $cy)
                    <a href="{{ route('panel.crop_cycles.show', $cy['id']) }}" class="rounded-full border border-gray-200 px-3 py-1 text-emerald-700 hover:bg-emerald-50">{{ $cy['code'] }}</a>
                @endforeach
            </div>
        @endif
    @endif

    @if ($table['notes'] !== [])
        <ul class="mt-4 space-y-1 text-sm text-gray-600">
            @foreach ($table['notes'] as $note)
                <li>{{ $note }}</li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
