{{-- M48.03 Pay by person or month (/panel/mosque_pay/report). Needs what PayReportController::report gives. Added by hand (batch 30). --}}
@php
    use App\Modules\MosquePay\Support\PayHouses;
    $pick = fn (string $name, string $label, array $options, ?string $now) => '<div><label for="f_'.$name.'" class="label">'.e($label).'</label><select id="f_'.$name.'" name="'.$name.'" class="input">'.collect($options)->map(fn ($words, $key) => '<option value="'.e($key).'"'.((string) $now === (string) $key ? ' selected' : '').'>'.e($words).'</option>')->implode('').'</select></div>';
    $filters = new \Illuminate\Support\HtmlString($pick('by', PayHouses::say('buttons.show'), PayHouses::say('report.by'), $by).$pick('person', PayHouses::say('columns.person'), ['' => PayHouses::say('report.all')] + $people, $person));
@endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('mosque_pay::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])
    @if (! $period->error)
        <div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div>
        <p class="text-xs text-gray-500">{{ PayHouses::say('report.note') }}</p>
    @endif
</x-layouts.panel>
