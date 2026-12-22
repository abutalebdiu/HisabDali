{{-- M19.05 Delivery agents (/admin/delivery_agents). Needs $agents, $tab, $counts, $search, $figures, $held. Added by hand (batch 17). --}}
@php use App\Modules\Agents\Support\AgentSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.admin :title="__('agents.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('agents.title') }}</h1>
        <a href="{{ route('admin.delivery_agents.settings') }}" class="btn-secondary">{{ __('agents.admin.settings') }}</a>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('agents.admin.intro') }}</p>
    @unless (AgentSettings::on())<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('agents.admin.off') }}</p>@endunless
    @include('sellers::partials.status_tabs', ['route' => 'admin.delivery_agents.index', 'statuses' => __('agents.states'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.delivery_agents.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('agents.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '')<a href="{{ route('admin.delivery_agents.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($agents->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('agents.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('agents.admin.columns.agent') }}</th><th>{{ __('agents.admin.columns.area') }}</th><th>{{ __('agents.admin.columns.work') }}</th><th class="text-right">{{ __('agents.admin.columns.cash') }}</th><th>{{ __('agents.admin.columns.applied') }}</th></tr></thead>
                <tbody>
                    @foreach ($agents as $agent)
                        @php $f = $figures[(string) $agent->id]; $mine = $held->get((string) $agent->id, collect()); @endphp
                        <tr>
                            <td><a href="{{ route('admin.delivery_agents.show', $agent) }}" class="text-indigo-700 hover:underline">{{ $agent->name }}</a><span class="block text-xs text-gray-500"><span class="font-mono">{{ $agent->number }}</span> · {{ Display::digits($agent->maskedMobile()) }}</span></td>
                            <td>{{ $agent->areaText() }}</td>
                            <td>{{ __('agents.admin.work', ['delivered' => Display::number($f['delivered']), 'returned' => Display::number($f['returned']), 'open' => Display::number($f['open'])]) }}</td>
                            <td @class(['whitespace-nowrap text-right', 'text-rose-700' => $mine->contains('late', true)])>{{ Money::show((int) $mine->sum('left')) }}@if ($mine->contains('late', true))<span class="block text-xs">{{ __('agents.admin.late') }}</span>@endif</td>
                            <td class="whitespace-nowrap">{{ $agent->applied_at ? Display::date($agent->applied_at->copy()->timezone('Asia/Dhaka')) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $agents->links() }}</div>
    @endif
</x-layouts.admin>
