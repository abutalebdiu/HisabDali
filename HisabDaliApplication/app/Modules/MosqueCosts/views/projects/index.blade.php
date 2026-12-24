{{-- M48.04 Building and repair (/panel/mosque_costs/projects). Needs what MosqueProjectController::index() gives. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mosque_costs.'.$k, $v); @endphp
<x-layouts.panel :title="$w('nav.projects')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $w('nav.projects') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ $w('projects.intro') }}</p></div>
        @if ($may)<a href="{{ route('panel.mosque_costs.projects.create') }}" class="btn-primary">+ {{ $w('projects.new') }}</a>@endif</div>
    @include('mosque_costs::partials.nav', ['at' => 'projects'])
    @if ($projects->isEmpty() && $q === '')<p class="card text-gray-600">{{ $w('projects.none') }}</p>
    @else
        <form method="GET" class="mb-3 flex gap-2"><label for="q" class="sr-only">{{ $w('projects.search') }}</label><input type="search" id="q" name="q" value="{{ $q }}" placeholder="{{ $w('projects.search') }}" class="input max-w-xs"><button type="submit" class="btn-secondary">{{ $w('projects.look') }}</button></form>
        @if ($projects->isEmpty())<p class="card text-gray-600">{{ $w('projects.not_found') }}</p>@endif
        <div class="grid gap-3 sm:grid-cols-2">@foreach ($projects as $p)
            @php $sum = $figures[(string) $p->getKey()]; @endphp
            <a href="{{ route('panel.mosque_costs.projects.show', $p) }}" class="card block hover:bg-gray-50"><span class="block text-lg font-semibold text-emerald-800">{{ $p->name }}</span><span class="block text-sm text-gray-600">{{ $p->stateLabel() }} · {{ Display::date($p->starts_on) }}@if ($p->fund) · {{ $p->fund->name }}@endif</span>
                <span class="mt-1 block text-sm">{{ $w('projects.spent') }} <strong class="tabular-nums">{{ Money::signed($sum['spent']) }}</strong>@if ($p->budget_paisa) / {{ Money::show($p->budget_paisa) }}@endif</span></a>
        @endforeach</div>
        <div class="mt-3">{{ $projects->links() }}</div>
    @endif
</x-layouts.panel>
