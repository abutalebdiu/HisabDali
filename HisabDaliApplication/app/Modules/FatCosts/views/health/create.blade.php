{{-- M59.02 An animal is treated. Needs $cows (id => name), $cow (id or null), $today, $formKey, and what the partial of the cost needs. Added by hand (batch 36). --}}
<x-layouts.panel :title="__('dairy_costs.health.write')">
    <a href="{{ route('panel.fat_costs.health.index', array_filter(['cow' => $cow])) }}" class="btn-link !px-0">← {{ __('fat_costs.health.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('dairy_costs.health.write') }}</h1>
    @if ($cows === [])<p class="card text-gray-600">{{ __('fat_costs.no_animals') }}</p>@else
    <form method="POST" action="{{ route('panel.fat_costs.health.store') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form_key', 'units', 'form', 'kind'] as $hidden)@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.select name="cow" :label="__('fat_costs.health.animal')" :options="$cows" :value="$cow" required />
            <x-form.date name="done_on" :label="__('livestock.fields.done_on')" :value="$today" :max="$today" required />
            <div class="sm:col-span-2"><x-form.text name="seen" :label="__('livestock.fields.seen')" maxlength="300" :help="__('livestock.help.seen')" /></div>
            <x-form.text name="by_whom" :label="__('livestock.fields.by_whom')" maxlength="100" />
            <x-form.text name="name" :label="__('livestock.fields.medicine')" maxlength="120" :help="__('dairy_costs.health.medicine_help')" />
            <div class="sm:col-span-2"><x-form.text name="dose" :label="__('livestock.fields.dose')" maxlength="120" :help="__('livestock.help.dose')" /></div>
        </section>
        <fieldset class="card"><legend class="float-left mb-1 w-full font-semibold">{{ __('care_plans.give.wait') }}</legend><p class="clear-both mb-2 text-sm text-gray-600">{{ __('fat_costs.health.wait_help') }}</p>
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">@foreach (['meat', 'milk'] as $w)<x-form.number name="wait[{{ $w }}]" :label="__('livestock.waits.'.$w)" :decimals="0" />@endforeach</div></fieldset>
        @include('care_plans::partials.cost', ['units' => ['ml', 'gram', 'piece', 'litre', 'kg']])
        <section class="card grid gap-4 sm:grid-cols-2"><h2 class="font-semibold sm:col-span-2">{{ __('dairy_costs.health.next') }}</h2>
            <x-form.number name="more_days" :label="__('dairy_costs.health.more_days')" :decimals="0" :help="__('dairy_costs.health.more_help')" />
            <x-form.date name="visit_on" :label="__('dairy_costs.health.visit_on')" :min="$today" />
            <div class="sm:col-span-2"><x-form.textarea name="note" :label="__('livestock.fields.note')" maxlength="500" rows="2" /></div>
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>@endif
</x-layouts.panel>
