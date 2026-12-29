{{-- M78.03 A vaccine that was given: animals of one owner, which vaccine, the next day. Needs $animal, $others, $picked, $planned, $visit, $names, $stock, $today, $formKey, $byName, $listed. Added by hand (batch 45). --}}
@php use App\Support\Display; $name = $planned?->name; @endphp
<x-layouts.panel :title="__('vet_vaccines.new')">
    <a href="{{ route('panel.vet_vaccines.index') }}" class="btn-link !px-0">← {{ __('vet_vaccines.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('vet_vaccines.new') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('vet_vaccines.form.owner', ['name' => $animal->party->name]) }}@if ($planned) · {{ __('vet_vaccines.form.planned', ['day' => Display::date($planned->due_on)]) }}@endif @if ($visit) · {{ $visit->label() }}@endif</p>
    <form method="POST" action="{{ route('panel.vet_vaccines.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @if ($planned)<input type="hidden" name="planned" value="{{ $planned->id }}">@endif
        @if ($visit)<input type="hidden" name="visit_id" value="{{ $visit->id }}">@endif
        <section class="card space-y-4">
            <x-form.checkboxes name="animals" :label="__('vet_vaccines.form.which')" :options="$others->mapWithKeys(fn ($a) => [(string) $a->id => $a->label()])->all()" :value="$picked" required />
            <x-form.text name="name" :label="__('vet_vaccines.fields.name')" :value="$name" maxlength="80" list="vet_vaccine_names" autocomplete="off" :help="__('vet_vaccines.form.name_help')" />
            <datalist id="vet_vaccine_names">@foreach ($names as $one)<option value="{{ $one }}"></option>@endforeach</datalist>
            @if ($stock !== [])<x-form.select name="stock" :label="__('vet_vaccines.fields.stock')" :options="$stock" :help="__('vet_vaccines.form.stock_help')" />@endif
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.date name="given_on" :label="__('vet_vaccines.fields.given_on')" :value="$today" :max="$today" required />
                <x-form.date name="next_on" :label="__('vet_vaccines.fields.next_on')" :help="__('vet_vaccines.form.next_help')" />
            </div>
            @if ($listed->isNotEmpty())<p class="help !mt-0">{{ __('vet_vaccines.form.listed') }} {{ $listed->map(fn ($k) => $k->name.': '.$k->againText())->implode(', ') }}</p>@endif
            <x-form.checkbox name="no_next" :label="__('vet_vaccines.fields.no_next')" />
        </section>
        <details class="card" @if ($errors->hasAny(['lot_word', 'by_name', 'note'])) open @endif><summary class="cursor-pointer font-medium">{{ __('vet_vaccines.form.more') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <x-form.text name="lot_word" :label="__('vet_vaccines.fields.lot_word')" maxlength="40" :help="__('vet_vaccines.form.lot_help')" />
                <x-form.text name="by_name" :label="__('vet_vaccines.fields.by_name')" :value="$byName" maxlength="80" />
                <x-form.text name="note" :label="__('vet_vaccines.fields.note')" maxlength="200" />
            </div></details>
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('vet_vaccines.form.save') }}</button><a href="{{ route('panel.vet_vaccines.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        <p class="text-sm text-gray-600">{{ __('vet_vaccines.form.vet') }}</p>
    </form>
</x-layouts.panel>
