{{-- M30.02 Start a batch or put fish into a pond. Needs $unit, $running, $today, $formKey, $rows. Added by hand (batch 25). --}}
@php $pond = $unit->isPond(); @endphp
<x-layouts.panel :title="__($pond ? 'livestock.cycle_new' : 'livestock.batch_new')">
    <a href="{{ route('panel.livestock.show', $unit) }}" class="btn-link !px-0">← {{ $unit->label() }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __($pond ? 'livestock.cycle_new' : 'livestock.batch_new') }}</h1>
    @if ($pond && $running)
        <p class="card text-sm text-gray-700">{{ __('livestock.errors.pond_running') }} <a href="{{ route('panel.livestock.batches.show', $running) }}" class="underline">{{ $running->label() }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.livestock.batches.store', $unit) }}" class="max-w-3xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @error('form_key')<p class="error" role="alert">{{ $message }}</p>@enderror
            <section class="card space-y-3">@include('livestock::batches._rows', ['open' => $pond ? 3 : 1])</section>
            <section class="card grid gap-4 sm:grid-cols-2">
                <x-form.date name="starts_on" :label="__('livestock.fields.starts_on')" :value="$today" :max="$today" required />
                <fieldset><legend class="label">{{ __('livestock.fields.why') }}</legend><div class="flex flex-wrap gap-2 text-sm">@foreach (['had', 'bought', 'born'] as $why)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="why" value="{{ $why }}" class="h-5 w-5" @checked(old('why', $pond ? 'bought' : 'had') === $why)> {{ __('livestock.whys.'.$why) }}</label>@endforeach</div>@error('why')<p class="error">{{ $message }}</p>@enderror
                    <p class="help">{{ __('livestock.help.bought') }}</p></fieldset>
                <x-form.number name="age_days" :label="__('livestock.fields.age_days')" :decimals="0" />
                <x-form.text name="source" :label="__('livestock.fields.source')" maxlength="120" :help="__('livestock.help.source')" />
                @if (! $pond)<x-form.text name="breed" :label="__('livestock.fields.breed')" :value="$unit->breed" maxlength="80" />@endif
                <x-form.text name="title" :label="__('livestock.fields.title')" maxlength="100" :help="__('livestock.help.title')" />
                <div class="sm:col-span-2"><x-form.textarea name="note" :label="__('livestock.fields.note')" maxlength="300" /></div>
            </section>
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('livestock.batch_open') }}</button>
        </form>
    @endif
</x-layouts.panel>
