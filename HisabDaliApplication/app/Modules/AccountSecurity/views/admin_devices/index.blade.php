{{--
    M25.06 Phones for support (admin "ফোন ও ডিভাইস", /admin/devices). Added by hand (batch 8): status
    tabs, search by 4-character device code or model, a person's devices (?user=), lock / unlock / wipe
    one phone with a reason of 10–200 characters (audited, the person gets a security notice). No token,
    session id, push token or full IP address is shown. One card per device on a phone, a table on
    wider screens; actions sit in a fold under each row.
--}}
@php
    use App\Modules\AccountSecurity\Controllers\Admin\DeviceAdminController;
    use App\Modules\AccountSecurity\Support\DeviceProtection;
    use App\Support\Display;
    $at = fn ($time) => $time ? Display::date($time->copy()->timezone('Asia/Dhaka')).' '.Display::digits($time->copy()->timezone('Asia/Dhaka')->format('H:i')) : '—';
    $stateOf = fn ($d) => $d->revoked_at !== null ? ($d->wiped_at ? 'wiped' : ($d->wipe_requested_at ? 'wiping' : 'signed_out')) : ($d->isLocked() ? 'locked' : 'active');
    $badge = ['active' => 'bg-emerald-50 text-emerald-700 ring-emerald-200', 'locked' => 'bg-amber-50 text-amber-800 ring-amber-200', 'wiping' => 'bg-red-50 text-red-700 ring-red-200', 'wiped' => 'bg-gray-100 text-gray-600 ring-gray-200', 'signed_out' => 'bg-gray-100 text-gray-600 ring-gray-200'];
    $tabUrl = fn (string $tab) => route('admin.devices.index', array_filter(['status' => $tab === 'all' ? null : $tab, 'q' => $search ?: null, 'user' => $person?->id]));
@endphp

