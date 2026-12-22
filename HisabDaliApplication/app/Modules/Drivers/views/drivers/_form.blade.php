{{--
    M37.02 Fields of a driver, for add and change. Whole NID and licence
    numbers are never put into the page; an empty box keeps what is saved.
    Needs $driver, $samePerson, $rows. Added by hand (batch 21).
--}}
@php
    use App\Modules\Drivers\Models\Driver; use App\Modules\Drivers\Models\DriverPaper; use App\Support\Display;
    $f = fn (string $key) => __('drivers.fields.'.$key);
    $local = fn (?string $m) => $m && str_starts_with($m, '+88') ? substr($m, 3) : $m;
    $kept = $driver->exists ? $driver->papers->whereNull('guarantor_id')->pluck('kind')->all() : [];
    $guarantors = $driver->exists ? $driver->guarantors->values() : collect();
    $today = now('Asia/Dhaka')->toDateString();
@endphp
@if ($samePerson)
    <section class="card mb-4 border-amber-300 bg-amber-50" role="alert">
        <p class="text-sm text-amber-900">{{ $errors->first('same_person') }}</p>
        <label class="mt-2 flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="same_person" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('drivers.same_person') }}</label>
    </section>
@endif
<section class="card mb-4" aria-labelledby="who-title">
    <h2 id="who-title" class="mb-3 font-semibold">{{ __('drivers.parts.who') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.text name="name" :label="$f('name')" :value="$driver->party?->name" required maxlength="100" />
        <x-form.mobile name="mobile" :label="$f('mobile')" :value="$local($driver->party?->mobile)" :help="__('drivers.help.mobile')" />
        <x-form.date name="joined_on" :label="$f('joined_on')" :value="$driver->joined_on?->toDateString() ?? $today" :max="$today" required />
        <x-form.text name="note" :label="$f('note')" :value="$driver->note" maxlength="500" />
    </div>
</section>
<section class="card mb-4" aria-labelledby="licence-title">
    <h2 id="licence-title" class="mb-3 font-semibold">{{ __('drivers.parts.licence') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        @include('drivers::drivers._secret', ['name' => 'licence', 'last4' => $driver->licence_last4, 'help' => __('drivers.help.licence'), 'mode' => 'text'])
        <x-form.date name="licence_ends_on" :label="$f('licence_ends_on')" :value="$driver->licence_ends_on?->toDateString()" :help="__('drivers.licence.reminder')" />
        <x-form.select name="licence_class" :label="$f('licence_class')" :options="__('drivers.classes')" :value="$driver->licence_class" />
        <x-form.select name="licence_pro" :label="$f('licence_pro')" :options="__('drivers.pro')" :value="$driver->licence_pro === null ? null : (int) $driver->licence_pro" />
    </div>
</section>
<section class="card mb-4" aria-labelledby="private-title">
    <h2 id="private-title" class="mb-3 font-semibold">{{ __('drivers.parts.private') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.text name="father_name" :label="$f('father_name')" :value="$driver->father_name" maxlength="100" />
        <x-form.date name="birth_date" :label="$f('birth_date')" :value="$driver->birth_date" :max="$today" />
        <div class="sm:col-span-2"><x-form.text name="address" :label="$f('address')" :value="$driver->address" maxlength="250" /></div>
        @include('drivers::drivers._secret', ['name' => 'nid', 'last4' => $driver->nid_last4, 'help' => __('drivers.help.nid'), 'mode' => 'numeric'])
    </div>
    <h3 class="mb-2 mt-5 text-sm font-semibold">{{ __('drivers.parts.emergency') }}</h3>
    <div class="grid gap-4 sm:grid-cols-3">
        <x-form.text name="emergency_name" :label="$f('emergency_name')" :value="$driver->emergency_name" maxlength="100" />
        <x-form.text name="emergency_relation" :label="$f('emergency_relation')" :value="$driver->emergency_relation" maxlength="40" />
        <x-form.mobile name="emergency_mobile" :label="$f('emergency_mobile')" :value="$local($driver->emergency_mobile)" />
    </div>
</section>
<section class="card mb-4" aria-labelledby="pictures-title">
    <h2 id="pictures-title" class="font-semibold">{{ __('drivers.parts.pictures') }}</h2>
    <p class="help mb-3">{{ __('drivers.help.pictures') }}</p>
    <div class="grid gap-4 sm:grid-cols-2">
        @foreach (DriverPaper::OWN as $kind)
            <div>
                <label for="{{ $kind }}" class="label">{{ __('drivers.papers.'.$kind) }}</label>
                <input type="file" id="{{ $kind }}" name="{{ $kind }}" accept="image/jpeg,image/png,image/webp" @class(['input', 'input-error' => $errors->has($kind)])>
                @if (in_array($kind, $kept, true))<p class="help">{{ __('drivers.help.picture_saved') }}</p>@endif
                @error($kind)<p class="error">{{ $message }}</p>@enderror
            </div>
        @endforeach
    </div>
</section>
<section class="card mb-4" aria-labelledby="guarantors-title">
    <h2 id="guarantors-title" class="font-semibold">{{ __('drivers.parts.guarantors') }}</h2>
    <p class="help mb-3">{{ __('drivers.help.guarantors') }}</p>
    @for ($i = 0; $i < max($rows, $guarantors->count()); $i++)
        @php $row = $guarantors->get($i); $key = 'guarantors.'.$i; @endphp
        <fieldset @class(['border-t border-gray-100 pt-4 mt-4' => $i > 0])>
            <legend class="float-left w-full text-sm font-semibold">{{ __('drivers.parts.guarantor', ['n' => Display::number($i + 1)]) }}</legend>
            <div class="clear-both grid gap-4 pt-2 sm:grid-cols-2">
                <input type="hidden" name="guarantors[{{ $i }}][id]" value="{{ $row?->getKey() }}">
                <x-form.text :name="'guarantors['.$i.'][name]'" :label="$f('name')" :value="$row?->party?->name" maxlength="100" />
                <x-form.mobile :name="'guarantors['.$i.'][mobile]'" :label="$f('mobile')" :value="$local($row?->party?->mobile)" />
                <x-form.text :name="'guarantors['.$i.'][relation]'" :label="$f('relation')" :value="$row?->relation" maxlength="40" />
                <div>
                    <label for="g{{ $i }}_nid" class="label">{{ $f('nid') }}</label>
                    <input type="text" id="g{{ $i }}_nid" name="guarantors[{{ $i }}][nid]" value="" inputmode="numeric" autocomplete="off" maxlength="25" @class(['input', 'input-error' => $errors->has($key.'.nid')])>
                    @if ($row?->nid_last4)<p class="help">{{ __('drivers.help.saved', ['last4' => Display::digits($row->nid_last4)]) }}</p><label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="guarantors[{{ $i }}][remove_nid]" value="1" class="h-4 w-4 rounded border-gray-300"> {{ $f('remove_nid') }}</label>@endif
                    @error($key.'.nid')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="g{{ $i }}_paper" class="label">{{ $f('paper') }}</label>
                    <input type="file" id="g{{ $i }}_paper" name="guarantors[{{ $i }}][paper]" accept="image/jpeg,image/png,image/webp" @class(['input', 'input-error' => $errors->has($key.'.paper')])>
                    @if ($row?->paper)<p class="help">{{ __('drivers.help.picture_saved') }}</p>@endif
                    @error($key.'.paper')<p class="error">{{ $message }}</p>@enderror
                </div>
                @if ($row)<label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" name="guarantors[{{ $i }}][remove]" value="1" class="h-4 w-4 rounded border-gray-300"> {{ $f('remove_guarantor') }}</label>@endif
            </div>
        </fieldset>
    @endfor
</section>
<section class="card mb-4">
    @if ($driver->agreed_on)
        <p class="text-sm">{{ $f('agreed') }}: {{ __('drivers.agreed', ['day' => Display::date($driver->agreed_on)]) }}</p>
    @else
        <label class="flex items-start gap-2 text-sm font-medium"><input type="checkbox" name="agreed" value="1" @checked(old('agreed')) class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ $f('agreed') }}</label>
        <p class="help">{{ __('drivers.help.agreed') }}</p>
        @error('agreed')<p class="error">{{ $message }}</p>@enderror
    @endif
</section>
