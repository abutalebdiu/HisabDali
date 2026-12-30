{{-- M80.14 The settings of personal ads (/admin/settings/ads), group by group. Needs $settings, $defaults, $reset (the group asked about once more), $prices, $others, $smsToday. Added by hand (batch 19, 20). --}}
@php
    use App\Modules\Classifieds\Support\AdSettingGroups; use App\Modules\Classifieds\Support\AdSettings; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.settings.update'); $words = __('classifieds.settings.fields'); $help = __('classifieds.settings.help');
@endphp
<x-layouts.admin :title="__('classifieds.settings.title')">
    @include('classifieds::partials.admin_nav', ['active' => 'settings'])
    <h1 class="text-xl font-semibold">{{ __('classifieds.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('classifieds.settings.intro') }}@unless ($may) {{ __('classifieds.settings.only') }}@endunless</p>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('classifieds.settings.title') }}">
        @foreach (AdSettingGroups::ALL as $group => $keys)<a href="#{{ $group }}" class="rounded-full bg-white px-3 py-1 text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50">{{ __('classifieds.settings.groups.'.$group.'.title') }}</a>@endforeach
    </nav>

    @foreach (AdSettingGroups::ALL as $group => $keys)
        <section id="{{ $group }}" class="card mb-4 max-w-3xl scroll-mt-4">
            <h2 class="font-semibold">{{ __('classifieds.settings.groups.'.$group.'.title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('classifieds.settings.groups.'.$group.'.text') }}</p>
            @if ($group === 'sms')<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('classifieds.settings.sms_cost', ['count' => Display::number($smsToday)]) }}</p>@endif
            @if ($group === 'packages')<p class="mt-2 text-sm"><a href="{{ route('admin.ad_packages.index') }}" class="text-indigo-700 hover:underline">{{ __('ad_packages.title') }}</a></p>@endif
            @if ($reset === $group && $may)
                <form method="POST" action="{{ route('admin.ads.settings.reset', $group) }}" class="mt-3 rounded-lg bg-rose-50 px-3 py-3 text-sm text-rose-900">
                    @csrf
                    @method('DELETE')
                    <p>{{ __('classifieds.settings.reset_sure', ['group' => __('classifieds.settings.groups.'.$group.'.title')]) }}</p>
                    <div class="mt-2 flex gap-2"><button type="submit" class="btn-danger">{{ __('classifieds.settings.reset_yes') }}</button><a href="{{ route('admin.ads.settings') }}#{{ $group }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
                </form>
            @endif
            <form method="POST" action="{{ route('admin.ads.settings.save') }}" class="mt-2 grid gap-4 sm:grid-cols-2" novalidate>
                @csrf
                @method('PUT')
                <input type="hidden" name="group" value="{{ $group }}">
                @foreach ($keys as $key)
                    @if (in_array($key, AdSettings::SWITCHES, true))
                        @php $feature = $group === 'sell' ? substr($key, 0, -3) : null; $own = $feature === null ? null : ($prices[$feature] ?? collect()); @endphp
                        <div>
                            <x-form.checkbox :name="$key" :label="$words[$key]" :checked="(bool) $settings[$key]" :help="$help[$key] ?? null" :disabled="! $may" />
                            @if ($own !== null)
                                <p class="ml-6 mt-1 text-xs text-gray-600">
                                    @if ($own->isEmpty())<span class="text-rose-700">{{ __('classifieds.settings.price_none') }}</span>
                                    @else{{ $own->map(fn ($p) => ($p->days === null ? '' : $p->daysLabel().' ').$p->priceLabel())->join(', ') }}@endif
                                    @if (($others[$feature] ?? 0) > 0) · {{ __('classifieds.settings.price_more', ['count' => Display::number($others[$feature])]) }}@endif
                                    @allowed('admin.ad_order.view')<a href="{{ route('admin.ad_prices.index', ['feature' => $feature]) }}" class="text-indigo-700 hover:underline">{{ __('classifieds.settings.price_link') }}</a>@endallowed
                                </p>
                            @endif
                        </div>
                    @elseif (in_array($key, AdSettings::WORDS, true))
                        <x-form.textarea :name="$key" :label="$words[$key]" :value="$settings[$key]" rows="6" maxlength="5000" :help="$help[$key]" :disabled="! $may" />
                    @else
                        <x-form.number :name="$key" :label="$words[$key]" :value="$settings[$key]" :decimals="0" :help="trim(($help[$key] ?? '').' '.__('classifieds.settings.start', ['value' => Display::number($defaults[$key])]))" :disabled="! $may" required />
                    @endif
                @endforeach
                <div class="sm:col-span-2">
                    @if ($group === 'taking')<p class="mb-3 text-sm text-gray-600">{{ __('classifieds.rules.version', ['version' => Display::number((int) $settings['rules_version']), 'date' => Display::date(AdSettings::rulesOn())]) }} · <a href="{{ route('ads.rules') }}" class="text-indigo-700 hover:underline">{{ __('classifieds.rules.read') }}</a></p>@endif
                    @if ($may)
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
                            @if (AdSettingGroups::isChanged($group) && $reset !== $group)<a href="{{ route('admin.ads.settings', ['reset' => $group]) }}#{{ $group }}" class="btn-link">{{ __('classifieds.settings.reset') }}</a>@endif
                        </div>
                    @endif
                </div>
            </form>
        </section>
    @endforeach
    @includeWhen(Access::allows('admin.safe_deal.view'), 'safe_deals::partials.settings_card')
</x-layouts.admin>
