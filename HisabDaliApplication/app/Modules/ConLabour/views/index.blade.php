{{-- M45.03 Days of attendance by site (/panel/con_labour). Needs what LabourController::index gives. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $record = Access::allows('service.contractor.labour.record'); @endphp
<x-layouts.panel :title="__('con_labour.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_labour.title') }}</h1><p class="mt-1 text-sm text-gray-600">{{ __('con_labour.intro') }}</p></div>
        @if ($record && $projects !== [] && $people)<a href="{{ route('panel.con_labour.sheet', array_filter(['project' => $project?->getKey()])) }}" class="btn-primary w-full justify-center sm:w-auto">{{ __('con_labour.buttons.today') }}</a>@endif
    </div>
    @include('con_labour::partials.nav', ['at' => 'index'])

    @if ($projects === [])
        <p class="card mb-4 text-sm">{{ __('con_labour.no_site') }} @if (Route::has('panel.con_projects.index'))@allowed('service.contractor.project.view')<a href="{{ route('panel.con_projects.index') }}" class="btn-link">{{ __('con_labour.to_projects') }}</a>@endallowed @endif</p>
    @elseif (! $people)
        <p class="card mb-4 text-sm">{{ __('con_labour.no_workers') }} <a href="{{ route('panel.con_labour.workers') }}#add" class="btn-link">{{ __('con_labour.nav.workers') }}</a></p>
    @endif

    <dl class="mb-4 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('con_labour.here_today') }}</dt><dd class="text-lg font-semibold">{{ __('con_labour.people_n', ['n' => Display::number($here)]) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('con_labour.owed') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($owed) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('con_labour.this_week') }}</dt><dd class="text-lg font-semibold">{{ __('con_labour.days_n', ['n' => Display::quantity($sums['days'])]) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('con_labour.wage') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($sums['wage']) }}</dd></div>
    </dl>

    <form method="GET" action="{{ route('panel.con_labour.index') }}" class="mb-3 grid grid-cols-2 items-end gap-2 sm:flex sm:flex-wrap">
        <div class="col-span-2"><label for="f_project" class="label">{{ __('con_labour.fields.project_id') }}</label><select id="f_project" name="project" class="input"><option value="">{{ __('con_labour.every_site') }}</option>@foreach ($projects as $id => $name)<option value="{{ $id }}" @selected((string) $project?->getKey() === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        <div><label for="f_from" class="label">{{ __('con_labour.fields.from') }}</label><input type="date" id="f_from" name="from" value="{{ $from }}" class="input"></div>
        <div><label for="f_to" class="label">{{ __('con_labour.fields.date_to') }}</label><input type="date" id="f_to" name="to" value="{{ $to }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('con_labour.buttons.show') }}</button>
        <a href="{{ route('panel.con_labour.paper', array_filter(['project' => $project?->getKey(), 'from' => $from, 'to' => $to])) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __('con_labour.buttons.paper') }}</a>
    </form>

    @if ($days->isEmpty())
        <p class="card text-gray-600">{{ __('con_labour.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($days as $d) @php $site = $names[(string) $d->operation_id] ?? null; @endphp
                <li><a href="{{ $site ? route('panel.con_labour.day', [$site->getKey(), $d->worked_on->toDateString()]) : '#' }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block font-medium">{{ Display::date($d->worked_on) }}</span><span class="block truncate text-sm text-gray-600">{{ $site?->name }}</span></span>
                    <span class="shrink-0 text-right text-sm"><span class="block font-semibold tabular-nums">{{ Money::show((int) $d->wage) }}</span><span class="text-gray-600">{{ __('con_labour.people_n', ['n' => Display::number((int) $d->people)]) }}</span></span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $days->links() }}</div>
    @endif
</x-layouts.panel>
