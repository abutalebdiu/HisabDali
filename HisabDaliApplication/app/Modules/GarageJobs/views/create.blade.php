{{-- M84.02 A vehicle is taken in (/panel/garage_jobs/create?vehicle=…&q=…&again=…): the vehicle first (a page load), then what is wrong, the meter, the day. Needs what GarageJobController::create gives. Added by hand (batch 47). --}}
@php
    use App\Support\Access\Access; use App\Support\Display;
    $said = array_values(array_filter((array) old('problems', []), is_string(...))); $shown = max(3, count($said)); $ticked = array_filter((array) old('works', []), is_string(...));
    $chip = 'inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2.5 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50';
@endphp
<x-layouts.panel :title="__('garage_jobs.new')">
    @include('garage_jobs::partials.nav', ['at' => 'jobs'])
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('garage_jobs.new') }}</h1>
    @if ($vehicle)
        <section class="card mb-4 max-w-3xl"><p class="text-lg font-semibold">{{ $vehicle->label() }} @unless ($parent)<a href="{{ route('panel.garage_jobs.create') }}" class="ml-2 text-sm font-normal underline">{{ __('garage_jobs.form.other') }}</a>@endunless</p><p class="text-gray-700">{{ $vehicle->about() }} · {{ $vehicle->party?->name }}</p>
            @if ($parent)<p class="mt-2">{{ __('garage_jobs.form.again', ['n' => $parent->number()]) }}</p>@endif
            @if ($here)<p class="mt-2 text-sm text-amber-900">{{ __('garage_jobs.form.in_garage') }} <a href="{{ route('panel.garage_jobs.show', $here) }}" class="underline">{{ __('garage_jobs.one', ['n' => $here->number()]) }}</a></p>@endif</section>
        <div class="mb-4 max-w-3xl">@include('garage_warranties::partials.vehicle')@unless ($parent)<p class="help">{{ __('garage_jobs.form.warranty_new') }}</p>@endunless</div>
    @else
        <section class="card mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('garage_jobs.form.vehicle') }}</h2>
            <form method="GET" action="{{ route('panel.garage_jobs.create') }}" class="flex items-end gap-2" role="search"><div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('garage_jobs.form.find') }}</label><input type="search" id="find_q" name="q" value="{{ $words }}" maxlength="60" class="input text-lg"></div><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
            @if ($found !== null && $found->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('garage_jobs.form.nobody') }}</p>
            @elseif ($found)<ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $one)<li><a href="{{ route('panel.garage_jobs.create', ['vehicle' => $one->getKey()]) }}" class="block px-3 py-3 hover:bg-gray-50"><span class="font-medium">{{ $one->label() }}</span> <span class="block text-sm text-gray-600">{{ $one->about() }} · {{ $one->party?->name }}</span></a></li>@endforeach</ul>@endif
        </section>
    @endif
    <form method="POST" action="{{ route('panel.garage_jobs.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @if ($parent)<input type="hidden" name="parent_id" value="{{ $parent->getKey() }}">@elseif ($vehicle)<input type="hidden" name="vehicle_id" value="{{ $vehicle->getKey() }}">
        @else
            <details class="card" @if ($words === '' || ($found !== null && $found->isEmpty()) || $errors->any()) open @endif><summary class="cursor-pointer font-semibold">{{ __('garage_jobs.form.new_vehicle') }}</summary><div class="mt-3">@include('garage_vehicles::partials.vehicle', ['garageVehicle' => null, 'note' => false])</div>
                <h3 class="mb-2 mt-4 font-semibold">{{ __('garage_jobs.form.owner') }}</h3>@include('garage_vehicles::partials.owner', ['again' => route('panel.garage_jobs.create')])</details>
        @endif
        <section class="card"><h2 class="mb-2 font-semibold">{{ __('garage_jobs.form.problems') }}</h2>
            <div class="space-y-2">@for ($i = 0; $i < min(3, $shown); $i++)<div><label for="problem_{{ $i }}" class="sr-only">{{ __('garage_jobs.form.problem_n', ['n' => Display::number($i + 1)]) }}</label><input type="text" id="problem_{{ $i }}" name="problems[]" value="{{ $said[$i] ?? '' }}" maxlength="300" class="input" placeholder="{{ __('garage_jobs.form.problem_n', ['n' => Display::number($i + 1)]) }}">@error('problems.'.$i)<p class="error">{{ $message }}</p>@enderror</div>@endfor</div>
            <details class="mt-2" @if (count($said) > 3) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('garage_jobs.form.more_problems') }}</summary><div class="mt-2 space-y-2">@for ($i = 3; $i < max(8, count($said)); $i++)<input type="text" name="problems[]" value="{{ $said[$i] ?? '' }}" maxlength="300" class="input" aria-label="{{ __('garage_jobs.form.problem_n', ['n' => Display::number($i + 1)]) }}">@endfor</div></details>
            @if ($works->isNotEmpty())<fieldset class="mt-3"><legend class="label">{{ __('garage_jobs.fields.works') }}</legend><div class="flex flex-wrap gap-2 text-sm">@foreach ($works as $one)<label class="{{ $chip }}"><input type="checkbox" name="works[]" value="{{ $one->getKey() }}" @checked(in_array((string) $one->getKey(), $ticked, true))> {{ $one->name }}</label>@endforeach</div><p class="help">{{ __('garage_jobs.form.works_help') }}</p></fieldset>@endif
            @if ($parent)<div class="mt-3"><x-form.checkbox name="free" :label="__('garage_jobs.fields.free')" /></div>@endif
        </section>
        <section class="card"><h2 class="mb-2 font-semibold">{{ __('garage_jobs.form.came') }}</h2>@include('garage_jobs::partials.came', ['job' => null])
            <details class="mt-3" @if ($errors->hasAny(['taken_on', 'taken_time', 'note'])) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('garage_jobs.form.more') }}</summary>
                <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.date name="taken_on" :label="__('garage_jobs.fields.taken_on')" /><x-form.text type="time" name="taken_time" :label="__('garage_jobs.fields.taken_time')" /></div><div class="mt-2"><x-form.textarea name="note" :label="__('garage_jobs.fields.note')" maxlength="500" rows="2" /></div></details></section>
        @include('garage_reminders::partials.tick', ['party' => $vehicle?->party ?? $party])
        <button type="submit" class="btn-primary w-full !py-3 text-base sm:w-auto">{{ __('garage_jobs.form.save') }}</button>
    </form>
</x-layouts.panel>
