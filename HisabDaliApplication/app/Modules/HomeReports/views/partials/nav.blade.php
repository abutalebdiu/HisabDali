{{-- M52.06 Month, year, what there is, tax lists; and the files of the page ($entry, $query). Needs $at. Added by hand (batch 32). --}}
@php
    use App\Modules\Reports\Support\ReportAccess;
    use App\Support\Access\Access;
    $formats = ReportAccess::exportFormats($business, auth()->user(), $entry);
@endphp
<h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('home_reports.title') }}</h1>
<nav class="mb-3 flex gap-2 overflow-x-auto pb-1 text-sm" aria-label="{{ __('home_reports.title') }}">
    @foreach (['month' => 'index', 'year' => 'year', 'wealth' => 'wealth'] as $key => $route)
        <a href="{{ route('panel.home_reports.'.$route) }}" @if ($at === $key) aria-current="page" @endif @class(['shrink-0 rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 bg-white text-gray-700' => $at !== $key])>{{ __('home_reports.nav.'.$key) }}</a>
    @endforeach
    @if (Access::allows('home.personal.tax.view'))<a href="{{ route('panel.home_tax.index') }}" class="shrink-0 rounded-lg border border-gray-200 bg-white px-3 py-2 text-gray-700">{{ __('home_reports.nav.tax') }}</a>@endif
</nav>
@if (session('report_error'))<p class="card my-3 !py-2 text-red-700" role="alert">{{ session('report_error') }}</p>@endif
@if ($formats !== [])
    <div class="mb-3 flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('home_reports.export') }}">
        @foreach ($formats as $f)<a href="{{ request()->url().'?'.http_build_query($query + ['export' => $f]) }}" class="btn-secondary !px-3 !py-1.5 text-sm" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>{{ __('reports.export.formats.'.$f) }}</a>@endforeach
    </div>
@endif
