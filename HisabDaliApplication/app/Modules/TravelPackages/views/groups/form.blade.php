{{-- M44.01 Add or change a group: days, seats, prices as rows. Works without javascript: there are always a few empty rows. Needs $package, $group, $rows, $formKey. Added by hand (batch 27). --}}
@php
    use App\Modules\TravelPackages\Models\TravelPrice;
    $new = ! $group->exists; $title = $new ? __('travel_packages.groups.new_title', ['name' => $package->name]) : __('travel_packages.edit_title', ['name' => $group->name]);
    $f = fn (string $k) => __('travel_packages.group_fields.'.$k); $h = fn (string $k) => __('travel_packages.group_help.'.$k);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.travel_packages.show', $package) : route('panel.travel_packages.groups.show', $group) }}" class="btn-link !px-0">← {{ $new ? $package->name : $group->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $new ? route('panel.travel_packages.groups.store', $package) : route('panel.travel_packages.groups.update', $group) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @if ($new)<input type="hidden" name="form_key" value="{{ $formKey }}">@else @method('PUT') @endif
        <section class="card grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-form.text name="name" :label="$f('name')" :value="$group->name" required maxlength="120" :help="$h('name')" /></div>
            <x-form.date name="departs_on" :label="$f('departs_on')" :value="$group->departs_on?->toDateString()" required />
            <x-form.date name="returns_on" :label="$f('returns_on')" :value="$group->returns_on?->toDateString()" required />
            <x-form.number name="seats" :decimals="0" :label="$f('seats')" :value="$group->seats" required />
            <x-form.date name="book_until" :label="$f('book_until')" :value="$group->book_until?->toDateString()" :help="$h('book_until')" />
        </section>
        <section id="gather" class="card"><h2 class="font-semibold">{{ __('travel_reminders.group_fields.title') }}</h2><p class="help">{{ __('travel_reminders.group_fields.help') }}</p>
            <div class="mt-3 grid gap-4 sm:grid-cols-2"><x-form.text type="datetime-local" name="gather_at" :label="__('travel_reminders.group_fields.gather_at')" :value="\App\Modules\TravelReminders\Support\Gather::box($group->gather_at)" /><x-form.text name="gather_place" :label="__('travel_reminders.group_fields.gather_place')" :value="$group->gather_place" maxlength="120" :help="__('travel_reminders.group_fields.place_help')" /></div></section>
        <fieldset class="card"><legend class="float-left mb-1 w-full font-semibold">{{ $f('prices') }}</legend>
            <p class="help clear-both">{{ $h('prices') }}</p>@if ($package->kind === 'hajj')<p class="help">{{ $h('hajj') }}</p>@endif
            @error('prices')<p class="error">{{ $message }}</p>@enderror
            @foreach ($rows as $i => $row)
                <div class="mt-3 grid gap-3 border-t border-gray-100 pt-3 sm:grid-cols-4">
                    @if ($row['id'] ?? null)<input type="hidden" name="prices[{{ $i }}][id]" value="{{ $row['id'] }}">@endif
                    <div><label class="label" for="price_name_{{ $i }}">{{ $f('price_name') }}</label><input id="price_name_{{ $i }}" name="prices[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" maxlength="80" placeholder="{{ $h('price_name') }}" @class(['input', 'input-error' => $errors->has('prices.'.$i.'.name')])>@error('prices.'.$i.'.name')<p class="error">{{ $message }}</p>@enderror</div>
                    <div><label class="label" for="price_for_{{ $i }}">{{ $f('for_whom') }}</label><select id="price_for_{{ $i }}" name="prices[{{ $i }}][for_whom]" class="input">@foreach (TravelPrice::FOR as $key)<option value="{{ $key }}" @selected(($row['for_whom'] ?? 'adult') === $key)>{{ __('travel_packages.for_whom.'.$key) }}</option>@endforeach</select></div>
                    <div><label class="label" for="price_{{ $i }}">{{ $f('price') }}</label><input id="price_{{ $i }}" name="prices[{{ $i }}][price]" value="{{ ($row['price'] ?? null) === null ? '' : \App\Support\Display::digits((string) $row['price']) }}" inputmode="decimal" autocomplete="off" @class(['input text-right', 'input-error' => $errors->has('prices.'.$i.'.price')])>@error('prices.'.$i.'.price')<p class="error">{{ $message }}</p>@enderror</div>
                    <label class="flex items-center gap-2 text-sm sm:pt-6"><input type="checkbox" name="prices[{{ $i }}][no_seat]" value="1" @checked($row['no_seat'] ?? false) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ $f('no_seat') }}</label>
                </div>
            @endforeach
            <p class="help mt-3">{{ $h('more') }}</p>
        </fieldset>
        <section class="card grid gap-4"><x-form.checkbox name="booking_open" :label="$f('booking_open')" :checked="$group->booking_open" :help="$h('booking_open')" /><x-form.text name="notes" :label="$f('notes')" :value="$group->notes" maxlength="500" :help="$h('notes')" /></section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
