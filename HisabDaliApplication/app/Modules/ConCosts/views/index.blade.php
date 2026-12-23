{{-- M45.02 Costs of all projects side by side (/panel/con_costs). Needs $rows (project, sums), $kinds, $filter, $formats. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; $days = array_filter(['from' => $filter['from'], 'to' => $filter['to']]); $all = fn (string $k) => array_sum(array_column(array_column($rows, 'sums'), $k)); @endphp
<x-layouts.panel :title="__('con_costs.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_costs.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('con_costs.intro') }}</p></div>
        @if ($rows !== [])@allowed('service.contractor.cost.create')<a href="{{ route('panel.con_costs.create') }}" class="btn-primary">+ {{ __('con_costs.new') }}</a>@endallowed @endif
    </div>
    @if ($rows === [])<p class="card text-gray-600">{{ __('con_costs.none') }} @allowed('service.contractor.project.manage')<a href="{{ route('panel.con_projects.index') }}" class="btn-link">{{ __('con_costs.new_project') }}</a>@endallowed</p>
    @else
        <form method="GET" action="{{ route('panel.con_costs.index') }}" class="mb-3 flex flex-wrap items-end gap-2">@include('con_costs::partials.days')<button type="submit" class="btn-secondary">{{ __('con_costs.filter.show') }}</button></form>
        <ul class="grid gap-3 md:hidden">
            @foreach ($rows as $r)
                <li><a href="{{ route('panel.con_costs.index', ['project' => $r['project']->getKey()] + $days) }}" class="card block hover:border-emerald-300">
                    <span class="flex items-start justify-between gap-3 font-semibold"><span class="min-w-0 break-words">{{ $r['project']->name }}</span><span class="shrink-0 tabular-nums">{{ Money::signed($r['sums']['cost']) }}</span></span>
                    <span class="mt-1 block text-sm text-gray-600">@foreach ($kinds as $k)@if ($r['sums'][$k] !== 0)<span class="mr-3 inline-block">{{ __('con_costs.kinds.'.$k) }} {{ Money::signed($r['sums'][$k]) }}</span>@endif @endforeach</span>
                </a></li>
            @endforeach
            <li class="card flex justify-between gap-3 font-semibold"><span>{{ __('con_costs.all_projects') }}</span><span class="tabular-nums">{{ Money::signed($all('cost')) }}</span></li>
        </ul>
        <div class="card hidden overflow-x-auto p-0 md:block"><table class="w-full text-sm">
            <thead class="border-b border-gray-200 text-left text-gray-600"><tr><th class="px-4 py-2">{{ __('con_costs.fields.project_id') }}</th>@foreach ($kinds as $k)<th class="px-4 py-2 text-right">{{ __('con_costs.kinds.'.$k) }}</th>@endforeach<th class="px-4 py-2 text-right">{{ __('con_costs.total') }}</th></tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach ($rows as $r)<tr><td class="px-4 py-2"><a href="{{ route('panel.con_costs.index', ['project' => $r['project']->getKey()] + $days) }}" class="font-medium hover:underline">{{ $r['project']->name }}</a><span class="block text-xs text-gray-600">{{ $r['project']->party?->name }} · {{ $r['project']->stateLabel() }}</span></td>@foreach ($kinds as $k)<td class="px-4 py-2 text-right tabular-nums">{{ $r['sums'][$k] === 0 ? '' : Money::signed($r['sums'][$k]) }}</td>@endforeach<td class="px-4 py-2 text-right font-semibold tabular-nums">{{ Money::signed($r['sums']['cost']) }}</td></tr>@endforeach</tbody>
            <tfoot class="border-t border-gray-300 font-semibold"><tr><td class="px-4 py-2">{{ __('con_costs.all_projects') }}</td>@foreach ($kinds as $k)<td class="px-4 py-2 text-right tabular-nums">{{ Money::signed($all($k)) }}</td>@endforeach<td class="px-4 py-2 text-right tabular-nums">{{ Money::signed($all('cost')) }}</td></tr></tfoot>
        </table></div>
        @include('con_materials::partials.formats', ['url' => fn (string $f) => route('panel.con_costs.index', $days + ['export' => $f])])
    @endif
</x-layouts.panel>
