{{-- M47.01 What of a project stands on no invoice yet; the ticked ones become a draft (M47.02). Needs $project, $ready (ToBill::of()), $until, $today, $round, $waiting (minutes), $formKey. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProjects\Support\Fx; use App\Modules\FreeProjects\Support\Milestones; use App\Modules\FreeTime\Support\Minutes; use App\Support\Display; use Carbon\CarbonImmutable;
    $empty = $ready['milestones']->isEmpty() && $ready['months'] === [] && $ready['minutes'] === 0 && $ready['rest'] === 0; $thisMonth = substr($today, 0, 8).'01'; $row = 'flex items-start gap-3 rounded-lg border border-gray-200 px-3 py-3'; $box = 'mt-0.5 size-5 rounded border-gray-300 text-emerald-600';
@endphp
<x-layouts.panel :title="__('free_projects.bill.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_projects.show', $project) }}" class="btn-link !px-0">← {{ $project->name }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_projects.bill.title') }}</h1><p class="mb-3 text-gray-700">{{ $project->label() }}</p>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('free_projects.bill.intro') }}</p>
    @if ($project->hour_minor !== null || $ready['minutes'] > 0)<form method="GET" class="mb-4 flex max-w-md items-end gap-2"><div class="flex-1"><x-form.date name="until" :label="__('free_projects.bill.until')" :value="$until" :max="$today" /></div><button type="submit" class="btn-secondary">{{ __('free_projects.bill.look') }}</button></form>@endif
    @if ($waiting > 0)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('free_projects.bill.waiting', ['time' => Minutes::show($waiting)]) }}</p>@endif
    @error('bill')<p class="error mb-3">{{ $message }}</p>@enderror
    @if ($empty)<p class="card text-gray-600">{{ __('free_projects.bill.nothing') }}</p>
    @else<form method="POST" action="{{ route('panel.free_projects.bill.store', $project) }}" class="max-w-3xl space-y-4">@csrf<input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="until" value="{{ $until }}">
        @if ($ready['milestones']->isNotEmpty())<fieldset class="card space-y-2"><legend class="float-left mb-2 w-full font-semibold">{{ __('free_projects.bill.milestones') }}</legend>
            @foreach ($ready['milestones'] as $m)<label class="{{ $row }}"><input type="checkbox" name="milestones[]" value="{{ $m->getKey() }}" checked class="{{ $box }}"><span class="min-w-0 flex-1">{{ $m->name }}</span><span class="font-semibold tabular-nums">{{ Fx::show($m->price_minor, $project->currency) }}</span></label>@endforeach</fieldset>@endif
        @if ($ready['months'] !== [])<fieldset class="card space-y-2"><legend class="float-left mb-2 w-full font-semibold">{{ __('free_projects.bill.months') }}</legend>
            @foreach ($ready['months'] as $month)<label class="{{ $row }}"><input type="checkbox" name="months[]" value="{{ $month }}" @checked($month < $thisMonth || $project->completed_on) class="{{ $box }}"><span class="min-w-0 flex-1">{{ Milestones::monthName(CarbonImmutable::parse($month)) }}</span><span class="font-semibold tabular-nums">{{ Fx::show($project->price_minor, $project->currency) }}</span></label>@endforeach</fieldset>@endif
        @if ($ready['minutes'] > 0)<fieldset class="card space-y-3"><legend class="float-left mb-2 w-full font-semibold">{{ __('free_projects.bill.time') }}</legend>
            <label class="{{ $row }}"><input type="checkbox" name="time" value="1" @checked($project->kind === 'hourly') class="{{ $box }}"><span class="min-w-0 flex-1">{{ __('free_projects.bill.time_line', ['hours' => Minutes::show($ready['minutes']), 'count' => Display::number($ready['time']->count())]) }}</span>@if ($project->hour_minor !== null)<span class="tabular-nums text-gray-700">{{ Fx::show($project->hour_minor, $project->currency) }} {{ __('free_projects.per.hourly') }}</span>@endif</label>
            @if ($project->hour_minor === null)<p class="help">{{ __('free_projects.bill.no_hour_price') }}</p>@endif @if ($round > 1)<p class="help">{{ __('free_projects.bill.rounded', ['n' => Display::number($round)]) }}</p>@endif
            <div class="flex flex-wrap gap-4 text-sm"><span class="text-gray-600">{{ __('free_projects.bill.how') }}:</span>@foreach (['one', 'day'] as $how)<label class="flex items-center gap-2"><input type="radio" name="how" value="{{ $how }}" @checked($how === 'one')>{{ __('free_projects.bill.'.$how) }}</label>@endforeach</div></fieldset>@endif
        @if ($ready['rest'] > 0)<label class="card flex items-start gap-3"><input type="checkbox" name="rest" value="1" @checked($project->state === 'completed') class="{{ $box }}"><span class="min-w-0 flex-1">{{ __('free_projects.bill.rest') }}</span><span class="font-semibold tabular-nums">{{ Fx::show($ready['rest'], $project->currency) }}</span></label>@endif
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('free_projects.bill.make') }}</button>
    </form>@endif
</x-layouts.panel>
