{{-- M33.05 The first years of a rule. Needs $ahead (Plan::preview). Added by hand (batch 25). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@if ($ahead['rows'] !== [])
    <div class="overflow-x-auto"><table class="w-full text-sm">
        <thead><tr class="border-b border-gray-200 text-left text-xs text-gray-500">@foreach (['year', 'open', 'planned', 'close'] as $c)<th @class(['px-2 py-1.5 font-medium', 'text-right' => $c !== 'year'])>{{ __('depreciation.plan.columns.'.$c) }}</th>@endforeach</tr></thead>
        <tbody class="divide-y divide-gray-100">@foreach ($ahead['rows'] as $r)<tr><td class="px-2 py-1.5">{{ Display::digits($r['year']) }}</td>@foreach (['open', 'planned', 'close'] as $c)<td class="whitespace-nowrap px-2 py-1.5 text-right">{{ Money::show($r[$c]) }}</td>@endforeach</tr>@endforeach</tbody>
    </table></div>
    @if ($ahead['more'])<p class="mt-1 text-xs text-gray-500">{{ __('depreciation.plan.more') }}</p>@endif
@endif
