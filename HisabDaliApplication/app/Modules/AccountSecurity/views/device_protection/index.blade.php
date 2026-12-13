{{--
    M25.06 ফোনের সুরক্ষা (PG-A60 → নিরাপত্তা → ফোন; website /account/device-protection). Added by hand
    (batch 8): the person's own phones with the last time each sent data, MSG-M25.06-05 for a phone quiet
    more than a day, lock / unlock / wipe a lost phone, business wipes waiting on a phone, the
    rooted-phone warning (MSG-M25.06-06) and the lock policy. One card per phone on every screen
    (the actions need room); this browser is marked and has no buttons (FR-M01.05-02).
--}}
@php
    use App\Modules\AccountSecurity\Support\DeviceProtection;
    use App\Support\Display;
    $at = fn ($time) => $time ? Display::date($time->copy()->timezone('Asia/Dhaka')).' '.Display::digits($time->copy()->timezone('Asia/Dhaka')->format('H:i')) : __('device_protection.never');
    $isCurrent = fn ($device) => $current && $current->is($device);
    $stateOf = function ($device) {
        if ($device->revoked_at !== null) {
            return $device->wiped_at ? 'wiped' : ($device->wipe_requested_at ? 'wiping' : 'signed_out');
        }
        return $device->isLocked() ? 'locked' : 'active';
    };
    $badge = ['active' => 'bg-emerald-50 text-emerald-700 ring-emerald-200', 'locked' => 'bg-amber-50 text-amber-800 ring-amber-200', 'wiping' => 'bg-red-50 text-red-700 ring-red-200', 'wiped' => 'bg-gray-100 text-gray-600 ring-gray-200', 'signed_out' => 'bg-gray-100 text-gray-600 ring-gray-200'];
@endphp

