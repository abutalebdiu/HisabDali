{{--
    M02.02 Staff: fields shared by the invite and edit forms. The role is
    picked from cards that say what each role may do (FR-M02.02-01).
    The mobile number can't change after the invite.
--}}
@php use App\Support\Display; $picked = (string) old('role_id', $membership->role_id ?? ($roles[0]['id'] ?? '')); @endphp

<div class="grid gap-4 sm:grid-cols-2">
    <x-form.text name="name" :label="__('staff.fields.name')" :value="$membership->name" required maxlength="100" autocomplete="off" />
    @if ($membership->exists || $membership->mobile)
        {{-- On the add form the number was checked in step 1 (BN-08); it is sent again and checked again on save. --}}
        <div>
            <p class="label">{{ __('staff.fields.mobile') }}</p>
            <p class="input bg-gray-50 text-gray-600">{{ Display::number($membership->localMobile()) }}</p>
            @unless ($membership->exists)
                <input type="hidden" name="mobile" value="{{ $membership->localMobile() }}">
                <a href="{{ route('panel.staff.create') }}" class="btn-link !px-0 text-xs">{{ __('staff.check.change_number') }}</a>
            @else
                <p class="help">{{ __('staff.help.mobile') }}</p>
            @endunless
        </div>
    @else
        <x-form.mobile name="mobile" :label="__('staff.fields.mobile')" required :help="__('staff.help.mobile')" />
    @endif
</div>

<fieldset class="mt-5" @error('role_id') aria-invalid="true" aria-describedby="role_id_error" @enderror>
    <legend class="label">{{ __('staff.fields.role_id') }} <span class="text-red-600">*</span></legend>
    <p class="help !mt-0 mb-2">{{ __('staff.help.role_id') }}</p>
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach ($roles as $role)
            <label class="relative block cursor-pointer">
                <input type="radio" name="role_id" value="{{ $role['id'] }}" class="peer sr-only" @checked($picked === (string) $role['id'])>
                <span class="block h-full rounded-xl border-2 border-gray-200 bg-white p-3 peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-600/30">
                    <span class="flex items-center justify-between gap-2">
                        <span class="font-semibold">{{ $role['name'] }}</span>
                        <span class="text-xs text-gray-500">{{ __('staff.role_keys', ['count' => Display::number($role['keys']), 'total' => Display::number($role['total'])]) }}</span>
                    </span>
                    <span class="mt-2 block h-1.5 rounded-full bg-gray-100 overflow-hidden"><span class="block h-full bg-emerald-500" style="width: {{ $role['total'] ? round($role['keys'] / $role['total'] * 100) : 0 }}%"></span></span>
                    <span class="mt-2 block text-xs text-gray-600">{{ $role['about'] }}</span>
                </span>
            </label>
        @endforeach
    </div>
    @error('role_id')
        <p id="role_id_error" class="error">{{ $message }}</p>
    @enderror
    @allowed('core.business.role.view')
    <a href="{{ route('panel.roles.index') }}" class="btn-link mt-2 inline-block">{{ __('staff.role_help_link') }}</a>
    @endallowed
</fieldset>
