{{-- M72.03 Give money ahead: to whom, for which season, how much (/panel/brick_dadons/give?party=…). Needs what BrickDadonController::create gives. Added by hand (batch 42). --}}
@php $again = is_string(old('form_key')); $chosen = is_string(old('party_id')) ? old('party_id') : $party; $f = fn (string $k) => __('brick_dadons.fields.'.$k); $groups = array_filter($people); @endphp
<x-layouts.panel :title="__('brick_dadons.give.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('brick_dadons.give.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('brick_dadons.give.help') }}</p>
    @include('brick_dadons::partials.nav', ['at' => 'give'])
    @if ($seasons === [])<p class="card mb-4 max-w-3xl">{{ __('brick_dadons.no_season') }} @allowed('commerce.brick.season.manage')<a href="{{ route('panel.brick_seasons.create') }}" class="btn-link !px-0">{{ __('brick_dadons.to_season') }}</a>@endallowed</p>
    @elseif ($groups === [])<p class="card mb-4 max-w-3xl">{{ __('brick_dadons.nobody') }} <a href="{{ route('panel.brick_sardars.create') }}" class="btn-link !px-0">+ {{ __('brick_sardars.singular') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.brick_dadons.store') }}" class="card mb-4 grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $again ? old('form_key') : $formKey }}">
            <div class="sm:col-span-2"><label for="party_id" class="label">{{ $f('party_id') }} <span class="text-red-600">*</span></label>
                <select id="party_id" name="party_id" required class="input"><option value="">{{ __('ui.select_one') }}</option>@foreach ($groups as $kind => $names)<optgroup label="{{ __('brick_dadons.who.'.($kind === 'sardars' ? 'sardar' : 'staff')) }}">@foreach ($names as $id => $name)<option value="{{ $id }}" @selected($chosen === $id)>{{ $name }}</option>@endforeach</optgroup>@endforeach</select>
                @error('party_id')<p class="error">{{ $message }}</p>@enderror
                @if (! $hrOn)<p class="help">{{ __('brick_dadons.hr_note') }}</p>@endif</div>
            <x-form.number name="amount" :label="$f('amount')" required class="text-2xl" /><x-form.date name="day" :label="$f('day')" :value="$today" required />
            <x-form.select name="operation_id" :label="$f('operation_id')" :options="$seasons" :value="$season" required /><x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" required />
            <div class="sm:col-span-2"><x-form.text name="words" :label="$f('words')" maxlength="200" /></div>
            <p class="text-sm text-gray-600 sm:col-span-2">{{ __('brick_dadons.give.free') }}</p>
            <div class="sm:col-span-2"><button type="submit" class="btn-primary py-3">{{ __('brick_dadons.give.button') }}</button></div>
        </form>
    @endif
    <div class="space-y-4">@include('brick_dadons::partials.which') @include('brick_dadons::partials.law')</div>
</x-layouts.panel>
