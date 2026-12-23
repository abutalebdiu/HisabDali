{{--
    M36 AI settings (admin, /admin/ai/settings). Added by hand (a settings
    page like the fee settings, not a generated CRUD): what runs now (the
    provider adapter, whether the HTTP adapter has its environment values —
    never the values —, the active prompt of each feature, this month's
    cost); the emergency switch and the feature switches; the platform
    default monthly limit and the per-user limits; warning percents; the
    platform budget, prices per million tokens and the dollar rate; the
    reason for the change. Saved with an audit row (old and new values).
--}}
@php
    use App\Modules\Ai\Support\AiKeys;
    use App\Support\Display;

    $default = fn (string $key) => __('ai_settings.default', ['value' => $defaults[$key] === null ? __('ai_settings.not_set') : Display::number((string) $defaults[$key])]);
    $enabled = \App\Support\TickBox::on('enabled', $settings['enabled']);
@endphp

<x-layouts.admin :title="__('ai_settings.title')">
    @include('ai::partials.nav', ['current' => 'ai_settings'])

    <div class="mb-6">
        <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">{{ __('ai_settings.title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-relaxed text-gray-600">{{ __('ai_settings.intro') }}</p>
    </div>

    <section class="card mb-6">
        <p class="text-sm font-semibold text-gray-900">{{ __('ai_settings.now') }}</p>
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
            <div @class(['rounded-lg px-3 py-2', 'bg-emerald-50' => $settings['enabled'], 'bg-red-50' => ! $settings['enabled']])>
                <dt class="text-xs text-gray-500">{{ __('ai_settings.fields.enabled') }}</dt>
                <dd class="text-lg font-bold text-gray-900">{{ $settings['enabled'] ? __('ai_settings.on') : __('ai_settings.paused') }}</dd>
            </div>
            <div class="rounded-lg bg-gray-50 px-3 py-2">
                <dt class="text-xs text-gray-500">{{ __('ai_settings.provider') }}</dt>
                <dd class="font-medium text-gray-900">{{ __('ai_settings.providers.'.$provider) }}</dd>
                @if ($provider === 'http')
                    <dd class="text-xs {{ $httpReady ? 'text-emerald-700' : 'text-red-700' }}">{{ $httpReady ? __('ai_settings.http_ready') : __('ai_settings.http_missing') }}</dd>
                @endif
            </div>
            <div class="rounded-lg bg-gray-50 px-3 py-2">
                <dt class="text-xs text-gray-500">{{ __('ai_settings.active_prompts') }}</dt>
                @foreach ($prompts as $key => $label)
                    <dd class="font-mono text-xs {{ $label ? 'text-gray-900' : 'text-red-700' }}">{{ $label ?? $key.': '.__('ai_settings.no_active') }}</dd>
                @endforeach
            </div>
            <div class="rounded-lg bg-gray-50 px-3 py-2">
                <dt class="text-xs text-gray-500">{{ __('ai_settings.spent') }}</dt>
                <dd class="text-lg font-bold text-gray-900">${{ Display::number(number_format($spent, 2, '.', '')) }}</dd>
                <dd class="text-xs text-gray-500">{{ __('ai_settings.budget_states.'.$budgetState) }}</dd>
            </div>
        </dl>
        <p class="mt-3 text-xs text-gray-500">{{ __('ai_settings.provider_help') }}</p>
    </section>

    <form method="POST" action="{{ route('admin.ai_settings.update') }}" class="space-y-6" novalidate>
        @csrf
        @method('PUT')

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('ai_settings.switch_title') }}</h2>
            <label class="mt-4 flex items-start">
                {{ \App\Support\TickBox::mark('enabled') }}<input type="checkbox" name="enabled" value="1" @checked($enabled) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600">
                <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('ai_settings.fields.enabled') }}</span><span class="help block">{{ __('ai_settings.help.enabled') }}</span></span>
            </label>
            @foreach ((array) $settings['features'] as $feature => $on)
                <label class="mt-3 flex items-start">
                    {{ \App\Support\TickBox::mark('features.'.$feature) }}<input type="checkbox" name="features[{{ $feature }}]" value="1" @checked(\App\Support\TickBox::on('features.'.$feature, $on)) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600">
                    <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('ai_settings.features.'.$feature) }}</span><span class="help block">{{ __('ai_settings.help.feature') }}</span></span>
                </label>
            @endforeach
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('ai_settings.limits_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('ai_settings.limits_help') }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @foreach (['default_monthly_requests', 'max_requests_per_user_day', 'max_requests_per_user_minute', 'warn_percent'] as $key)
                    <x-form.number :name="$key" :label="__('ai_settings.fields.'.$key)" :value="$settings[$key]" :decimals="0" required
                                   :help="__('ai_settings.help.'.$key).' '.$default($key)" />
                @endforeach
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('ai_settings.cost_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('ai_settings.cost_help') }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-form.number name="platform_monthly_budget_usd" :label="__('ai_settings.fields.platform_monthly_budget_usd')" :value="$settings['platform_monthly_budget_usd']" :decimals="2"
                               :help="__('ai_settings.help.platform_monthly_budget_usd')" />
                <x-form.number name="budget_warn_percent" :label="__('ai_settings.fields.budget_warn_percent')" :value="$settings['budget_warn_percent']" :decimals="0" required
                               :help="__('ai_settings.help.budget_warn_percent').' '.$default('budget_warn_percent')" />
                <x-form.number name="price_input_per_million_usd" :label="__('ai_settings.fields.price_input_per_million_usd')" :value="$settings['price_input_per_million_usd']" :decimals="6"
                               :help="__('ai_settings.help.price')" />
                <x-form.number name="price_output_per_million_usd" :label="__('ai_settings.fields.price_output_per_million_usd')" :value="$settings['price_output_per_million_usd']" :decimals="6"
                               :help="__('ai_settings.help.price')" />
                <x-form.number name="usd_to_bdt" :label="__('ai_settings.fields.usd_to_bdt')" :value="$settings['usd_to_bdt']" :decimals="4"
                               :help="__('ai_settings.help.usd_to_bdt')" />
            </div>
        </section>

        @allowed(AiKeys::SETTINGS_UPDATE)
            <section class="card">
                <x-form.text name="change_reason" :label="__('ai_settings.fields.change_reason')" required :help="__('ai_settings.help.change_reason')" maxlength="250" />
                <button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button>
            </section>
        @else
            <p class="text-sm text-gray-500">{{ __('ai_settings.read_only') }}</p>
        @endallowed
    </form>
</x-layouts.admin>
