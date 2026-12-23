{{--
    M81.01 to M81.05, M81.14 The rules of booking a service (/admin/settings/services). Needs $settings, $defaults, $smsReady, $smsToday,
    $onlineReady, $example (FeeExample; $tried = of what stands in the form, not saved) and $kinds. Added by hand (batch 22, batch 23).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceCatalog\Support\Slots; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.service.update'); $w = __('service_settings.fields'); $h = __('service_settings.help');
    $groups = [
        'taking' => ['open', 'confirm_minutes', 'days_ahead', 'lead_hours', 'quantity_max', 'photos_max', 'warranty_days'], 'times' => ['slots'],
        'cancelling' => ['cancel_fee_on', 'cancel_fee', 'cancel_free_hours'], 'moving' => ['moves_max', 'moves_hours'],
        'job' => ['codes_on', 'code_tries', 'visit_in_quote', 'complaint_hours'],
        'warranty' => ['claim_hours', 'claims_max', 'comp_on', 'comp_percent', 'comp_max', 'comp_days'],
        'rating' => ['rating_days', 'rating_edit_days', 'rating_shown_from', 'rating_least', 'rating_low_do', 'rating_least_from', 'rating_least_days'],
        'falling' => ['calloff_free', 'calloff_do', 'calloff_pause_1', 'calloff_pause_2', 'buyer_marks_max', 'buyer_marks_days'],
        'commission' => ['commission_on', 'commission_percent', 'commission_base'], 'fees' => ['buyer_fee_on', 'buyer_fee', 'job_fee_on', 'job_fee', 'monthly_fee_on', 'monthly_fee'], 'online' => ['online_on'],
        'limits' => ['limits_on', 'suggest_on', 'visit_limit_on', 'visit_max'], 'joining' => ['nid_needed', 'skill_needed', 'police_rule'],
        'sms' => [...ServiceSettings::SMS, 'sms_daily_max'],
    ];
    $percent = fn (float|string $v) => Display::number(rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'));
@endphp
<x-layouts.admin :title="__('service_settings.title')">
    @include('service_catalog::partials.admin_nav', ['active' => 'settings'])
    <h1 class="text-xl font-semibold">{{ __('service_settings.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('service_settings.intro') }}@unless ($may) {{ __('service_settings.only') }}@endunless</p>
    <nav class="mb-4 flex max-w-3xl flex-wrap gap-2 text-sm" aria-label="{{ __('service_settings.jump') }}">@foreach (array_keys($groups) as $group)<a href="#{{ $group }}" class="rounded-full border border-gray-200 bg-white px-3 py-1 text-gray-700 hover:bg-gray-50">{{ __('service_settings.groups.'.$group.'.title') }}</a>@endforeach</nav>
    @if ($errors->any())<p class="mb-4 max-w-3xl rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ __('service_settings.fix') }}</p>@endif
    <form method="POST" action="{{ route('admin.services.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        {{-- Enter in a field saves; it does not press the button of the example. --}}
        @if ($may)<button type="submit" class="hidden" tabindex="-1" aria-hidden="true">{{ __('ui.save') }}</button>@endif
        @foreach ($groups as $group => $keys)
            <section id="{{ $group }}" class="card">
                <h2 class="font-semibold">{{ __('service_settings.groups.'.$group.'.title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('service_settings.groups.'.$group.'.text', ['days' => Display::number((int) \App\Modules\ServiceProviders\Support\ProviderRules::get('grace_days'))]) }}</p>
                @if ($group === 'sms')
                    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $smsReady ? __('service_settings.sms_today', ['count' => Display::number($smsToday)]) : __('service_settings.errors.no_gateway') }}</p>
                @elseif ($group === 'online' && ! $onlineReady)
                    <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('service_settings.errors.no_online') }}</p>
                @endif
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    @foreach ($keys as $key)
                        @if (in_array($key, ServiceSettings::SWITCHES, true))
                            <x-form.checkbox :name="$key" :label="$w[$key]" :checked="(bool) $settings[$key]" :help="$h[$key] ?? null" :disabled="! $may" />
                        @elseif ($key === 'slots')
                            <x-form.textarea name="slots" :label="$w['slots']" :value="Display::digits(implode(PHP_EOL, $settings['slots']))" rows="6" maxlength="300" :help="$h['slots']" :disabled="! $may" required />
                            <div class="text-sm text-gray-700"><p class="label">{{ __('service_settings.now') }}</p><ul class="space-y-1">@foreach (Slots::all() as $slot)<li>{{ Slots::label($slot) }}</li>@endforeach</ul></div>
                        @elseif (isset(ServiceSettings::MONEY[$key]))
                            <x-form.number :name="$key" :label="$w[$key]" :value="$settings[ServiceSettings::MONEY[$key]] === null ? null : Money::toTaka((int) $settings[ServiceSettings::MONEY[$key]])" :help="$h[$key] ?? null" :disabled="! $may" />
                        @elseif (isset(ServiceSettings::PERCENTS[$key]))
                            <x-form.number :name="$key" :label="$w[$key]" :value="$settings[$key]" :help="$h[$key]" :disabled="! $may" />
                        @elseif (isset(ServiceSettings::CHOICES[$key]))
                            <fieldset class="sm:col-span-2">
                                <legend class="label">{{ $w[$key] }}</legend>
                                @foreach (ServiceSettings::CHOICES[$key] as $choice)<label class="mt-1 flex items-start gap-2 text-sm"><input type="radio" name="{{ $key }}" value="{{ $choice }}" @checked(old($key, $settings[$key]) === $choice) @disabled(! $may) class="mt-1 h-4 w-4"> <span>{{ __('service_settings.choices.'.$key.'.'.$choice) }}</span></label>@endforeach
                                @isset($h[$key])<p class="help">{{ $h[$key] }}</p>@endisset
                                @error($key)<p class="error">{{ $message }}</p>@enderror
                            </fieldset>
                        @else
                            <x-form.number :name="$key" :label="$w[$key]" :value="$settings[$key]" :decimals="0" :help="trim(($h[$key] ?? '').' '.__('service_settings.start', ['value' => Display::number($defaults[$key])]))" :disabled="! $may" required />
                        @endif
                    @endforeach
                </div>
                @if ($group === 'commission')
                    <div class="mt-5 rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm" id="example">
                        <h3 class="font-semibold">{{ __('service_settings.example.title') }}</h3>
                        <p class="mt-1 text-gray-600">{{ __('service_settings.example.'.($tried ? 'tried' : ($example['real'] ? 'now' : 'off')), ['percent' => $percent($example['percent'])]) }}</p>
                        <dl class="mt-3 grid grid-cols-[1fr_auto] gap-x-6 gap-y-1">
                            <dt>{{ __('service_settings.example.job') }}</dt><dd class="text-right">{{ Money::show($example['buyer'] - $example['buyer_fee']) }}</dd>
                            <dt>{{ __('service_settings.example.commission', ['percent' => $percent($example['percent']), 'base' => Money::show($example['base'])]) }}</dt><dd class="text-right">{{ Money::show($example['commission']) }}</dd>
                            @foreach (['vat', 'job_fee', 'buyer_fee'] as $part)@if ($example[$part] > 0)<dt>{{ __('service_settings.example.'.$part) }}</dt><dd class="text-right">{{ Money::show($example[$part]) }}</dd>@endif @endforeach
                            <dt class="border-t border-gray-200 pt-1 font-medium">{{ __('service_settings.example.buyer') }}</dt><dd class="border-t border-gray-200 pt-1 text-right font-medium">{{ Money::show($example['buyer']) }}</dd>
                            <dt class="font-medium">{{ __('service_settings.example.ours') }}</dt><dd class="text-right font-medium">{{ Money::show($example['ours']) }}</dd>
                            <dt class="font-medium">{{ __('service_settings.example.keeps') }}</dt><dd class="text-right font-medium">{{ Money::show($example['keeps']) }}</dd>
                        </dl>
                        @if ($may)<button type="submit" name="try" value="1" class="btn-secondary mt-3">{{ __('service_settings.example.button') }}</button><p class="help">{{ __('service_settings.example.button_help') }}</p>@endif
                    </div>
                    <h3 class="mt-5 text-sm font-semibold">{{ __('service_settings.kinds.title') }}</h3>
                    <p class="mt-1 text-sm text-gray-600">{{ __('service_settings.kinds.text') }}</p>
                    @if ($kinds->isEmpty())
                        <p class="mt-2 text-sm text-gray-600">{{ __('service_settings.kinds.none') }}</p>
                    @else
                        <div class="mt-2 overflow-x-auto"><table class="table">
                            <thead><tr><th>{{ __('service_categories.singular') }}</th><th>{{ __('service_categories.fields.commission_percent') }}</th><th>{{ __('service_categories.fields.police_rule') }}</th><th>{{ __('service_categories.fields.warranty_days') }}</th><th>{{ __('service_categories.fields.is_active') }}</th></tr></thead>
                            <tbody>@foreach ($kinds as $kind)
                                <tr>
                                    <td><a href="{{ route($may ? 'admin.service_categories.edit' : 'admin.service_categories.show', $kind) }}" class="btn-link !px-0">{{ $kind->label() }}</a></td>
                                    <td>{{ $kind->commission_bp === null ? __('service_catalog.like_settings') : $percent($kind->commission_bp / 100).'%' }}</td>
                                    <td>{{ $kind->policeLabel() }}</td>
                                    <td>{{ $kind->warranty_days === null ? __('service_catalog.like_settings') : Display::number($kind->warranty_days) }}</td>
                                    <td>{{ $kind->is_active ? __('ui.yes') : __('ui.no') }}</td>
                                </tr>
                            @endforeach</tbody>
                        </table></div>
                    @endif
                @endif
            </section>
        @endforeach
        @if ($may)<button type="submit" class="btn-primary">{{ __('ui.save') }}</button>@endif
    </form>
</x-layouts.admin>
