{{--
    M32.07 AI credit settings (platform admin). Added by hand: selling on or
    off, credits per draft and per feature, the low-balance notice, and the
    reason, kept in the audit log. The free drafts of a month are set on the
    AI settings page (M36.07).
--}}
@php
    use App\Modules\AiCredits\Support\AiCreditKeys;
    use App\Support\Display;
@endphp

<x-layouts.admin :title="__('ai_credit_settings.title')">
    @include('ai_credits::partials.nav', ['active' => 'settings'])
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('ai_credit_settings.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('ai_credit_settings.intro', ['free' => Display::number($free)]) }}</p>

    <form method="POST" action="{{ route('admin.ai_credit_settings.update') }}" class="space-y-4 max-w-3xl" novalidate>
        @csrf
        @method('PUT')

        <section class="card">
            <x-form.checkbox name="selling" :label="__('ai_credit_settings.fields.selling')" :checked="$errors->any() ? (bool) old('selling') : (bool) $settings['selling']" :help="__('ai_credit_settings.help.selling')" />
        </section>

        <section class="card">
            <h2 class="font-semibold">{{ __('ai_credit_settings.cost_title') }}</h2>
            <p class="text-sm text-gray-500 mt-1 mb-4">{{ __('ai_credit_settings.cost_help') }}</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number name="default_cost" :label="__('ai_credit_settings.fields.default_cost')" :value="$settings['default_cost']" required :decimals="0" />
                @foreach ($features as $key => $label)
                    <x-form.number name="costs[{{ $key }}]" :label="$label" :value="$settings['costs'][$key] ?? null" :decimals="0" />
                @endforeach
            </div>
            @error('costs')<p class="error">{{ $message }}</p>@enderror
        </section>

        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.number name="low_balance_alert" :label="__('ai_credit_settings.fields.low_balance_alert')" :value="$settings['low_balance_alert']" required :decimals="0" :help="__('ai_credit_settings.help.low_balance_alert')" />
            <x-form.textarea name="change_reason" :label="__('ai_credit_settings.fields.change_reason')" required maxlength="200" rows="2" :help="__('ai_credit_settings.help.change_reason')" />
        </section>

        @allowed(AiCreditKeys::ADMIN_UPDATE)
        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
        @endallowed
    </form>
</x-layouts.admin>
