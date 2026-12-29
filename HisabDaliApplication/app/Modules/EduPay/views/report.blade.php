{{-- M74.04 Pay by teacher, batch or month (/panel/coaching_pay/report). Needs what EduPayReportController::report gives. Added by hand (batch 44). --}}
@php
    $pick = fn (string $name, string $label, array $options, ?string $now) => '<div><label for="f_'.$name.'" class="label">'.e($label).'</label><select id="f_'.$name.'" name="'.$name.'" class="input">'.collect($options)->map(fn ($words, $key) => '<option value="'.e($key).'"'.((string) $now === (string) $key ? ' selected' : '').'>'.e($words).'</option>')->implode('').'</select></div>';
    $filters = new \Illuminate\Support\HtmlString($pick('by', __('edu_pay.buttons.show'), __('edu_pay.report.by'), $by).$pick('teacher', __('edu_pay.columns.teacher'), ['' => __('edu_pay.report.all')] + $teachers, $one));
@endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('edu_pay::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])
    @if (! $period->error)
        <div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div>
        <p class="text-xs text-gray-500">{{ __('edu_pay.report.note') }}</p>
    @endif
</x-layouts.panel>
