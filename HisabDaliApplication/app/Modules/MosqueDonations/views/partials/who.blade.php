{{-- M48.02 Who gives: somebody of the list, a new donor, or without a name. Without javascript all three stand on the page and the tick decides. Needs $givers, $party, $nameless. Added by hand (batch 30). --}}
@php
    $w = fn (string $k) => __('mosque_donations.who.'.$k); $f = fn (string $k) => __('mosque_donations.fields.'.$k); $ask = session('ask');
    $who = (string) old('who', $party !== '' || $givers !== [] ? 'known' : 'new'); $ways = $nameless ? ['known', 'new', 'nameless'] : ['known', 'new'];
@endphp
<fieldset data-who>
    <legend class="label">{{ $f('who') }} <span class="text-red-600">*</span></legend>
    <div class="flex flex-wrap gap-2">
        @foreach ($ways as $way)
            <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="who" value="{{ $way }}" class="h-5 w-5" @checked($who === $way)> {{ $w($way) }}</label>
        @endforeach
    </div>
    @error('who')<p class="error">{{ $message }}</p>@enderror
    <div class="mt-3" data-way="known">
        @if ($givers !== [])
            <label for="party_id" class="label">{{ $f('party_id') }}</label>
            <select id="party_id" name="party_id" @class(['input', 'input-error' => $errors->has('party_id')])><option value="">{{ $w('choose') }}</option>@foreach ($givers as $id => $name)<option value="{{ $id }}" @selected((string) $party === (string) $id)>{{ $name }}</option>@endforeach</select>
        @else<p class="text-sm text-gray-600">{{ $w($words !== '' ? 'none' : 'none_yet') }}</p>@endif
        @error('party_id')<p class="error">{{ $message }}</p>@enderror
    </div>
    <div class="mt-3 grid gap-4 sm:grid-cols-2" data-way="new">
        <x-form.text name="name" :label="$f('name')" maxlength="100" />
        <x-form.mobile name="mobile" :label="$f('mobile')" />
        <x-form.text name="village" :label="$f('village')" maxlength="100" />
        <p class="help sm:col-span-2">{{ $w('new_help') }}</p>
        @foreach (['again', 'same'] as $yes)
            @if ($ask === $yes || old($yes))<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900 sm:col-span-2"><input type="checkbox" name="{{ $yes }}" value="1" class="h-5 w-5" @checked(old($yes))> {{ __('community_people.'.$yes) }}</label>@endif
        @endforeach
    </div>
</fieldset>
@once
    <script>
        document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-who]').forEach(box => {
            const show = () => { const way = box.querySelector('input[name=who]:checked')?.value; box.querySelectorAll('[data-way]').forEach(part => { part.hidden = part.dataset.way !== way; part.classList.toggle('hidden', part.hidden); }); };
            box.addEventListener('change', event => event.target.name === 'who' && show()); show();
        }));
    </script>
@endonce
