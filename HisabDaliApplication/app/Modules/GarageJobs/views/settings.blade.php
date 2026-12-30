{{-- M84.02 The rules of a garage for its job cards (/panel/garage_jobs/settings). Needs $set. Added by hand (batch 47). --}}
@php $kind = is_string(old('more_kind')) ? old('more_kind') : $set['more_kind']; @endphp
<x-layouts.panel :title="__('garage_jobs.settings.title')">
    @include('garage_jobs::partials.nav', ['at' => 'settings'])
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('garage_jobs.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.garage_jobs.settings.save') }}" class="card max-w-3xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.checkbox name="ask_yes" :label="__('garage_jobs.settings.ask_yes')" :checked="(int) $set['ask_yes'] === 1" />
        <fieldset><legend class="label">{{ __('garage_jobs.settings.more_title') }}</legend>@foreach (__('garage_jobs.settings.more') as $key => $text)<label class="flex items-center gap-2 py-1.5"><input type="radio" name="more_kind" value="{{ $key }}" @checked($kind === $key)> {{ $text }}</label>@endforeach @error('more_kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <x-form.number name="more_value" :label="__('garage_jobs.settings.more_value')" :value="$set['more_kind'] === 'any' ? null : $set['more_value']" :help="__('garage_jobs.settings.more_help')" />
        <x-form.text name="look_words" :label="__('garage_jobs.settings.look_words')" :value="$set['look_words']" maxlength="80" :help="__('garage_jobs.settings.look_help')" />
        <x-form.textarea name="slip_words" :label="__('garage_jobs.settings.slip_words')" :value="$set['slip_words']" maxlength="500" rows="3" :help="__('garage_jobs.settings.slip_help')" />
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
</x-layouts.panel>