<x-layouts.admin :title="__('device_protection.admin.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('device_protection.admin.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('device_protection.admin.intro') }}</p>

    @if ($person)
        <p class="mb-3 text-sm text-gray-700">
            {{ __('device_protection.admin.person_filter', ['name' => $person->name]) }}
            @if (Route::has('admin.users.show'))
                · <a href="{{ route('admin.users.show', $person->id) }}" class="btn-link !text-indigo-700">{{ __('ui.view') }}</a>
            @endif
        </p>
    @endif

    @if ($errors->any())
        <div class="alert-error mb-4" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="flex flex-wrap items-center gap-2 mb-4">
        @foreach (DeviceAdminController::FILTERS as $tab)
            <a href="{{ $tabUrl($tab) }}" @class(['whitespace-nowrap rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $filter === $tab, 'bg-white text-gray-700 ring-gray-200 hover:bg-gray-50' => $filter !== $tab])
               @if ($filter === $tab) aria-current="true" @endif>{{ __('device_protection.admin.tabs.'.$tab) }}</a>
        @endforeach

        <form method="GET" action="{{ route('admin.devices.index') }}" class="flex gap-2 w-full sm:w-auto sm:ml-auto" role="search">
            @if ($filter !== 'all')<input type="hidden" name="status" value="{{ $filter }}">@endif
            @if ($person)<input type="hidden" name="user" value="{{ $person->id }}">@endif
            <input type="search" name="q" value="{{ $search }}" maxlength="60" placeholder="{{ __('device_protection.admin.search_placeholder') }}" class="input sm:w-64" aria-label="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
    </div>

    @if ($devices->isEmpty())
        <p class="card text-gray-600">{{ __('device_protection.admin.empty') }}</p>
    @else
        <div class="space-y-3">
            @foreach ($devices as $device)
                @php $state = $stateOf($device); $lost = DeviceProtection::lostPhoneWarning($device); @endphp
                <section class="card !p-4">
                    <div class="grid gap-2 sm:grid-cols-[1.5fr_1fr_1fr_auto] sm:items-center">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-900">{{ $device->model ?: __('devices.options.platform.'.$device->platform) }} · <span class="font-mono">{{ $device->device_code }}</span></p>
                            <p class="text-xs text-gray-500">{{ __('devices.options.platform.'.$device->platform) }}@if ($device->app_build) · {{ __('devices.fields.app_build') }} {{ Display::number($device->app_build) }}@endif</p>
                        </div>
                        <p class="text-sm text-gray-700">
                            <span class="sm:hidden text-xs text-gray-500">{{ __('device_protection.admin.person') }}: </span>
                            @if ($device->user && Route::has('admin.users.show'))
                                <a href="{{ route('admin.users.show', $device->user_id) }}" class="btn-link !text-indigo-700">{{ $device->user->name }}</a>
                            @else
                                {{ $device->user?->name ?? '—' }}
                            @endif
                        </p>
                        <p class="text-xs text-gray-600">{{ __('device_protection.last_seen') }}: {{ $at($device->last_seen_at) }}</p>
                        <span class="justify-self-start whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset sm:justify-self-end {{ $badge[$state] }}">{{ __('device_protection.state.'.$state) }}</span>
                    </div>

                    @if ($lost)
                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">{{ $lost }}</p>
                    @endif
                    @if (DeviceProtection::integrityWarning($device->integrity_verdict))
                        <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-800">{{ __('device_protection.msg.integrity_warning') }}</p>
                    @endif
                    @if ($device->isLocked())
                        <p class="mt-2 text-xs text-amber-800">{{ __('device_protection.locked_since', ['time' => $at($device->lock_requested_at)]) }}@if ($device->lock_reason) · {{ $device->lock_reason }}@endif</p>
                    @endif

                    @allowed('admin.user.update')
                        @if (in_array($state, ['active', 'locked', 'signed_out'], true))
                            <details class="mt-3 rounded-xl border border-gray-200">
                                <summary class="cursor-pointer select-none px-3 py-2 text-sm font-medium text-gray-800">{{ __('device_protection.lock') }} / {{ __('device_protection.wipe') }}</summary>
                                <div class="grid gap-4 border-t border-gray-100 p-3 sm:grid-cols-2">
                                    @if ($state !== 'signed_out')
                                        <form method="POST" action="{{ route($state === 'locked' ? 'admin.devices.unlock' : 'admin.devices.lock', $device) }}">
                                            @csrf
                                            <p class="text-xs text-gray-600">{{ __('device_protection.lock_help') }}</p>
                                            <label for="lock_reason_{{ $device->id }}" class="label mt-2">{{ __('device_protection.reason') }}</label>
                                            <input id="lock_reason_{{ $device->id }}" name="reason" required minlength="10" maxlength="200" class="input" placeholder="{{ __('device_protection.admin.reason_help') }}">
                                            <button type="submit" class="btn-secondary mt-2">{{ $state === 'locked' ? __('device_protection.unlock') : __('device_protection.lock') }}</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.devices.wipe', $device) }}" onsubmit="return confirm(@js(__('device_protection.wipe_warning')))">
                                        @csrf
                                        <p class="text-xs text-gray-600">{{ __('device_protection.wipe_help') }}</p>
                                        <label for="wipe_reason_{{ $device->id }}" class="label mt-2">{{ __('device_protection.reason') }}</label>
                                        <input id="wipe_reason_{{ $device->id }}" name="reason" required minlength="10" maxlength="200" class="input" placeholder="{{ __('device_protection.admin.reason_help') }}">
                                        <label class="mt-2 flex items-start gap-2 text-sm text-gray-700">
                                            <input type="checkbox" name="understood" value="1" required class="mt-0.5 size-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-600">
                                            <span>{{ __('device_protection.understood') }}</span>
                                        </label>
                                        <button type="submit" class="btn-danger mt-2">{{ __('device_protection.wipe') }}</button>
                                    </form>
                                </div>
                            </details>
                        @endif
                    @endallowed
                </section>
            @endforeach
        </div>

        <div class="mt-4">{{ $devices->links() }}</div>
    @endif
</x-layouts.admin>
