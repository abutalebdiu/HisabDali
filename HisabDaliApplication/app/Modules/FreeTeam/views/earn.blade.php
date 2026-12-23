{{-- M47.04 Writing what somebody earned on a project (/panel/free_team/people/{person}/earn). Needs what TeamWorkController::create gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeTeam\Support\Earnings; use App\Modules\Ledger\Support\Money; use App\Support\Display; $was = old('basis'); $wasWork = (string) old('work_id'); $isHours = $was === 'hours'; $isFree = $was === 'piece' && $wasWork === ''; @endphp
<x-layouts.panel :title="__('free_team.earn.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_team.person', $person) }}" class="btn-link !px-0">← {{ $person->name() }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('free_team.earn.title') }}: {{ $person->name() }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('free_team.earn.help') }}</p>
    <form method="GET" action="{{ route('panel.free_team.earn', $person) }}" class="mb-4 flex max-w-3xl flex-wrap items-end gap-2">
        <div class="min-w-0 flex-1"><label for="p_project" class="label">{{ __('free_team.fields.project_id') }}</label><select id="p_project" name="project" class="input"><option value="">{{ __('free_team.earn.pick') }}</option>@foreach ($projects as $id => $name)<option value="{{ $id }}" @selected((string) $project?->getKey() === (string) $id)>{{ $name }}</option>@endforeach</select></div>
        <div><label for="p_until" class="label">{{ __('free_team.earn.until') }}</label><input type="date" id="p_until" name="until" value="{{ $until }}" max="{{ $today }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('free_team.buttons.show') }}</button>
    </form>
    @foreach (['form', 'project_id', 'work_id', 'person_id'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($projects === [])<p class="card max-w-3xl text-gray-600">{{ __('free_team.earn.no_project') }}</p>@endif
    @if ($project)
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('free_team.bases.hours') }}</h2>
            @if ($minutes > 0)
                <p class="mt-1 text-sm">{{ __('free_team.earn.hours', ['time' => Earnings::time($minutes), 'date' => Display::date(\Illuminate\Support\Carbon::parse($until))]) }}</p>
                <form method="POST" action="{{ route('panel.free_team.earn.store', $person) }}" class="mt-2 grid items-end gap-3 sm:grid-cols-3" novalidate>@csrf
                    <input type="hidden" name="basis" value="hours"><input type="hidden" name="project_id" value="{{ $project->getKey() }}"><input type="hidden" name="day" value="{{ $until }}"><input type="hidden" name="form_key" value="{{ $isHours ? old('form_key') : $formKey() }}">
                    <div><label class="label" for="e_hour">{{ __('free_team.fields.hour') }}</label><input id="e_hour" name="hour" class="input" inputmode="decimal" autocomplete="off" required value="{{ $isHours ? old('hour') : ($person->hour_paisa ? Display::number(Money::toTaka($person->hour_paisa)) : '') }}"></div>
                    <div><label class="label" for="e_hwhat">{{ __('free_team.fields.what_free') }}</label><input id="e_hwhat" name="what" class="input" maxlength="120" value="{{ $isHours ? old('what') : '' }}"></div>
                    <button type="submit" class="btn-primary justify-center">{{ __('free_team.buttons.write') }}</button>
                </form>
                @if ($isHours)@foreach (['hour', 'day', 'what'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach @endif
                <p class="help">{{ __('free_team.earn.rate_help') }}</p>
            @else<p class="mt-1 text-sm text-gray-600">{{ __('free_team.earn.no_hours', ['date' => Display::date(\Illuminate\Support\Carbon::parse($until))]) }}</p>@endif
        </section>
        @foreach ($works as $w) @php $id = (string) $w->getKey(); $here = $was !== null && $wasWork === $id; $sofar = $done[$id]; $percent = $w->basis === 'percent'; $left = $percent ? null : max(0, $w->total_paisa - $sofar); $f = $percent ? 'base' : 'amount'; @endphp
            <section id="w{{ $id }}" class="card mb-4 max-w-3xl"><div class="flex justify-between gap-3"><h2 class="font-semibold">{{ $w->what }}</h2><span class="shrink-0 text-right text-sm">@include('free_team::partials.work_sum', ['w' => $w, 'sofar' => $sofar])</span></div>
                <form method="POST" action="{{ route('panel.free_team.earn.store', $person) }}" class="mt-2 space-y-3" novalidate>@csrf
                    <input type="hidden" name="basis" value="{{ $w->basis }}"><input type="hidden" name="work_id" value="{{ $id }}"><input type="hidden" name="project_id" value="{{ $project->getKey() }}"><input type="hidden" name="form_key" value="{{ $here ? old('form_key') : $formKey() }}">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="a_{{ $id }}">{{ __('free_team.fields.'.$f) }}</label><input id="a_{{ $id }}" name="{{ $f }}" class="input" inputmode="decimal" autocomplete="off" value="{{ $here ? old($f) : (($percent ? $received : $left) > 0 ? Display::number(Money::toTaka($percent ? $received : $left)) : '') }}">@if ($percent)<p class="help">{{ __('free_team.earn.base_help', ['sum' => Money::show($received)]) }}</p>@endif @if ($here)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endif</div>
                        <div><label class="label" for="d_{{ $id }}">{{ __('free_team.fields.day') }}</label><input type="date" id="d_{{ $id }}" name="day" class="input" max="{{ $today }}" value="{{ $here ? old('day') : $today }}">@if ($here)@error('day')<p class="error" role="alert">{{ $message }}</p>@enderror @endif</div>
                    </div>
                    @if ($here)@error('over')<div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="alert"><p>{{ $message }}</p><label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="yes" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600">{{ __('free_team.earn.yes') }}</label><label class="label mt-2" for="o_{{ $id }}">{{ __('free_team.fields.over') }}</label><input id="o_{{ $id }}" name="over" class="input" maxlength="250" value="{{ old('over') }}"></div>@enderror @endif
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="finished" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked($here && old('finished'))>{{ __('free_team.earn.finished') }}</label>
                    <button type="submit" class="btn-primary">{{ __('free_team.buttons.write') }}</button>
                </form></section>
        @endforeach
        <details class="card mb-4 max-w-3xl" @if ($isFree || $minutes === 0 && $works->isEmpty()) open @endif><summary class="cursor-pointer font-semibold">{{ __('free_team.earn.free') }}</summary>
            <form method="POST" action="{{ route('panel.free_team.earn.store', $person) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf
                <input type="hidden" name="basis" value="piece"><input type="hidden" name="project_id" value="{{ $project->getKey() }}"><input type="hidden" name="form_key" value="{{ $isFree ? old('form_key') : $formKey() }}">
                <div class="sm:col-span-2"><label class="label" for="f_what">{{ __('free_team.fields.what') }}</label><input id="f_what" name="what" class="input" maxlength="120" value="{{ $isFree ? old('what') : '' }}">@if ($isFree)@error('what')<p class="error" role="alert">{{ $message }}</p>@enderror @endif</div>
                <div><label class="label" for="f_amount">{{ __('free_team.fields.amount') }}</label><input id="f_amount" name="amount" class="input" inputmode="decimal" autocomplete="off" value="{{ $isFree ? old('amount') : '' }}">@if ($isFree)@error('amount')<p class="error" role="alert">{{ $message }}</p>@enderror @endif</div>
                <div><label class="label" for="f_day">{{ __('free_team.fields.day') }}</label><input type="date" id="f_day" name="day" class="input" max="{{ $today }}" value="{{ $isFree ? old('day') : $today }}">@if ($isFree)@error('day')<p class="error" role="alert">{{ $message }}</p>@enderror @endif</div>
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('free_team.buttons.write') }}</button></div>
            </form></details>
    @endif
</x-layouts.panel>
