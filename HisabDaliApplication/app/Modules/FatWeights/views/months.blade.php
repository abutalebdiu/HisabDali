{{-- M59.03 Animals by month, the last weight of each month. Needs $months, $rows, $sums, $lots, $lot. Added by hand (batch 36). --}}
@php use App\Modules\FatWeights\Support\WeightSheet; use App\Support\Access\Access; use App\Support\Display; $q = fn ($v) => $v === null ? '' : Display::quantity($v); $keep = array_filter(['lot' => $lot]); @endphp
<x-layouts.panel :title="__('fat_weights.months.title')">
    <a href="{{ route('panel.fat_weights.index') }}" class="btn-link !px-0">← {{ __('fat_weights.title') }}</a>
    <h1 class="mb-3 text-xl font-semibold">{{ __('fat_weights.months.title') }}</h1>
    @if (count($lots) > 0)<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('fat_lots.title') }}">@foreach (['' => __('fat_cattle.all')] + $lots as $id => $name)<a href="{{ route('panel.fat_weights.months', array_filter(['lot' => $id])) }}" @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => (string) $id === (string) $lot, 'border-gray-200 bg-white text-gray-600' => (string) $id !== (string) $lot])>{{ $name }}</a>@endforeach</nav>@endif
    @if ($rows === [])<p class="card max-w-xl text-gray-600">{{ __('fat_weights.months.none') }}</p>
    @else
        <div class="card overflow-x-auto !p-0"><table class="table"><thead><tr><th>{{ __('fat_weights.animal') }}</th><th class="text-right">{{ __('fat_weights.first') }}</th>@foreach ($months as $m)<th class="text-right">{{ WeightSheet::monthName($m) }}</th>@endforeach<th class="text-right">{{ __('fat_weights.gain') }}</th><th class="text-right">{{ __('fat_weights.per_day') }}</th></tr></thead>
            <tbody>@foreach ($rows as $r)<tr><td><a class="hover:underline" href="{{ route('panel.fat_cattle.show', $r['unit']) }}">{{ $r['unit']->asset->name }}</a>@if (! $r['unit']->asset->isActive()) <span class="text-xs text-gray-500">({{ __('fat_weights.months.gone') }})</span>@endif</td><td class="text-right">{{ $q($r['all']['first']) }}</td>@foreach ($months as $m)<td class="text-right">{{ $q($r['cells'][$m] ?? null) }}</td>@endforeach<td class="text-right">{{ $q($r['all']['gain']) }}</td><td class="text-right">{{ $q($r['all']['per_day']) }}</td></tr>@endforeach</tbody></table></div>
        <p class="help mt-2">{{ __('fat_weights.months.help') }}</p>
        <p class="mt-3 flex flex-wrap gap-x-5 text-sm"><a class="btn-link !px-0" href="{{ route('panel.fat_weights.print', $keep) }}">{{ __('dairy_cows.paper.print') }}</a>@if (Access::allows('core.report.report.export'))<a class="btn-link !px-0" href="{{ route('panel.fat_weights.export', $keep) }}">{{ __('dairy_cows.paper.excel') }}</a>@endif</p>
    @endif
</x-layouts.panel>
