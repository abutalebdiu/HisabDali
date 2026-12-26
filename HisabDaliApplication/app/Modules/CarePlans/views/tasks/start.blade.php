{{-- M57.03, M58.04 Start a plan for a flock or for cows: the plan first, then its days. Needs $of or null, $key, $herd, $plan or null, $plans (id => name), $days (line id => first day), $today. Added by hand (batch 35). --}}
@php $who = $of ? ($of[1] ? $of[0]->asset->name.': '.$of[1]->operation->title : $of[0]->label()) : null; @endphp
<x-layouts.panel :title="__('care_plans.start')">
    <a href="{{ $of ? route('panel.care_plans.of', $key) : route('panel.care_plans.index') }}" class="btn-link !px-0">← {{ $who ?? __('care_plans.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('care_plans.start') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $who ?? __('care_plans.start_intro') }}</p>
    @foreach (['plan', 'of', 'form'] as $f)@error($f)<p class="error mb-2" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($plans === [])
        <div class="card max-w-3xl"><p class="text-gray-600">{{ __('care_plans.no_plan_for') }}</p><a href="{{ route('panel.care_plans.plans.index') }}" class="btn-primary mt-3">{{ __('care_plans.plans_title') }}</a></div>
    @else
        <form method="GET" action="{{ route('panel.care_plans.start') }}" class="card mb-4 grid max-w-3xl items-end gap-4 sm:grid-cols-2">
            @if ($of)<input type="hidden" name="of" value="{{ $key }}">@elseif ($herd['flocks'] !== [])<x-form.select name="of" :label="__('care_plans.give.flock')" :options="$herd['flocks']" />@endif
            <x-form.select name="plan" :label="__('care_plans.singular')" :options="$plans" :value="$plan?->getKey() ?? array_key_first($plans)" />
            <button type="submit" class="btn-secondary">{{ __('care_plans.start_see') }}</button>
        </form>
        @if ($plan && ($of || $herd['animals']->isNotEmpty()))
            <form method="POST" action="{{ route('panel.care_plans.start.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf<input type="hidden" name="plan" value="{{ $plan->getKey() }}">
                <section class="card"><h2 class="font-semibold">{{ $plan->name }}</h2>
                    @if ($of)
                        <input type="hidden" name="of" value="{{ $key }}"><input type="hidden" name="set_days" value="1"><p class="mb-2 text-sm text-gray-600">{{ __('care_plans.start_days') }}</p>
                        <ul class="divide-y divide-gray-100">@foreach ($plan->steps as $s)<li class="grid items-start gap-2 py-3 sm:grid-cols-2"><div class="text-sm"><p class="font-medium">{{ $s->name }}</p><p class="text-gray-600">{{ $s->whenWords() }}</p>@if (($days[(string) $s->getKey()] ?? null) === null)<p class="text-xs text-gray-500">{{ __('care_plans.start_past') }}</p>@endif</div><x-form.date name="days[{{ $s->getKey() }}]" :label="__('care_plans.first_day')" :value="$days[(string) $s->getKey()] ?? null" :min="$today" /></li>@endforeach</ul>
                    @else
                        <p class="mb-2 text-sm text-gray-600">{{ __('care_plans.start_many') }}</p>
                        <ul class="mb-3 list-inside list-disc text-sm">@foreach ($plan->steps as $s)<li>{{ $s->name }}: {{ $s->whenWords() }}</li>@endforeach</ul>
                        <h3 class="font-medium">{{ __('care_plans.to_whom') }}</h3>@include('care_plans::partials.animals', ['animals' => $herd['animals'], 'ticked' => null])
                    @endif
                </section>
                <p class="text-sm text-gray-600">{{ __('care_plans.check') }}</p>
                <button type="submit" class="btn-primary">{{ __('care_plans.start') }}</button>
            </form>
        @endif
    @endif
</x-layouts.panel>
