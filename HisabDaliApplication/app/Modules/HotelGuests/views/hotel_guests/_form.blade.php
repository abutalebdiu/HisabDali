{{-- M69.03 The fields of one guest, for the check-in ($at = "guests[0]") and the guest book ($at = ''). Needs $at, $guest (or null), $first, $rooms, $name (what stands in the box at the start). Started by hisab:crud hotel_guests, then by hand (batch 41). No box for a number or a picture: a paper has a page of its own, and only while it is open. --}}
@php
    use App\Modules\HotelGuests\Models\HotelGuest;
    $box = fn (string $k) => $at === '' ? $k : $at.'['.$k.']'; $dot = $at === '' ? '' : str_replace(['[', ']'], ['.', ''], $at).'.'; $f = fn (string $k) => __('hotel_guests.fields.'.$k); $h = fn (string $k) => __('hotel_guests.help.'.$k);
    $was = $guest?->words() ?? array_fill_keys(HotelGuest::WORDS, null); $kinds = collect(HotelGuest::PAPERS)->mapWithKeys(fn ($k) => [$k => __('hotel_papers.kinds.'.$k)])->all();
    $more = $at !== '' && ! $first; $bad = $errors->hasAny(array_map(fn ($k) => $dot.$k, ['from', 'to', 'why', 'relation', 'room_id', 'signed']));
@endphp
@if ($at !== '' && $guest)<input type="hidden" name="{{ $box('id') }}" value="{{ $guest->getKey() }}">@endif
<div class="grid gap-3 sm:grid-cols-2">
    @if ($first)<x-form.text :name="$box('name')" :label="$f('name')" :value="$was['name'] ?? $name" maxlength="100" autocomplete="off" required />@else<x-form.text :name="$box('name')" :label="$f('name')" :value="$was['name'] ?? $name" maxlength="100" autocomplete="off" />@endif
    <div><label for="{{ $id = str_replace(['[', ']'], ['_', ''], $box('age_group')) }}" class="label">{{ $f('age_group') }}</label><select id="{{ $id }}" name="{{ $box('age_group') }}" class="input">@foreach (HotelGuest::AGES as $k)<option value="{{ $k }}" @selected((is_string($o = old($dot.'age_group')) ? $o : $guest?->age_group) === $k)>{{ __('hotel_guests.options.age_group.'.$k) }}</option>@endforeach</select></div>
    <div><label for="{{ $id = str_replace(['[', ']'], ['_', ''], $box('nationality')) }}" class="label">{{ $f('nationality') }}</label><select id="{{ $id }}" name="{{ $box('nationality') }}" class="input">@foreach (['bd', 'other'] as $k)<option value="{{ $k }}" @selected((is_string($o = old($dot.'nationality')) ? $o : ($guest?->foreign ? 'other' : 'bd')) === $k)>{{ __('hotel_guests.options.nationality.'.$k) }}</option>@endforeach</select></div>
    <x-form.text :name="$box('country')" :label="$f('country')" :value="$was['country']" :help="$h('country')" maxlength="60" autocomplete="off" />
    <x-form.select :name="$box('seen_kind')" :label="$f('seen_kind')" :value="$guest?->seen_kind" :options="$kinds" :help="$h('seen_kind')" />
    <x-form.checkbox :name="$box('seen_same')" :label="$f('seen_same')" :checked="(bool) $guest?->seen_same" />
</div>
@if ($more)<details class="mt-2" @if ($bad) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('hotel_desk.in.more_words') }}</summary>@endif
<div class="mt-3 grid gap-3 sm:grid-cols-2">
    <x-form.text :name="$box('from')" :label="$f('from')" :value="$was['from']" maxlength="120" autocomplete="off" />
    <x-form.text :name="$box('to')" :label="$f('to')" :value="$was['to']" maxlength="120" autocomplete="off" />
    <x-form.select :name="$box('why')" :label="$f('why')" :value="$guest?->why" :options="__('hotel_guests.options.why')" />
    @unless ($first)<x-form.text :name="$box('relation')" :label="$f('relation')" :value="$was['relation']" :help="$h('relation')" maxlength="40" autocomplete="off" />@endunless
    @if ($rooms->count() > 1)<x-form.select :name="$box('room_id')" :label="$f('room_id')" :value="$guest?->room_id" :options="$rooms->mapWithKeys(fn ($r) => [(string) $r->getKey() => $r->fullLabel()])->all()" />@endif
    <x-form.checkbox :name="$box('signed')" :label="$f('signed')" :checked="(bool) $guest?->signed" />
</div>
@if ($more)</details>@endif
