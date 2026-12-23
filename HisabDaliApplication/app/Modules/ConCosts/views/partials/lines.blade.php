{{-- M45.02 Costs as a list. Needs $lines (rows of CostBook). Added by hand (batch 28). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($lines as $l)
        <li class="flex items-start justify-between gap-3 py-2.5">
            <div class="min-w-0"><p class="break-words font-medium">@if ($l['url'])<a href="{{ $l['url'] }}" class="hover:underline">{{ $l['said'] ?: $l['heading'] }}</a>@else{{ $l['said'] ?: $l['heading'] }}@endif</p>
                <p class="text-gray-600">{{ implode(' · ', array_filter([Fmt::date($l['day']), $l['heading'], $l['time'], $l['party'], $l['back'] ? __('con_costs.back_line') : null])) }}</p></div>
            <span class="shrink-0 font-semibold tabular-nums">{{ Money::signed($l['paisa']) }}</span>
        </li>
    @endforeach
</ul>
