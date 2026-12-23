{{-- M81.01 to M81.05 The rules of booking a service (/admin/settings/services). Needs $settings, $defaults, $smsReady, $smsToday. Added by hand (batch 22). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceCatalog\Support\Slots; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.service.update'); $w = __('service_settings.fields'); $h = __('service_settings.help');
    $groups = ['taking' => ['open', 'confirm_minutes', 'days_ahead', 'lead_hours', 'quantity_max', 'photos_max', 'warranty_days'], 'times' => ['slots'], 'limits' => ['limits_on', 'suggest_on', 'visit_limit_on', 'visit_max'], 'sms' => [...ServiceSettings::SMS, 'sms_daily_max']];
@endphp
<x-layouts.admin :title="__('service_settings.title')">
    @include('service_catalog::partials.admin_nav', ['active' => 'settings'])
    <h1 class="text-xl font-semibold">{{ __('service_settings.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('service_settings.intro') }}@unless ($may) {{ __('service_settings.only') }}@endunless</p>
    <form method="POST" action="{{ route('admin.services.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        @foreach ($groups as $group => $keys)
            <section id="{{ $group }}" class="card">
                <h2 class="font-semibold">{{ __('service_settings.groups.'.$group.'.title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('service_settings.groups.'.$group.'.text') }}</p>
                @if ($group === 'sms')
                    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $smsReady ? __('service_settings.sms_today', ['count' => Display::number($smsToday)]) : __('service_settings.errors.no_gateway') }}</p>
                @endif
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @foreach ($keys as $key)
                        @if (in_array($key, ServiceSettings::SWITCHES, true))
                            <x-form.checkbox :name="$key" :label="$w[$key]" :checked="(bool) $settings[$key]" :help="$h[$key] ?? null" :disabled="! $may" />
                        @elseif ($key === 'slots')
                            <x-form.textarea name="slots" :label="$w['slots']" :value="Display::digits(implode(PHP_EOL, $settings['slots']))" rows="6" maxlength="300" :help="$h['slots']" :disabled="! $may" required />
                            <div class="text-sm text-gray-700"><p class="label">{{ __('service_settings.now') }}</p><ul class="space-y-1">@foreach (Slots::all() as $slot)<li>{{ Slots::label($slot) }}</li>@endforeach</ul></div>
                        @elseif ($key === 'visit_max')
                            <x-form.number name="visit_max" :label="$w['visit_max']" :value="$settings['visit_max_paisa'] === null ? null : Money::toTaka((int) $settings['visit_max_paisa'])" :help="$h['visit_max']" :disabled="! $may" />
                        @else
                            <x-form.number :name="$key" :label="$w[$key]" :value="$settings[$key]" :decimals="0" :help="trim(($h[$key] ?? '').' '.__('service_settings.start', ['value' => Display::number($defaults[$key])]))" :disabled="! $may" required />
                        @endif
                    @endforeach
                </div>
            </section>
        @endforeach
        <p class="text-sm text-gray-600">{{ __('service_settings.later') }}</p>
        @if ($may)<button type="submit" class="btn-primary">{{ __('ui.save') }}</button>@endif
    </form>
</x-layouts.admin>
