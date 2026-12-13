{{-- M26.07 Admin cancel (queued, running) or stop (ready) with a reason. Added by hand. $export --}}
@if ($export->isOpen() || $export->status === 'ready')
    <details class="mt-2 text-left">
        <summary class="btn-link cursor-pointer text-sm text-red-700">{{ $export->isOpen() ? __('data_exports.admin.cancel') : __('data_exports.admin.expire') }}</summary>
        <form method="POST" action="{{ route($export->isOpen() ? 'admin.data_exports.cancel' : 'admin.data_exports.expire', $export) }}" class="mt-2 flex flex-col gap-2">
            @csrf
            @method('PATCH')
            <input type="text" name="reason" minlength="10" maxlength="250" required class="input" placeholder="{{ __('data_exports.admin.reason_placeholder') }}" aria-label="{{ __('data_exports.fields.reason') }}">
            <button type="submit" class="btn-secondary h-10 justify-center">{{ $export->isOpen() ? __('data_exports.admin.cancel') : __('data_exports.admin.expire') }}</button>
        </form>
    </details>
@endif
