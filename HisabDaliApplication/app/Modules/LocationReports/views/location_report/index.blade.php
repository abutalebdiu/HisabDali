{{--
    M23.04 RPT-15 Location-wise platform report (PG-D22). Added by hand (a report page, no hisab:crud definition).
    Filters (period kind and period, business type, metrics, crop), the area path (Bangladesh → division →
    district → upazila), one row per area one level below with sub-rows per crop for crop metrics, the parent
    total, CSV / Excel export, the time of the last rebuild. Cells of fewer than report.location_min_businesses
    businesses show "<৫". No business or person names and no money (MSG-M23.04-03).
--}}
@php
    use App\Support\Display;
    use App\Modules\LocationReports\Support\LocationMetrics;
    use App\Modules\LocationReports\Support\PlatformLocationReport as R;
    $min = $data['min'];
    $base = array_filter([
        'period_kind' => $f['period']['kind'],
        'period_key' => $f['period']['key'],
        'business_type' => $f['business_type'],
        'crop' => $f['crop'],
    ], fn ($v) => $v !== null && $v !== '');
    $query = fn (array $over = []) => array_merge($base, ['metrics' => $f['metrics']], array_filter(['parent' => $f['parent'] ? $f['parent_level'].':'.$f['parent']->getKey() : null]), $over);
    $hasDimMetric = collect($f['metrics'])->contains(fn ($m) => R::dimensional($m));
@endphp

