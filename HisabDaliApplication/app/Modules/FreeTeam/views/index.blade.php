{{-- M47.04 The team and the subcontractors (/panel/free_team). Needs what TeamController::index gives. Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $adding = $errors->hasAny(['name', 'mobile', 'kind', 'skill', 'hour', 'percent', 'membership_id', 'note', 'same']); $none = $people->isEmpty() && $filter === null && $search === ''; @endphp
<x-layouts.panel :title="__('free_team.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_team.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('free_team.intro') }}</p></div>
        @if ($total > 0)@allowed('service.freelance.team.pay')<a href="{{ route('panel.free_team.pay') }}" class="btn-primary w-full justify-center sm:w-auto">{{ __('free_team.buttons.pay') }}</a>@endallowed @endif
    </div>
    @include('free_team::partials.nav', ['at' => 'index'])
    <dl class="mb-4 grid max-w-3xl grid-cols-2 gap-2 text-sm">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('free_team.owed') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($total) }}</dd><dd class="text-gray-600">{{ __('free_team.people_n', ['n' => Display::number($count)]) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('free_team.this_month') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($month) }}</dd></div>
    </dl>
    @allowed('service.freelance.team.manage')
        <details id="add" class="card mb-4 max-w-3xl" @if ($adding || $none) open @endif><summary class="cursor-pointer font-semibold">+ {{ __('free_team.buttons.add_person') }}</summary>
            <form method="POST" action="{{ route('panel.free_team.person.store') }}" class="mt-3 space-y-3" novalidate>@csrf
                @include('free_team::partials.person_form', ['p' => null])
                @error('same')<div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="alert"><p>{{ $message }}</p><label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="same" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600">{{ __('free_team.people.same') }}</label></div>@enderror
                <button type="submit" class="btn-primary">{{ __('free_team.buttons.add') }}</button>
            </form>
        </details>
    @endallowed
    @unless ($none)
        <form method="GET" action="{{ route('panel.free_team.index') }}" class="mb-3 flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $search }}" class="input sm:max-w-xs" placeholder="{{ __('free_team.people.search') }}" aria-label="{{ __('ui.search') }}">
            <select name="filter" class="input !w-auto" aria-label="{{ __('free_team.people.all') }}"><option value="">{{ __('free_team.people.all') }}</option>@foreach (['owed', 'left'] as $key)<option value="{{ $key }}" @selected($filter === $key)>{{ __('free_team.people.'.$key) }}</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    @endunless
    @if ($people->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('free_team.people.'.($none ? 'none' : 'not_found')) }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($people as $p) @php $o = $balances[(string) $p->getKey()]['owed'] ?? 0; @endphp
                <li><a href="{{ route('panel.free_team.person', $p) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block font-medium">{{ $p->name() }}</span><span class="text-sm text-gray-600">{{ implode(' · ', array_filter([$p->kindLabel(), $p->skill, $p->hour_paisa ? __('free_team.per_hour', ['sum' => Money::show($p->hour_paisa)]) : null])) }}</span></span>
                    <span class="shrink-0 text-right text-sm">@if ($o > 0)<span class="block text-xs text-gray-600">{{ __('free_team.owed') }}</span><span class="font-semibold tabular-nums text-rose-700">{{ Money::show($o) }}</span>@else<span class="text-gray-500">{{ __('free_team.nothing_owed') }}</span>@endif</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $people->links() }}</div>
    @endif
</x-layouts.panel>
