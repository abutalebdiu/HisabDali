{{-- M18.08, M18.11 Settings of payouts (admin). Needs $settings, $defaults. Added by hand (batch 16). --}}
@php $on = fn (string $key) => old('change_reason') === null ? (bool) $settings[$key] : (bool) old($key); @endphp
<x-layouts.admin :title="__('seller_payout.nav.settings')">
    @include('seller_payouts::partials.nav', ['here' => 'settings'])
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('seller_payout.nav.settings') }}</h1>
    <form method="POST" action="{{ route('admin.seller_payouts.settings.save') }}" class="space-y-4" novalidate>
        @csrf
        @method('PUT')
        <section class="card space-y-4">
            @foreach (['two_people', 'auto_make', 'offset_dues'] as $key)
                <x-form.checkbox :name="$key" :label="__('seller_payout.settings.fields.'.$key)" :checked="$on($key)" :help="__('seller_payout.settings.help.'.$key)" />
            @endforeach
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['min_taka', 'wait_hours'] as $key)
                    <x-form.number :name="$key" :label="__('seller_payout.settings.fields.'.$key)" :value="$settings[$key]" :decimals="0" :help="__('seller_payout.settings.help.'.$key)" required />
                @endforeach
            </div>
            <x-form.textarea name="change_reason" :label="__('seller_payout.settings.fields.change_reason')" maxlength="200" rows="2" required />
            <p class="help">{{ __('seller_payout.settings.elsewhere') }}</p>
        </section>
        @allowed('admin.seller_payout.update')
        <button type="submit" class="btn-primary h-11 !bg-indigo-600 px-6 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
        @endallowed
    </form>
</x-layouts.admin>