<x-layouts.admin :title="__('location_reports.platform.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('location_reports.platform.title') }}</h1>
        <div class="flex flex-wrap gap-2">
            @foreach (['xlsx', 'csv'] as $fmt)
                <a href="{{ route('admin.location_report.index', $query(['export' => $fmt])) }}" class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('location_reports.export.'.$fmt) }}</a>
            @endforeach
        </div>
    </div>
    <p class="text-sm text-gray-600 mb-2 max-w-2xl">{{ __('location_reports.msg.no_names', ['min' => Display::number($min)]) }}</p>
    <p class="text-sm mb-4 {{ $data['stale'] ? 'text-amber-700' : 'text-gray-500' }}">
        @if ($data['stale'])
            {{ __('location_reports.msg.stale', ['time' => $data['computed_at'] ? Display::digits($data['computed_at']->format('d-m-Y H:i')) : '—']) }}
        @elseif ($data['computed_at'])
            {{ __('location_reports.platform.computed_at', ['time' => Display::digits($data['computed_at']->format('d-m-Y H:i'))]) }}
        @endif
    </p>

    @if (session('error'))
        <p class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800">{{ session('error') }}</p>
    @endif

    <form method="GET" action="{{ route('admin.location_report.index') }}" class="card mb-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        @if ($f['parent'])
            <input type="hidden" name="parent" value="{{ $f['parent_level'] }}:{{ $f['parent']->getKey() }}">
        @endif
        <div>
            <label for="period_kind" class="label">{{ __('location_reports.platform.period_kind') }}</label>
            <select id="period_kind" name="period_kind" class="input" onchange="this.form.period_key.value=''; this.form.submit()">
                @foreach ($kinds as $kind)
                    <option value="{{ $kind }}" @selected($f['period']['kind'] === $kind)>{{ __('location_reports.platform.kinds.'.$kind) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="period_key" class="label">{{ __('location_reports.platform.period') }}</label>
            <select id="period_key" name="period_key" class="input">
                @foreach ($periodOptions as $key => $label)
                    <option value="{{ $key }}" @selected($f['period']['key'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="business_type" class="label">{{ __('location_reports.platform.business_type') }}</label>
            <select id="business_type" name="business_type" class="input">
                <option value="">{{ __('location_reports.platform.all_types') }}</option>
                @foreach ($businessTypes as $key => $label)
                    <option value="{{ $key }}" @selected($f['business_type'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="crop" class="label">{{ __('location_reports.platform.crop') }}</label>
            <select id="crop" name="crop" class="input">
                <option value="">{{ __('location_reports.platform.all_crops') }}</option>
                @foreach ($crops as $id => $label)
                    <option value="{{ $id }}" @selected($f['crop'] === $id)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <fieldset class="sm:col-span-2 lg:col-span-3">
            <legend class="label">{{ __('location_reports.platform.metrics') }}</legend>
            <div class="flex flex-wrap gap-3">
                @foreach ($metricOptions as $key => $label)
                    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="metrics[]" value="{{ $key }}" @checked(in_array($key, $f['metrics'], true))> {{ $label }}</label>
                @endforeach
            </div>
        </fieldset>
        <div class="flex items-end">
            <button type="submit" class="inline-flex w-full justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">{{ __('location_reports.platform.show') }}</button>
        </div>
    </form>

    {{-- Area path --}}
    <nav class="mb-3 flex flex-wrap items-center gap-1 text-sm" aria-label="{{ __('location_reports.platform.area') }}">
        <a href="{{ route('admin.location_report.index', array_merge($base, ['metrics' => $f['metrics']])) }}" class="text-indigo-700 hover:underline">{{ __('location_reports.platform.bangladesh') }}</a>
        @foreach ($breadcrumb as $crumb)
            <span class="text-gray-400">›</span>
            <a href="{{ route('admin.location_report.index', array_merge($base, ['metrics' => $f['metrics'], 'parent' => $crumb['level'].':'.$crumb['id']])) }}" class="text-indigo-700 hover:underline">{{ $crumb['name'] }}</a>
        @endforeach
        <span class="text-gray-500">· {{ __('location_reports.platform.level', ['level' => __('location_reports.levels.'.$f['level'])]) }}</span>
    </nav>

    @if ($data['rows'] === [])
        <p class="card text-gray-600">{{ __('location_reports.msg.no_areas') }}</p>
    @else
        {{-- Phone: one card per area --}}
        <div class="space-y-2 sm:hidden">
            @foreach ($data['rows'] as $row)
                <div class="card !p-4">
                    @if ($row['drill'])
                        <a href="{{ route('admin.location_report.index', $query(['parent' => $row['level'].':'.$row['id']])) }}" class="font-medium text-indigo-700">{{ $row['name'] }}</a>
                    @else
                        <p class="font-medium">{{ $row['name'] }}</p>
                    @endif
                    <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                        @foreach ($f['metrics'] as $m)
                            <dt class="text-gray-500">{{ LocationMetrics::label($m) }}</dt>
                            <dd class="text-right">{{ R::text($row['cells'][$m], $m, $min) }}</dd>
                        @endforeach
                    </dl>
                    @foreach ($row['dims'] as $dim => $cells)
                        <p class="mt-2 text-xs font-medium text-gray-700">{{ R::dimensionLabel($dim) }}</p>
                        <dl class="grid grid-cols-2 gap-x-3 text-xs">
                            @foreach ($cells as $m => $cell)
                                <dt class="text-gray-500">{{ LocationMetrics::label($m) }}</dt>
                                <dd class="text-right">{{ R::text($cell, $m, $min) }}</dd>
                            @endforeach
                        </dl>
                    @endforeach
                </div>
            @endforeach
            <div class="card !p-4 bg-gray-50">
                <p class="font-semibold">{{ __('location_reports.platform.total') }}: {{ $f['parent'] ? \App\Modules\LocationReports\Support\LocationTree::label($f['parent']) : __('location_reports.platform.bangladesh') }}</p>
                <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                    @foreach ($f['metrics'] as $m)
                        <dt class="text-gray-500">{{ LocationMetrics::label($m) }}</dt>
                        <dd class="text-right font-medium">{{ R::text($data['total'][$m], $m, $min) }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>

        {{-- Wider screens: table --}}
        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('location_reports.levels.'.$f['level']) }}</th>
                        @if ($data['has_dims'] && $hasDimMetric)
                            <th>{{ __('location_reports.platform.crop') }}</th>
                        @endif
                        @foreach ($f['metrics'] as $m)
                            <th class="text-right">{{ LocationMetrics::label($m) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['rows'] as $row)
                        <tr>
                            <td>
                                @if ($row['drill'])
                                    <a href="{{ route('admin.location_report.index', $query(['parent' => $row['level'].':'.$row['id']])) }}" class="text-indigo-700 hover:underline">{{ $row['name'] }}</a>
                                @else
                                    {{ $row['name'] }}
                                @endif
                            </td>
                            @if ($data['has_dims'] && $hasDimMetric)
                                <td class="text-gray-500">{{ __('location_reports.platform.all_crops') }}</td>
                            @endif
                            @foreach ($f['metrics'] as $m)
                                <td class="text-right whitespace-nowrap">{{ R::text($row['cells'][$m], $m, $min) }}</td>
                            @endforeach
                        </tr>
                        @foreach ($row['dims'] as $dim => $cells)
                            <tr class="text-sm text-gray-600">
                                <td></td>
                                <td>↳ {{ R::dimensionLabel($dim) }}</td>
                                @foreach ($f['metrics'] as $m)
                                    <td class="text-right whitespace-nowrap">{{ isset($cells[$m]) ? R::text($cells[$m], $m, $min) : '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-semibold bg-gray-50">
                        <td>{{ __('location_reports.platform.total') }}: {{ $f['parent'] ? \App\Modules\LocationReports\Support\LocationTree::label($f['parent']) : __('location_reports.platform.bangladesh') }}</td>
                        @if ($data['has_dims'] && $hasDimMetric)
                            <td></td>
                        @endif
                        @foreach ($f['metrics'] as $m)
                            <td class="text-right whitespace-nowrap">{{ R::text($data['total'][$m], $m, $min) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif

    @if ($f['level'] === 'union')
        <p class="mt-3 text-xs text-gray-500">{{ __('location_reports.msg.lowest_level') }}</p>
    @endif
</x-layouts.admin>
