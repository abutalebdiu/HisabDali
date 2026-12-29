{{-- M76.04 Accounts by chamber (/panel/chamber_places/report). No name and no serial. Needs what PlaceReportController gives. Added by hand (batch 45). --}}
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period])
    @if (! $period->error)
        <div class="mt-3 max-w-4xl space-y-4">
            <div class="grid gap-3 sm:grid-cols-2">@foreach ($names as $id => $name)<section class="card text-sm"><h2 class="text-base font-semibold">{{ $name }}</h2>
                <dl class="mt-1 divide-y divide-gray-100">@foreach ($cards as $l)<div @class(['flex justify-between gap-3 py-1.5', 'text-base font-semibold' => $l['key'] === 'left'])><dt>{{ $l['label'] }}</dt><dd class="tabular-nums">{{ $show($l, $l['values'][$id]) }}</dd></div>@endforeach</dl>
                @if (isset($costLinks[$id]))<p class="mt-2 border-t border-gray-100 pt-2"><a href="{{ $costLinks[$id] }}" class="btn-link !px-0">{{ __('chamber_places.report.write_cost') }}</a></p>@endif</section>@endforeach</div>
            @if ($none)<p class="text-sm text-gray-600">{{ __('chamber_places.report.none_help') }}</p>@endif
            @include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => null, 'money' => true])
            <p class="flex flex-wrap gap-2"><a href="{{ route('panel.chamber_income.index') }}" class="btn-secondary">{{ __('chamber_places.report.day') }}</a></p>
            <p class="text-xs text-gray-600">{{ __('chamber_places.report.help') }}@unless ($seesPay) {{ __('chamber_places.report.no_pay') }}@endunless</p>
        </div>
    @endif
</x-layouts.panel>
