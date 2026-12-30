{{-- M81.16 The rules of the membership (/admin/service_members/settings). Needs $settings, $fee (the buyer's fee now, paisa), $providers (how many give a discount) and $selling. Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.service_member.update'); $t = fn (string $key, array $v = []) => __('service_members.settings.'.$key, $v);
@endphp
<x-layouts.admin :title="$t('title')">
    @include('service_members::admin.nav', ['at' => 'settings'])
    <h1 class="text-xl font-semibold">{{ $t('title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    <p @class(['mb-4 max-w-3xl rounded-lg px-3 py-2 text-sm', 'bg-emerald-50 text-emerald-900' => $selling, 'bg-amber-50 text-amber-900' => ! $selling])>{{ $t($selling ? 'now_on' : 'now_off') }}</p>
    <form method="POST" action="{{ route('admin.service_members.settings.save') }}" class="max-w-3xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <section class="card">
            <h2 class="font-semibold">{{ $t('gives_title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ $t('gives_help') }}</p>
            <x-form.checkbox name="no_fee" :label="$t('fields.no_fee')" :checked="(bool) $settings['no_fee']" :disabled="! $may" :help="$fee > 0 ? $t('fee_now', ['fee' => Money::show($fee)]) : $t('fee_none')" />
            <x-form.checkbox name="provider_off" :label="$t('fields.provider_off')" :checked="(bool) $settings['provider_off']" :disabled="! $may" :help="$providers > 0 ? $t('providers_now', ['count' => Display::number($providers)]) : $t('providers_none')" />
        </section>
        <section class="card">
            <h2 class="font-semibold">{{ $t('price_title') }}</h2>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <x-form.number name="price" :label="$t('fields.price')" :value="$settings['price_paisa'] === null ? null : Money::toTaka((int) $settings['price_paisa'])" :help="$t('price_help')" :disabled="! $may" />
                <x-form.number name="months" :label="$t('fields.months')" :value="$settings['months']" :decimals="0" :help="$t('months_help')" :disabled="! $may" required />
            </div>
            <x-form.checkbox name="open" :label="$t('fields.open')" :checked="(bool) $settings['open']" :help="$t('open_help')" :disabled="! $may" />
            @error('open')<p class="error">{{ $message }}</p>@enderror
        </section>
        @if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@endif
    </form>
</x-layouts.admin>
