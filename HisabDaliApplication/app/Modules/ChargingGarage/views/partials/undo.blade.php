{{-- M40.04 Taking something back. Needs $action, $help. Added by hand (batch 26). --}}
<details class="card max-w-2xl" @if ($errors->hasAny(['reason', 'night'])) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('charging.undo') }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-3 space-y-3" novalidate>@csrf
        @error('night')<p class="error" role="alert">{{ $message }}</p>@enderror
        <x-form.textarea name="reason" :label="__('charging.fields.why')" required minlength="{{ \App\Modules\Vouchers\Support\VoucherSettings::range('reason')[0] }}" maxlength="250" :help="$help" />
        <button type="submit" class="btn-danger">{{ __('charging.undo') }}</button>
    </form>
</details>
