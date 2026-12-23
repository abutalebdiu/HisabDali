{{--
    M24.01 Admin users: fields shared by the grant and edit forms. Each role
    says what it can do, so the least access is easy to pick (FR-M24.01-07).
--}}
@php
    use App\Support\Access\PlatformRoles;
    $keyLabels = PlatformRoles::keys();
    $picked = \App\Support\TickBox::picked('roles', $platformAdmin->roles ?? []);
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    @if ($platformAdmin->exists)
        <div>
            <p class="label">{{ __('admins.fields.mobile') }}</p>
            <p class="input bg-gray-50 text-gray-600">{{ \App\Support\Display::number($platformAdmin->localMobile()) }} · {{ $platformAdmin->name }}</p>
        </div>
    @else
        <x-form.mobile name="mobile" :label="__('admins.fields.mobile')" required :help="__('admins.help.mobile')" />
    @endif
</div>

<fieldset class="mt-5" @if ($errors->has('roles') || $errors->has('roles.*')) aria-invalid="true" aria-describedby="roles_error" @endif>
    <legend class="label">{{ __('admins.fields.roles') }} <span class="text-red-600">*</span></legend>
    <p class="help !mt-0 mb-2">{{ __('admins.help.roles') }}</p>
    {{ \App\Support\TickBox::mark('roles') }}
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach (PlatformRoles::labels() as $role => $label)
            @php $keys = PlatformRoles::keysFor([$role]); @endphp
            <label class="relative block cursor-pointer">
                <input type="checkbox" name="roles[]" value="{{ $role }}" class="peer sr-only" @checked(in_array($role, $picked, true))>
                <span class="block h-full rounded-xl border-2 border-gray-200 bg-white p-3 peer-checked:border-indigo-600 peer-checked:bg-indigo-50 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-600/30">
                    <span class="flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ $label }}</span>
                        <span class="text-xs text-gray-500">{{ \App\Support\Display::number(count($keys)) }}</span>
                    </span>
                    <span class="mt-1 block text-xs text-gray-600 line-clamp-2">{{ implode(', ', array_slice(array_map(fn ($k) => $keyLabels[$k] ?? $k, $keys), 0, 4)) }}{{ count($keys) > 4 ? ' …' : '' }}</span>
                </span>
            </label>
        @endforeach
    </div>
    @if ($errors->has('roles') || $errors->has('roles.*'))
        <p id="roles_error" class="error">{{ $errors->first('roles') ?: $errors->first('roles.*') }}</p>
    @endif
</fieldset>

<div class="mt-5">
    <x-form.text name="reason" :label="__('admins.fields.reason')" required minlength="10" maxlength="250" :help="__('admins.help.reason')" />
</div>
