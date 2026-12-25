{{-- M55.03 What was billed and collected (/panel/rent_bills/report). Needs what CollectionController gives. Added by hand (batch 34). --}}
@php
    $options = collect(__('rent_bills.report.by'))->map(fn ($words, $key) => '<option value="'.e($key).'"'.($by === $key ? ' selected' : '').'>'.e($words).'</option>')->implode('');
    $filters = new \Illuminate\Support\HtmlString('<div><label for="f_by" class="label">'.e(__('rent_bills.report.show')).'</label><select id="f_by" name="by" class="input">'.$options.'</select></div>');
@endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('rent_bills::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])
    @if (! $period->error)<div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div><p class="mt-2 text-xs text-gray-500">{{ __('rent_bills.report.help') }}</p>@endif
</x-layouts.panel>
