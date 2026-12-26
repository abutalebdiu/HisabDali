{{-- M57.03, M58.04 A day by hand, or a course of so many days. Needs $of or null, $key, $herd, $today, $formKey. Added by hand (batch 35). --}}
@php $who = $of ? ($of[1] ? $of[0]->asset->name.': '.$of[1]->operation->title : $of[0]->label()) : null; @endphp
<x-layouts.panel :title="__('care_plans.add')">
    <a href="{{ $of ? route('panel.care_plans.of', $key) : route('panel.care_plans.index') }}" class="btn-link !px-0">← {{ $who ?? __('care_plans.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('care_plans.add') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('care_plans.add_intro') }}</p>
    <form method="POST" action="{{ route('panel.care_plans.tasks.store') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form_key', 'who', 'form'] as $hidden)@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($of)<input type="hidden" name="of" value="{{ $key }}">@error('of')<p class="error">{{ $message }}</p>@enderror
        @else
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('care_plans.to_whom') }}</h2>
                @if ($herd['flocks'] !== [])<x-form.select name="of" :label="__('care_plans.give.flock')" :options="$herd['flocks']" />@endif
                @if ($herd['animals']->isNotEmpty())@include('care_plans::partials.animals', ['animals' => $herd['animals'], 'ticked' => []])@else @error('units')<p class="error">{{ $message }}</p>@enderror @endif</section>
        @endif
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.select name="kind" :label="__('care_plans.step.kind')" :options="(array) __('care_plans.kinds')" value="vaccine" required />
            <x-form.text name="name" :label="__('care_plans.step.name')" maxlength="120" required />
            <x-form.date name="due_on" :label="__('care_plans.due_on')" :value="$today" :min="$today" required />
            <x-form.number name="days" :label="__('care_plans.days')" :decimals="0" :help="__('care_plans.days_help')" />
            <x-form.text name="how" :label="__('care_plans.step.how')" maxlength="120" />
            <x-form.number name="remind_days" :label="__('care_plans.step.remind_days')" :decimals="0" :value="1" />
            <div class="grid grid-cols-2 gap-3"><x-form.number name="every" :label="__('care_plans.step.every')" :decimals="0" /><x-form.select name="every_unit" :label="__('livestock.fields.unit')" :options="['day' => __('care_plans.units.day'), 'month' => __('care_plans.units.month')]" value="month" /><p class="help col-span-2 !mt-0">{{ __('care_plans.give.again_help') }}</p></div>
            <x-form.text name="note" :label="__('care_plans.step.note')" maxlength="300" />
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
