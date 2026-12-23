{{-- M42.01 Fields of a staff member. Needs $staff, $settings, $colours, $colour, $services (by kind), $own (ids), $logins. Added by hand (batch 26). --}}
@php
    use App\Support\TickBox;
    $local = fn (?string $m) => $m && str_starts_with($m, '+88') ? substr($m, 3) : $m;
    $picked = TickBox::picked('services', $own);
    $shade = old('colour', $colour);
@endphp
@if (session('same_person'))
    <section class="card mb-4 border-amber-300 bg-amber-50" role="alert"><p class="text-sm text-amber-900">{{ $errors->first('same_person') }}</p>
        <label class="mt-2 flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="same_person" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('salon_services.staff.same_yes') }}</label></section>
@endif
<section class="card mb-4 grid gap-4 sm:grid-cols-2">
    <x-form.text name="name" :label="__('salon_services.fields.name')" :value="$staff->party?->name" required maxlength="100" />
    <x-form.mobile name="mobile" :label="__('salon_services.fields.mobile')" :value="$local($staff->party?->mobile)" :help="__('salon_services.help.mobile')" />
    @if ($staff->employee_id === null)<x-form.select name="membership_id" :label="__('salon_services.fields.membership_id')" :options="$logins" :value="$staff->membership_id" :help="__('salon_services.help.membership_id')" />@endif
    <fieldset><legend class="label">{{ __('salon_services.fields.colour') }}</legend>
        <div class="flex flex-wrap gap-2">@foreach ($colours as $i => $c)<label class="flex cursor-pointer items-center gap-1 rounded-lg border border-gray-200 p-1.5"><input type="radio" name="colour" value="{{ $c }}" @checked($shade === $c) aria-label="{{ __('salon_services.fields.colour') }} {{ $i + 1 }}"><span class="inline-block h-5 w-5 rounded" style="background: {{ $c }}"></span></label>@endforeach</div>
        <p class="help">{{ __('salon_services.help.colour') }}</p>@error('colour')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
    <x-form.number name="sort" :decimals="0" :label="__('salon_services.fields.sort')" :value="$staff->exists ? $staff->sort : null" :help="__('salon_services.help.sort')" />
</section>
<section class="card mb-4">
    <h2 class="font-semibold">{{ __('salon_services.fields.services') }}</h2>
    <div class="-mt-3 mb-3"><x-form.checkbox name="all_services" :label="__('salon_services.fields.all_services')" :checked="$staff->all_services" /></div>
    {{ TickBox::mark('services') }}
    @foreach ($services as $kind => $list)
        <p class="mb-1 mt-3 text-sm font-medium text-gray-700">{{ __('salon_services.kinds.'.$kind) }}</p>
        <div class="grid gap-x-4 sm:grid-cols-2">@foreach ($list as $service)<label class="flex items-center gap-2 py-1 text-sm"><input type="checkbox" name="services[]" value="{{ $service->getKey() }}" @checked(in_array((string) $service->getKey(), $picked, true)) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ $service->label() }}</label>@endforeach</div>
    @endforeach
    @error('services')<p class="error">{{ $message }}</p>@enderror
</section>
<section class="card mb-4">
    <h2 class="font-semibold">{{ __('salon_services.staff.week') }}</h2>
    <div class="-mt-3 mb-3"><x-form.checkbox name="own_hours" :label="__('salon_services.fields.own_hours')" :checked="$staff->hours !== null" :help="__('salon_services.help.own_hours')" /></div>
    @foreach ([6, 0, 1, 2, 3, 4, 5] as $day)
        @php $row = $staff->hours[$day] ?? $settings['hours'][$day]; $at = 'hours['.$day.']'; $old = 'hours.'.$day; @endphp
        <fieldset class="border-t border-gray-100 py-3"><legend class="float-left w-full pt-2 text-sm font-medium">{{ __('salon_services.weekdays.'.$day) }}</legend>
            <div class="clear-both flex flex-wrap items-end gap-3 text-sm">
                {{ TickBox::mark($at.'[off]') }}
                <label class="flex items-center gap-2 pb-2"><input type="checkbox" name="{{ $at }}[off]" value="1" @checked(TickBox::on($at.'[off]', $row['off'])) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ __('salon_services.staff.off') }}</label>
                @foreach (['from', 'to', 'break_from', 'break_to'] as $f)<label class="block"><span class="block text-xs text-gray-600">{{ __('salon_services.fields.'.$f) }}</span><input type="time" name="{{ $at }}[{{ $f }}]" value="{{ old($old.'.'.$f, $row[$f] ?? '') }}" @class(['input !w-32', 'input-error' => $errors->has($old.'.'.$f)])></label>@endforeach
            </div>
            @foreach (['from', 'to', 'break_from', 'break_to'] as $f) @error($old.'.'.$f)<p class="error">{{ $message }}</p>@enderror @endforeach
        </fieldset>
    @endforeach
</section>
