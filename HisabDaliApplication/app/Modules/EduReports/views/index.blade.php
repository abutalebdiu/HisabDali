{{-- M73.06 Income and dues by class or batch, month, kind and student (/panel/school_report, /panel/coaching_report). Needs what EduReportController gives. Added by hand (batch 43). --}}
@php
    $w = fn (string $k, array $v = []) => \App\Modules\EduStudents\Support\Houses::say($house, 'edu_reports.'.$k, $v);
    $options = fn (array $all, string $now) => collect($all)->map(fn ($words, $key) => '<option value="'.e($key).'"'.($now === (string) $key ? ' selected' : '').'>'.e($words).'</option>')->implode('');
    $filters = '<div><label for="f_by" class="label">'.e($w('show')).'</label><select id="f_by" name="by" class="input">'.$options(array_combine($ways, array_map(fn ($k) => $w('by.'.$k.'.'.$house), $ways)), $by).'</select></div>';
    if ($by === 'student' && $groups->isNotEmpty()) {
        $filters .= '<div><label for="f_group" class="label">'.e($w('columns.class.'.$house)).'</label><select id="f_group" name="group" class="input">'.$options($groups->mapWithKeys(fn ($g) => [(string) $g->getKey() => $g->label()])->all(), (string) $group?->getKey()).'</select></div>';
    }
    $filters = new \Illuminate\Support\HtmlString($filters);
@endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period, 'filters' => $filters])
    @if (! $period->error)
        <div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true, 'links' => $links, 'empty' => $w('none.'.$house)])</div>
        @if ($aside !== [])
            <section class="card mb-3 max-w-xl"><h2 class="font-semibold">{{ $w('aside') }}</h2>
                <dl class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($aside as $words => $sum)<div class="flex justify-between gap-3 py-2"><dt>{{ $words }}</dt><dd class="tabular-nums">{{ $sum }}</dd></div>@endforeach</dl>
                <p class="mt-1 text-xs text-gray-500">{{ $w('aside_help') }}</p></section>
        @endif
        <p class="max-w-2xl text-xs text-gray-500">{{ $w('help') }}</p>
    @endif
</x-layouts.panel>
