{{-- M47.01 The clients of a freelancer (/panel/free_clients?q=…). Needs $clients, $details, $counts, $dues, $search. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; use App\Support\Display; @endphp
<x-layouts.panel :title="__('free_projects.clients.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_projects.clients.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('free_projects.clients.intro') }}</p></div>
        @allowed('service.freelance.project.manage')<a href="{{ route('panel.free_clients.create') }}" class="btn-primary">+ {{ __('free_projects.clients.new') }}</a>@endallowed
    </div>
    @include('free_projects::partials.nav', ['at' => 'clients'])
    @if ($clients->isEmpty() && $search === '')<p class="card text-gray-600">{{ __('free_projects.clients.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.free_clients.index') }}" class="mb-3 flex gap-2" role="search"><input type="search" name="q" value="{{ $search }}" maxlength="100" class="input min-w-0 flex-1 sm:max-w-sm" placeholder="{{ __('free_projects.clients.search') }}" aria-label="{{ __('free_projects.clients.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
        @if ($clients->isEmpty())<p class="card text-gray-600">{{ __('ui.no_match') }}</p>
        @else<ul class="grid gap-3 lg:grid-cols-2">@foreach ($clients as $party)
            @php $id = (string) $party->getKey(); $more = $details[$id] ?? null; $count = $counts[$id] ?? null; @endphp
            <li><a href="{{ route('panel.free_clients.show', $party) }}" class="card flex items-start justify-between gap-3 hover:border-emerald-300"><span class="min-w-0"><span class="block font-semibold text-emerald-800">{{ $party->name }}</span><span class="block text-sm text-gray-600">{{ collect([$more?->country, $more?->currency])->filter()->implode(' · ') }}</span>
                <span class="block text-xs text-gray-600">{{ __('free_projects.clients.project_count', ['n' => Display::number((int) ($count->every ?? 0))]) }}@if (($count->running ?? 0) > 0) · {{ __('free_projects.clients.running_count', ['n' => Display::number((int) $count->running)]) }}@endif</span></span>
                @if (! empty($dues[$id]))<span class="shrink-0 text-right text-sm"><span class="block text-xs text-gray-600">{{ __('free_projects.show.due') }}</span>@foreach ($dues[$id] as $currency => $minor)<span class="block font-semibold tabular-nums">{{ Fx::show($minor, $currency) }}</span>@endforeach</span>@endif</a></li>
        @endforeach</ul><div class="mt-3">{{ $clients->links() }}</div>@endif
    @endif
</x-layouts.panel>
