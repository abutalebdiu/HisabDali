{{-- M72.03 Who was given money ahead and what is left (/panel/brick_dadons?season=…&show=all). Needs what BrickDadonController::index gives. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('brick_dadons.title')">
    <div class="mb-3 flex max-w-4xl flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('brick_dadons.title') }}</h1><p class="max-w-2xl text-sm text-gray-600">{{ __('brick_dadons.intro') }}</p></div>
        @if ($manage && $now)<a href="{{ route('panel.brick_dadons.give') }}" class="btn-primary">+ {{ __('brick_dadons.nav.give') }}</a>@endif</div>
    @include('brick_dadons::partials.nav', ['at' => 'index'])
    @if ($now === null)<p class="card mb-4 max-w-3xl text-sm text-gray-700">{{ __('brick_dadons.no_season') }} @allowed('commerce.brick.season.manage')<a href="{{ route('panel.brick_seasons.create') }}" class="btn-link !px-0">{{ __('brick_dadons.to_season') }}</a>@endallowed</p>@endif
    @if (! $hrOn)<p class="card mb-4 max-w-3xl text-sm text-gray-600">{{ __('brick_dadons.hr_note') }}</p>@endif
    <form method="GET" action="{{ route('panel.brick_dadons.index') }}" class="mb-4 flex max-w-3xl flex-wrap items-end gap-2">
        <div class="min-w-48 flex-1"><label for="season" class="label">{{ __('brick_dadons.filter.season') }}</label>
            <select id="season" name="season" class="input"><option value="">{{ __('brick_dadons.filter.all') }}</option>@foreach ($seasons as $id => $name)<option value="{{ $id }}" @selected($season === $id)>{{ $name }}</option>@endforeach</select></div>
        <div class="min-w-48 flex-1"><label for="show" class="label">{{ __('brick_dadons.columns.left') }}</label>
            <select id="show" name="show" class="input"><option value="">{{ __('brick_dadons.filter.open') }}</option><option value="all" @selected($all)>{{ __('brick_dadons.filter.all') }}</option></select></div>
        <button type="submit" class="btn-secondary">{{ __('brick_dadons.filter.show') }}</button>
    </form>
    @if ($people->isEmpty())<p class="card mb-4 max-w-3xl text-gray-600">{{ __('brick_dadons.none') }}</p>
    @else
        <dl class="mb-4 grid max-w-4xl grid-cols-2 gap-2 sm:grid-cols-5">@foreach ($total as $k => $n)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('brick_dadons.columns.'.$k) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($n) }}</dd></div>@endforeach</dl>
        <ul class="card mb-4 max-w-4xl divide-y divide-gray-100 !p-0">
            @foreach ($people as $id => $p) @php $old = $now === null ? 0 : (int) $p['rows']->filter(fn (array $r) => (string) $r['dadon']->operation_id !== (string) $now->operation_id && $r['dadon']->season?->starts_on < $now->starts_on)->sum('left'); @endphp
                <li><a href="{{ route('panel.brick_dadons.person', $id) }}" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="font-medium">{{ $p['party']->name }}</span> <span class="text-sm text-gray-500">{{ __('brick_dadons.who.'.($p['contract'] ? 'sardar' : 'staff')) }}</span>
                        <span class="block text-sm text-gray-600">{{ __('brick_dadons.columns.given') }} {{ Money::show($p['given']) }}@foreach (['off', 'back', 'let'] as $k)@if ($p[$k] > 0) · {{ __('brick_dadons.columns.'.$k) }} {{ Money::show($p[$k]) }}@endif @endforeach</span>
                        @if ($old > 0)<span class="block text-sm text-gray-600">{{ __('brick_dadons.carried_n', ['sum' => Money::show($old)]) }}</span>@endif</span>
                    <span class="text-right text-sm"><span class="block font-semibold tabular-nums">{{ __('brick_dadons.columns.left') }} {{ Money::show($p['left']) }}</span>@if ($wages && ($owed[$id] ?? 0) > 0)<span class="block tabular-nums text-gray-600">{{ __('brick_dadons.columns.owed') }} {{ Money::show($owed[$id]) }}</span>@endif</span>
                </a></li>
            @endforeach
        </ul>
        <p class="mb-4 text-sm text-gray-600">{{ __('brick_dadons.people_n', ['n' => Display::number($people->count())]) }}</p>
    @endif
    <div class="space-y-4">@include('brick_dadons::partials.which') @include('brick_dadons::partials.law')</div>
</x-layouts.panel>
