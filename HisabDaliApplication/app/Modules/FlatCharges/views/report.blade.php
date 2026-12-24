{{-- M50.02 What flats paid by month, flat or kind (/panel/flat_charges/report). Needs what ReportController::report gives. Added by hand (batch 31). --}}
@php
    $options = collect(__('flat_charges.report.by'))->map(fn ($words, $key) => '<option value="'.e($key).'"'.($by === $key ? ' selected' : '').'>'.e($words).'</option>')->implode('');
    $filters = new \Illuminate\Support\HtmlString('<div><label for="f_by" class="label">'.e(__('flat_charges.buttons.show')).'</label><select id="f_by" name="by" class="input">'.$options.'</select></div>');
@endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('flat_charges::partials.nav')
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])
    @if (! $period->error)<div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div><p class="mt-2 text-xs text-gray-500">{{ __('flat_charges.report.note') }}</p>@endif
</x-layouts.panel>
