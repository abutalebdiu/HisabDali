{{-- M24.09 Delivery agents (/admin/delivery_desk/agents). Needs $filters, $agents (AgentFigures::overview). Added by hand (batch 17). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use App\Support\Site\Locations; @endphp
<x-layouts.admin :title="__('delivery_desk.tabs.agents')">
    @include('delivery_desk::_top', ['active' => 'agents'])
    <dl class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach (['waiting', 'active', 'paused', 'stopped'] as $k)<div class="card"><dt class="text-xs text-gray-500">{{ __('delivery_desk.agents.'.$k) }}</dt><dd class="mt-1 text-lg font-semibold">{{ Display::number($agents['agents'][$k]) }}</dd></div>@endforeach
        @foreach (['offered', 'taken', 'with_agent', 'not_given', 'late', 'delivered', 'returned'] as $k)<div class="card"><dt class="text-xs text-gray-500">{{ __('delivery_desk.jobs.'.$k) }}</dt><dd class="mt-1 text-lg font-semibold">{{ Display::number($agents['jobs'][$k]) }}</dd></div>@endforeach
        <div class="card"><dt class="text-xs text-gray-500">{{ __('delivery_desk.cash.held') }}</dt><dd class="mt-1 text-lg font-semibold">{{ Money::show($agents['cash']['held_paisa']) }}</dd><dd class="text-xs text-gray-500">{{ __('delivery_desk.cash.over', ['over' => Display::number($agents['cash']['over_limit']), 'late' => Display::number($agents['cash']['late'])]) }}</dd></div>
    </dl>
    <form method="GET" action="{{ route('admin.delivery_desk.agents') }}" class="mb-4 flex flex-wrap items-end gap-2" role="search">
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('delivery_desk.search_agent') }}" class="input max-w-xs" aria-label="{{ __('ui.search') }}">
        <x-form.select name="district" :value="$filters['district']" :options="['' => __('delivery_desk.all_districts')] + Locations::options()" :aria-label="__('delivery_desk.district')" />
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="late" value="1" @checked($filters['late']) class="h-4 w-4"> {{ __('delivery_desk.only_late') }}</label>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        <a href="{{ route('admin.delivery_agents.index') }}" class="btn-secondary">{{ __('admin.menu.delivery_agents') }}</a>
    </form>
    @if ($agents['rows'] === [])
        <p class="card text-gray-600">{{ __('delivery_desk.no_agents') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr>@foreach (['agent', 'area', 'state', 'open_jobs', 'delivered', 'back', 'held'] as $c)<th @class(['text-right' => in_array($c, ['open_jobs', 'delivered', 'back', 'held'], true)])>{{ __('delivery_desk.columns.'.$c) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach (array_slice($agents['rows'], 0, 200) as $row)
                        <tr>
                            <td><a href="{{ $row['url'] }}" class="text-indigo-700 hover:underline">{{ $row['name'] }}</a><span class="block text-xs text-gray-500">{{ Display::digits($row['mobile']) }}</span></td>
                            <td>{{ $row['area'] }}</td>
                            <td>{{ __('agents.states.'.$row['state']) }}@if ($row['late']) <span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs text-rose-800">{{ __('delivery_desk.late') }}</span>@endif</td>
                            <td class="text-right">{{ Display::number($row['open_jobs']) }}</td><td class="text-right">{{ Display::number($row['delivered']) }}</td><td class="text-right">{{ Display::number($row['returned']) }}</td>
                            <td @class(['whitespace-nowrap text-right', 'text-rose-700' => $row['held_paisa'] > $row['limit_paisa']])>{{ Money::show($row['held_paisa']) }}<span class="block text-xs text-gray-500">{{ __('delivery_desk.limit', ['amount' => Money::show($row['limit_paisa'])]) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