<x-layouts.site :title="__('device_protection.title')">
    @include('site.partials.page-head', ['heading' => __('device_protection.title'), 'intro' => __('device_protection.intro'), 'parent' => [__('device_protection.back'), route('account.home')]])

    <section class="mx-auto max-w-4xl px-4 py-8">
        @include('account_security::partials.security_nav', ['active' => 'protection'])
        @include('account_security::partials.flash')

        @if ($errors->any())
            <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($devices->isEmpty())
            <p class="card mt-5 text-gray-600">{{ __('device_protection.empty') }}</p>
        @else
            <ul class="mt-5 space-y-3">
                @foreach ($devices as $device)
                    @php
                        $state = $stateOf($device);
                        $lost = DeviceProtection::lostPhoneWarning($device);
                        $deviceOrders = $orders[$device->id] ?? collect();
                    @endphp
                    <li class="card !p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-gray-900">
                                    {{ $device->model ?: __('devices.options.platform.'.$device->platform) }}
                                    @if ($isCurrent($device))<span class="ml-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700 ring-1 ring-inset ring-emerald-200">{{ __('device_protection.this_device') }}</span>@endif
                                </p>
                                <p class="text-xs text-gray-500">{{ __('devices.options.platform.'.$device->platform) }} · {{ __('device_protection.device_code') }} <span class="font-mono">{{ $device->device_code }}</span></p>
                            </div>
                            <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset {{ $badge[$state] }}">{{ __('device_protection.state.'.$state) }}</span>
                        </div>

                        <dl class="mt-2 grid grid-cols-[7rem_1fr] gap-x-2 gap-y-1 text-xs text-gray-600">
                            @if ($device->platform === 'android')
                                <dt>{{ __('device_protection.last_sent') }}</dt><dd>{{ $at(DeviceProtection::lastSent($device)) }}</dd>
                            @endif
                            <dt>{{ __('device_protection.last_seen') }}</dt><dd>{{ $at($device->last_seen_at) }}</dd>
                        </dl>

                        @if ($lost)
                            <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">{{ $lost }}</p>
                        @endif
                        @if (DeviceProtection::integrityWarning($device->integrity_verdict))
                            <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-800">{{ __('device_protection.msg.integrity_warning') }}</p>
                        @endif
                        @if ($device->isLocked())
                            <p class="mt-2 text-xs text-amber-800">{{ __('device_protection.locked_since', ['time' => $at($device->lock_requested_at)]) }}@if ($device->lock_reason) · {{ $device->lock_reason }}@endif</p>
                        @endif
                        @if ($state === 'wiping')
                            <p class="mt-2 text-xs text-red-700">{{ __('device_protection.wipe_waiting') }}</p>
                        @endif

                        @if ($deviceOrders->isNotEmpty())
                            <div class="mt-2 text-xs text-gray-700">
                                <p class="font-medium">{{ __('device_protection.business_wipes') }}</p>
                                <ul class="mt-1 list-disc pl-5">
                                    @foreach ($deviceOrders as $order)
                                        <li>{{ $order->blocks_access ? __('device_protection.blocked_from', ['business' => $businesses[$order->business_id] ?? '—']) : ($businesses[$order->business_id] ?? '—') }} · {{ __('staff_devices.options.status.'.$order->status) }}@if ($order->note) · {{ $order->note }}@endif</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if ($isCurrent($device))
                            <p class="mt-3 text-xs text-gray-500">{{ __('device_protection.current_note') }}</p>
                        @elseif ($state === 'active' || $state === 'locked' || $state === 'signed_out')
                            <details class="mt-3 rounded-xl border border-gray-200">
                                <summary class="cursor-pointer select-none px-3 py-2 text-sm font-medium text-gray-800">{{ __('device_protection.lock') }} / {{ __('device_protection.wipe') }}</summary>
                                <div class="space-y-4 border-t border-gray-100 p-3">
                                    @if ($state === 'active')
                                        <form method="POST" action="{{ route('account.device_protection.lock', $device) }}" onsubmit="return confirm(@js(__('device_protection.lock_warning')))">
                                            @csrf
                                            <p class="text-xs text-gray-600">{{ __('device_protection.lock_help') }}</p>
                                            <label for="lock_reason_{{ $device->id }}" class="label mt-2">{{ __('device_protection.reason') }}</label>
                                            <input id="lock_reason_{{ $device->id }}" name="reason" maxlength="200" class="input" placeholder="{{ __('device_protection.reason_help') }}">
                                            <button type="submit" class="btn-secondary mt-2 h-11 w-full justify-center sm:w-auto">{{ __('device_protection.lock') }}</button>
                                        </form>
                                    @elseif ($state === 'locked')
                                        <form method="POST" action="{{ route('account.device_protection.unlock', $device) }}">
                                            @csrf
                                            <button type="submit" class="btn-secondary h-11 w-full justify-center sm:w-auto">{{ __('device_protection.unlock') }}</button>
                                        </form>
                                    @endif

                                    <form method="POST" action="{{ route('account.device_protection.wipe', $device) }}" onsubmit="return confirm(@js(__('device_protection.wipe_warning')))">
                                        @csrf
                                        <p class="text-xs text-gray-600">{{ __('device_protection.wipe_help') }}</p>
                                        <label for="wipe_reason_{{ $device->id }}" class="label mt-2">{{ __('device_protection.reason') }}</label>
                                        <input id="wipe_reason_{{ $device->id }}" name="reason" maxlength="200" class="input" placeholder="{{ __('device_protection.reason_help') }}">
                                        <label class="mt-2 flex items-start gap-2 text-sm text-gray-700">
                                            <input type="checkbox" name="understood" value="1" required class="mt-0.5 size-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">
                                            <span>{{ __('device_protection.understood') }}</span>
                                        </label>
                                        <button type="submit" class="btn-danger mt-2 h-11 w-full justify-center sm:w-auto">{{ __('device_protection.wipe') }}</button>
                                    </form>
                                </div>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>

            <div class="mt-4">{{ $devices->links() }}</div>
        @endif

        <div class="card mt-6 text-sm text-gray-600">
            <h2 class="font-semibold text-gray-900">{{ __('device_protection.policy.title') }}</h2>
            <ul class="mt-2 list-disc space-y-1.5 pl-5">
                <li>{{ __('device_protection.policy.lock_after', ['minutes' => Display::number($policy['lock_after_minutes_default'] ?? 5)]) }}</li>
                @if (! empty($policy['biometric_allowed']))
                    <li>{{ __('device_protection.policy.biometric') }}</li>
                @endif
                <li>{{ __('device_protection.policy.pin_tries', ['wait' => Display::number($policy['pin_wait_after'] ?? 5), 'password' => Display::number($policy['pin_password_after'] ?? 10)]) }}</li>
                <li>{{ __('device_protection.policy.accounts', ['max' => Display::number($policy['max_accounts_per_phone'] ?? 2)]) }}</li>
                <li>{{ __('device_protection.policy.screens') }}</li>
                <li>{{ __('device_protection.policy.lost') }}</li>
            </ul>
        </div>
    </section>
</x-layouts.site>
