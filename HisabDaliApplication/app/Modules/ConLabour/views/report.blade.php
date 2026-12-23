{{-- M45.03 Wages of sites by worker, site or month (/panel/con_labour/report). Needs what LabourReportController::report gives. Added by hand (batch 28). --}}
@php
    $filters = new \Illuminate\Support\HtmlString(view('con_labour::partials.report_filters', ['by' => $by, 'project' => $project, 'projects' => $projects])->render());
@endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('con_labour::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])
    @if (! $period->error)
        <div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div>
        <p class="text-xs text-gray-500">{{ __('con_labour.report.note') }}</p>
        <p class="mt-2"><a href="{{ route('panel.con_labour.paper', array_filter(['project' => $project?->getKey(), 'from' => $period->from->toDateString(), 'to' => $period->to->toDateString()])) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __('con_labour.buttons.paper') }}</a></p>
    @endif
</x-layouts.panel>
