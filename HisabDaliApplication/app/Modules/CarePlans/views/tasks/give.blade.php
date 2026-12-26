{{--
    M57.03, M58.04 It was given (/panel/care_plans/give). Needs $tasks, $first,
    $of (unit, batch) or null, $key, $herd (flocks, animals to choose from),
    $kind, $waits, $today, $formKey, $back, and what partials.cost needs.
    Added by hand (batch 35).
--}}
@php
    use App\Support\TickBox; use App\Support\Display;
    $many = $tasks->count() > 1; $who = $of ? ($of[1] ? $of[0]->asset->name.': '.$of[1]->operation->title : $of[0]->label()) : ($first && ! $many ? $first->who() : null);
    $ticked = TickBox::sent('tasks') ? (array) old('tasks', []) : $tasks->pluck('id')->all();
@endphp
<x-layouts.panel :title="__('care_plans.give.title')">
    <a href="{{ $back }}" class="btn-link !px-0">← {{ $who ?? __('care_plans.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $first ? $first->name : __($herd['animals']->isNotEmpty() ? 'care_plans.give.herd' : 'care_plans.give.title') }}</h1>
    @if (! $first && ! $of && $herd['flocks'] === [] && $herd['animals']->isEmpty())
        <p class="card text-gray-600">{{ __('care_plans.nothing_due') }}</p>
    @else
    <form method="POST" action="{{ route('panel.care_plans.give.store') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form_key', 'tasks', 'tasks.*', 'of', 'kind', 'form'] as $hidden)@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($first)
            @if ($many)
                <section class="card"><h2 class="font-semibold">{{ __('care_plans.to_whom') }}</h2><p class="mb-2 text-sm text-gray-600">{{ __('care_plans.give.untick') }}</p>{{ TickBox::mark('tasks') }}
                    <div class="grid gap-x-4 gap-y-1 sm:grid-cols-2">@foreach ($tasks as $t)<label class="flex items-center gap-3 rounded-lg px-1 py-2 text-sm"><input type="checkbox" name="tasks[]" value="{{ $t->getKey() }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array((string) $t->getKey(), $ticked, true))> {{ $t->who() }}</label>@endforeach</div></section>
            @else
                <input type="hidden" name="tasks[]" value="{{ $first->getKey() }}"><p class="card !py-2 text-sm">{{ $first->who() }}@if ($first->how) · {{ $first->how }}@endif</p>
            @endif
            @if ($first->note)<p class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="note">{{ $first->note }}</p>@endif
        @elseif ($of)
            <input type="hidden" name="of" value="{{ $key }}"><p class="card !py-2 text-sm">{{ $who }}</p>
        @else
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('care_plans.to_whom') }}</h2>
                @if ($herd['flocks'] !== [])<x-form.select name="of" :label="__('care_plans.give.flock')" :options="$herd['flocks']" />@endif
                @if ($herd['animals']->isNotEmpty())<p class="text-sm text-gray-600">{{ __('care_plans.give.untick') }}</p>@include('care_plans::partials.animals', ['animals' => $herd['animals'], 'ticked' => null])@else @error('units')<p class="error">{{ $message }}</p>@enderror @endif
            </section>
        @endif
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.date name="done_on" :label="__('livestock.fields.done_on')" :value="$today" :max="$today" required />
            @if ($first)<input type="hidden" name="kind" value="{{ $first->kind }}"><input type="hidden" name="name" value="{{ $first->name }}">@error('name')<p class="error">{{ $message }}</p>@enderror
            @else<x-form.select name="kind" :label="__('care_plans.step.kind')" :options="(array) __('care_plans.kinds')" :value="$kind" required /><x-form.text name="name" :label="__('care_plans.step.name')" maxlength="120" required />@endif
            <x-form.text name="by_whom" :label="__('livestock.fields.by_whom')" maxlength="100" />
            @if (! $first)<div class="grid grid-cols-2 gap-3"><x-form.number name="every" :label="__('care_plans.give.again')" :decimals="0" /><x-form.select name="every_unit" :label="__('livestock.fields.unit')" :options="['day' => __('care_plans.units.day'), 'month' => __('care_plans.units.month')]" value="month" /><p class="help col-span-2 !mt-0">{{ __('care_plans.give.again_help') }}</p></div>@endif
        </section>
        @if (! $first || $first->kind !== 'other')
            <fieldset class="card"><legend class="float-left mb-1 w-full font-semibold">{{ __('care_plans.give.wait') }}</legend><p class="clear-both mb-2 text-sm text-gray-600">{{ __('care_plans.give.wait_help') }}</p>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">@foreach ($waits as $w)<x-form.number name="wait[{{ $w }}]" :label="__('livestock.waits.'.$w)" :decimals="0" />@endforeach</div></fieldset>
            @include('care_plans::partials.cost', ['units' => ['ml', 'gram', 'piece', 'litre', 'kg']])
            @if ($many || $herd['animals']->isNotEmpty())<p class="text-sm text-gray-600">{{ __('care_plans.give.shared') }}</p>@endif
        @else<input type="hidden" name="source" value="none">@endif
        <details class="card" @if ($errors->hasAny(['seen', 'dose', 'note'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('care_plans.give.more') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2"><x-form.text name="dose" :label="__('livestock.fields.dose')" maxlength="120" :help="__('livestock.help.dose')" /><x-form.text name="seen" :label="__('livestock.fields.seen')" maxlength="300" /><div class="sm:col-span-2"><x-form.textarea name="note" :label="__('livestock.fields.note')" maxlength="300" /></div></div></details>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
    @endif
</x-layouts.panel>
