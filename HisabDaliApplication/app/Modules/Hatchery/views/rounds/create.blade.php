{{-- M85.05 A new round. Needs $run (empty), $brood, $broods, $ponds, $species, $formKey, $today. Added by hand (batch 47). --}}
<x-layouts.panel :title="__('hatchery.new_round')">
    <a href="{{ route('panel.hatchery.rounds.index') }}" class="btn-link !px-0">← {{ __('hatchery.rounds') }}</a>
    <h1 class="my-3 text-xl font-semibold sm:text-2xl">{{ __('hatchery.new_round') }}</h1>
    <form method="POST" action="{{ route('panel.hatchery.rounds.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        <section class="card space-y-3" aria-label="{{ __('hatchery.parts.brood') }}">
            <x-form.date name="day" :label="__('hatchery.fields.day')" :value="$today" :max="$today" required />
            @if ($broods !== [])<x-form.select name="hatch_brood_id" :label="__('hatchery.fields.hatch_brood_id')" :options="$broods" :value="$brood ?? (count($broods) === 1 ? array_key_first($broods) : null)" :help="__('hatchery.help.brood')" />@endif
            <x-form.text name="species" :label="__('hatchery.fields.species')" maxlength="80" list="hatch_species" :help="__('hatchery.help.species')" />@include('hatchery::partials.species')
            <div class="grid grid-cols-2 gap-3"><x-form.number name="females" :label="__('hatchery.fields.females')" :decimals="0" class="text-lg" /><x-form.number name="males" :label="__('hatchery.fields.males')" :decimals="0" class="text-lg" /></div>
        </section>
        <section class="card space-y-3" aria-label="{{ __('hatchery.parts.work') }}"><h2 class="font-semibold">{{ __('hatchery.parts.work') }}</h2><p class="help">{{ __('hatchery.help.later') }}</p>@include('hatchery::rounds._work')</section>
        <button type="submit" class="btn-primary w-full justify-center text-lg sm:w-auto">{{ __('hatchery.save') }}</button>
    </form>
</x-layouts.panel>
