{{-- M48.02 A gift that is not money. Needs $givers, $party, $words, $today, $key. Added by hand (batch 30). --}}
@php $f = fn (string $k) => __('mosque_donations.fields.'.$k); $w = fn (string $k) => __('mosque_donations.things.'.$k); $title = __('mosque_donations.actions.thing'); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_donations.things.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @include('mosque_donations::partials.find', ['action' => route('panel.mosque_donations.things.create')])
    <form method="POST" action="{{ route('panel.mosque_donations.things.store') }}" class="card max-w-2xl space-y-5" novalidate autocomplete="off">
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        @include('mosque_donations::partials.who', ['nameless' => true])
        <x-form.text name="what" :label="$f('what')" maxlength="120" required />
        <div class="grid gap-4 sm:grid-cols-2"><x-form.text name="how_much" :label="$f('how_much')" maxlength="80" :help="$w('how_help')" /><x-form.date name="got_on" :label="$f('got_on')" :value="$today" required /></div>
        <x-form.text name="worth_words" :label="$f('worth_words')" maxlength="80" :help="$w('worth_help')" />
        <x-form.text name="note" :label="$f('note')" maxlength="200" />
        <x-form.checkbox name="hide_name" :label="$f('hide_name')" />
        <p class="help">{{ $w('keep') }}</p>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ __('mosque_donations.actions.save') }}</button><a href="{{ route('panel.mosque_donations.things.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
