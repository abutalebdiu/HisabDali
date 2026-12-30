{{-- M57.03, M58.04 All vaccines and medicine of one flock or cow. Needs $unit, $batch, $key, $who, $open, $past, $today, $options (plans for it), $runs. Added by hand (batch 35). --}}
@php
    use App\Support\Display;
    $home = $batch !== null ? (Route::has('panel.poultry_flocks.show') ? route('panel.poultry_flocks.show', $batch) : null) : (Route::has('panel.dairy_cows.show') && \App\Modules\Reports\Support\ModuleSwitch::on(\App\Support\Access\CurrentBusiness::get(), 'M58') ? route('panel.dairy_cows.show', $unit) : null);
@endphp
<x-layouts.panel :title="$who">
    <a href="{{ $home ?? route('panel.care_plans.index') }}" class="btn-link !px-0">← {{ $home ? $who : __('care_plans.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('care_plans.title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $who }}</p>
    @if (! $runs)<p class="card mb-4 text-sm text-gray-600">{{ __('care_plans.over') }}</p>@endif
    <div class="mb-4 flex flex-wrap gap-2">
        @if ($runs)
            @allowed('agri.livestock.record.create')<a href="{{ route('panel.care_plans.give', ['of' => $key]) }}" class="btn-primary">{{ __('care_plans.give.title') }}</a><a href="{{ route('panel.care_plans.tasks.create', ['of' => $key]) }}" class="btn-secondary">+ {{ __('care_plans.add') }}</a>@endallowed
            @allowed('agri.livestock.plan.manage')<a href="{{ route('panel.care_plans.start', ['of' => $key]) }}" class="btn-secondary">{{ __('care_plans.start') }}</a>@endallowed
        @endif
        @if ($open->isNotEmpty() || $past->isNotEmpty())<a href="{{ route('panel.care_plans.paper', $key) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('care_plans.print') }}</a>@endif
        <a href="{{ route('panel.care_plans.index') }}" class="btn-secondary">{{ __('care_plans.title') }}</a>
    </div>
    <section class="card mb-4" aria-labelledby="care-coming"><h2 id="care-coming" class="font-semibold">{{ __('care_plans.coming') }}</h2>
        @if ($open->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('care_plans.none_coming') }}</p>@endif
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($open as $t)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <a href="{{ route('panel.care_plans.tasks.show', $t) }}" class="min-w-0"><span class="font-medium">@include('care_plans::partials.day', ['day' => $t->due_on, 'today' => $today])</span> · {{ $t->name }}@if ($t->how) <span class="text-gray-600">({{ $t->how }})</span>@endif @if (! $t->rests && $t->due_on->toDateString() < $today) <span class="text-xs text-amber-800">({{ __('care_plans.late') }})</span>@endif</a>
                    @if (! $t->rests)@allowed('agri.livestock.record.create')<a href="{{ route('panel.care_plans.give', ['tasks' => [$t->getKey()]]) }}" class="btn-secondary !py-1">{{ __('care_plans.given') }}</a>@endallowed @endif
                </li>
            @endforeach
        </ul>
    </section>
    <section class="card mb-4" aria-labelledby="care-past"><h2 id="care-past" class="font-semibold">{{ __('care_plans.past') }}</h2>
        @if ($past->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('care_plans.none_past') }}</p>@endif
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($past as $t)
                <li class="py-2"><a href="{{ route('panel.care_plans.tasks.show', $t) }}"><span class="font-medium">{{ $t->name }}</span> · {{ $t->state === 'done' && $t->record ? __('care_plans.given_on', ['day' => Display::date($t->record->done_on)]) : __('care_plans.states.dropped').' ('.Display::date($t->due_on).')' }}</a></li>
            @endforeach
        </ul>
    </section>
    <p class="text-xs text-gray-500">{{ __('care_plans.check') }}</p>
</x-layouts.panel>
