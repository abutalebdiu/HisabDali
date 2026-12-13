{{--
    M23.06 Report frame (shared by every registry report). Added by hand.
    Include: @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $html (optional), 'keep' => [names] (optional)])
    Draws the title and one-line description, the report's own filters (slot html,
    inside the same GET form), the period chips and custom dates, the period error,
    a refused export's reason, the as_of line and the export buttons for the
    formats this person may export (links with ?export=csv|xlsx|pdf and the
    current query). Platform entries (admin pages) use indigo instead of emerald.
--}}
@php
    use App\Modules\Reports\Support\ReportAccess;
    use App\Modules\Reports\Support\ReportPeriod;
    use App\Support\Access\CurrentBusiness;
    use App\Support\Display;

    $platform = ($entry['scope'] ?? 'business') === 'platform';
    $c = $platform ? 'indigo' : 'emerald';
    $en = app()->getLocale() === 'en';
    $viewer = $platform ? auth('admin')->user() : auth()->user();
    $biz = CurrentBusiness::get();
    $formats = [];
    if ($viewer) {
        $formats = $platform
            ? (($entry['export_permission'] ?? null) && ReportAccess::adminHolds($viewer, (string) $entry['export_permission']) ? ReportAccess::formats($entry) : [])
            : ($biz ? ReportAccess::exportFormats($biz, $viewer, $entry) : []);
    }
    $filtersHtml = $filters ?? null;
    $reserved = ['period', 'from', 'to', 'export', 'page', 'cursor'];
    $keepNames = $keep ?? null;
    $hidden = collect(request()->query())->except($reserved)
        ->filter(fn ($v, $k) => ! is_array($v) && ($keepNames !== null ? in_array($k, $keepNames, true) : $filtersHtml === null));
    $exportQuery = fn (string $f) => array_merge(request()->except(['export', 'page', 'cursor']), $period->query(), ['export' => $f]);
    $chip = fn (bool $on) => $on
        ? "shrink-0 rounded-full border px-3 py-1.5 text-sm border-{$c}-600 bg-{$c}-50 text-{$c}-800 font-medium"
        : 'shrink-0 rounded-full border px-3 py-1.5 text-sm border-gray-200 text-gray-700 hover:border-gray-300';
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-1">
    <div class="min-w-0">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ $en ? $entry['label_en'] : $entry['label_bn'] }}</h1>
        @php $desc = $en ? ($entry['description_en'] ?? '') : ($entry['description_bn'] ?? ''); @endphp
        @if ($desc !== '')
            <p class="text-sm text-gray-600">{{ $desc }}</p>
        @endif
        <p class="text-sm text-gray-500">@if ($biz && ! $platform){{ $biz->name }} · @endif{{ $period->label() }}</p>
    </div>
    @if ($formats !== [] && ! $period->error)
        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('reports.export.title') }}">
            @foreach ($formats as $f)
                <a href="{{ request()->url().'?'.http_build_query($exportQuery($f)) }}" class="btn-secondary !px-3 !py-1.5" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>
                    @include('site.partials.icon', ['name' => $f === 'pdf' ? 'doc' : 'download', 'class' => 'h-4 w-4']) {{ __('reports.export.formats.'.$f) }}
                </a>
            @endforeach
        </div>
    @endif
</div>

@if (session('report_error'))
    <p class="card !py-2 text-red-700 my-3" role="alert">{{ session('report_error') }}</p>
@endif

<form method="GET" action="{{ request()->url() }}" class="my-3">
    @foreach ($hidden as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach

    @if ($filtersHtml)
        <div class="flex flex-wrap items-end gap-2 mb-2">
            {!! $filtersHtml !!}
            <button type="submit" name="period" value="{{ $period->preset }}" class="btn-secondary">{{ __('reports.show') }}</button>
        </div>
    @endif

    <div class="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="{{ __('reports.period.label') }}">
        @foreach (ReportPeriod::presets() as $p)
            @if ($p !== 'custom')
                <button type="submit" name="period" value="{{ $p }}" class="{{ $chip($period->preset === $p) }}">{{ __('reports.presets.'.$p) }}</button>
            @endif
        @endforeach
    </div>
    @if (in_array('custom', ReportPeriod::presets(), true))
        <div class="mt-2 flex flex-wrap items-end gap-2">
            <div>
                <label for="rp_from" class="label">{{ __('reports.from') }}</label>
                <input type="date" id="rp_from" name="from" value="{{ $period->preset === 'custom' ? $period->from->toDateString() : ($period->inputFrom ?? $period->from->toDateString()) }}" max="{{ now('Asia/Dhaka')->toDateString() }}" class="input">
            </div>
            <div>
                <label for="rp_to" class="label">{{ __('reports.to') }}</label>
                <input type="date" id="rp_to" name="to" value="{{ $period->preset === 'custom' ? $period->to->toDateString() : ($period->inputTo ?? $period->to->toDateString()) }}" max="{{ now('Asia/Dhaka')->toDateString() }}" class="input">
            </div>
            <button type="submit" name="period" value="custom" class="{{ $chip($period->preset === 'custom') }}">{{ __('reports.presets.custom') }}</button>
        </div>
    @endif
</form>

@if ($period->error)
    <p class="card !py-2 text-red-700 mb-3" role="alert">{{ __('reports.period.errors.'.$period->error, ['years' => Display::number(\App\Modules\Reports\Support\ReportSettings::get('report.max_years'))]) }}</p>
@endif

<p class="text-xs text-gray-500 mb-3">{{ __('reports.as_of', ['time' => Display::digits($period->asOf->format('d-m-Y H:i'))]) }}</p>
