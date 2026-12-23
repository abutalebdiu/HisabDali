{{--
    M26.03 PG-D23 alert settings ("সতর্কতার সীমা"): every alert rule's warning and critical thresholds grouped
    as on the alert page, the routing numbers (repeat, SMS cap, auto-resolve, longest silence), the on-call
    admins (1 to 4, OI-141), a reason for the change and the authenticator code (step-up). Added by hand; the
    values are stored in settings key "monitor.settings" (like the fee settings) over the config defaults, and
    every change is audited with the reason. Super admin only (admin.settings.update); others see the values.
--}}
@php
    use App\Support\Display;
    use App\Modules\SystemHealth\Support\AlertRules;
    use App\Modules\SystemHealth\Support\HealthAdminKeys as K;
    use App\Modules\SystemHealth\Support\MonitorSettings;
    $canEdit = \App\Support\Access\Access::allows(K::SETTINGS_UPDATE);
    $unitOf = function (array $rule) {
        return match ($rule['factor'] ?? null) { 60 => 'minutes', 3600 => 'hours', default => $rule['unit'] };
    };
    $groups = [];
    foreach ($rules as $ruleKey => $rule) {
        $keys = array_values(array_filter([$rule['warn'], $rule['critical']]));
        if ($keys !== []) {
            $groups[$rule['group']][$ruleKey] = ['keys' => $keys, 'unit' => $unitOf($rule), 'rule' => $rule];
        }
    }
    $routing = ['critical_repeat_minutes' => 'minutes', 'sms_max_per_hour' => 'count', 'auto_resolve_minutes' => 'minutes', 'silence_max_hours' => 'hours', 'stale_device_days' => 'days'];
    $oncall = \App\Support\TickBox::picked('oncall_admin_ids', $settings['oncall_admin_ids'] ?? []);
    $field = function (string $key, string $unit) use ($settings, $defaults, $canEdit) {
        return ['key' => $key, 'unit' => $unit, 'value' => old($key, MonitorSettings::number((float) $settings[$key])), 'default' => MonitorSettings::number((float) $defaults[$key]), 'range' => MonitorSettings::range($key), 'disabled' => ! $canEdit];
    };
@endphp

<x-layouts.admin :title="__('system_health.settings.title')">
    <a href="{{ route('admin.system_health.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('system_health.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2">{{ __('system_health.settings.title') }}</h1>
    <p class="text-sm text-gray-600 mt-0.5 mb-4 max-w-2xl">{{ __('system_health.settings.intro') }}</p>

    @if ($errors->any())
        <div class="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->has('code') && $errors->count() === 1 ? $errors->first('code') : __('system_health.settings.fix_errors') }}</div>
    @endif

    <form method="POST" action="{{ route('admin.system_health.settings.update') }}" class="space-y-4" novalidate>
        @csrf
        @method('PUT')

        @foreach (AlertRules::GROUPS as $group)
            @continue(! isset($groups[$group]))
            <fieldset class="card">
                <legend class="sr-only">{{ __('system_alerts.groups.'.$group) }}</legend>
                <h2 class="font-semibold mb-3">{{ __('system_alerts.groups.'.$group) }}</h2>
                <div class="divide-y divide-gray-100">
                    @foreach ($groups[$group] as $ruleKey => $item)
                        <div class="py-3 grid gap-3 sm:grid-cols-[16rem_1fr] sm:items-start">
                            <div>
                                <p class="text-sm font-medium text-gray-900">{{ __('system_health.settings.rules.'.str_replace('.', '_', $ruleKey)) }}</p>
                                <p class="text-xs text-gray-500 font-mono">{{ $ruleKey }}</p>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach ($item['keys'] as $key)
                                    @php $f = $field($key, $item['unit']); @endphp
                                    @include('system_health::system_health._number', ['f' => $f])
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </fieldset>
        @endforeach

        <fieldset class="card">
            <legend class="sr-only">{{ __('system_health.settings.routing') }}</legend>
            <h2 class="font-semibold mb-1">{{ __('system_health.settings.routing') }}</h2>
            <p class="text-sm text-gray-600 mb-3">{{ __('system_health.settings.routing_help') }}</p>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($routing as $key => $unit)
                    @include('system_health::system_health._number', ['f' => $field($key, $unit)])
                @endforeach
            </div>
        </fieldset>

        <fieldset class="card">
            <legend class="sr-only">{{ __('system_health.settings.oncall') }}</legend>
            <h2 class="font-semibold mb-1">{{ __('system_health.settings.oncall') }}</h2>
            <p class="text-sm text-gray-600 mb-3">{{ __('system_health.settings.oncall_help') }}</p>
            @if ($admins->isEmpty())
                <p class="text-sm text-gray-600">{{ __('system_health.settings.no_admins') }}</p>
            @else
                {{ \App\Support\TickBox::mark('oncall_admin_ids') }}
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($admins as $admin)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="oncall_admin_ids[]" value="{{ $admin->user_id }}" @checked(in_array($admin->user_id, $oncall, true)) @disabled(! $canEdit)>
                            <span>{{ $admin->name }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
            @error('oncall_admin_ids')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            @error('oncall_admin_ids.*')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </fieldset>

        @if ($canEdit)
            <div class="card space-y-4">
                <div>
                    <label for="change_reason" class="label">{{ __('system_health.settings.change_reason') }} <span class="text-red-600">*</span></label>
                    <textarea id="change_reason" name="change_reason" rows="2" maxlength="500" class="input w-full" required @error('change_reason') aria-invalid="true" aria-describedby="change_reason-error" @enderror>{{ old('change_reason') }}</textarea>
                    @error('change_reason')<p id="change_reason-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                    @error('settings')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="code" class="label">{{ __('system_health.restore.code') }} <span class="text-red-600">*</span></label>
                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="input w-full sm:w-40 font-mono tracking-widest" required @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                    @error('code')<p id="code-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('system_health.settings.save') }}</button>
                    <a href="{{ route('admin.system_health.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
                </div>
            </div>
        @else
            <p class="card text-sm text-gray-600">{{ __('system_health.settings.read_only') }}</p>
        @endif
    </form>
</x-layouts.admin>
