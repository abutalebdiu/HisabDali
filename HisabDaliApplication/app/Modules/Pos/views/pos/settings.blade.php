{{--
    M14.05 / M14.06 The owner's POS settings: whether a bill needs an open
    shift, the difference that needs no reason, printing after a bill, and
    selling without internet. Written by hand (batch 10; a settings page,
    not a CRUD). Needs: $shiftRequired, $shiftTolerance, $autoPrint,
    $offlineEnabled.
--}}
<x-layouts.panel :title="__('pos.settings.title')">
    <a href="{{ route('panel.outlets.index') }}" class="btn-link !px-0 text-sm">← {{ __('outlets.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-3">{{ __('pos.settings.title') }}</h1>

    <form method="POST" action="{{ route('panel.pos.settings_update') }}" class="space-y-4 max-w-2xl" novalidate>
        @csrf
        @method('PUT')

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('pos_shifts.title') }}</h2>
            <x-form.checkbox name="shift_required" :label="__('pos.settings.shift_required')" :checked="$shiftRequired" :help="__('pos.settings.shift_required_help')" />
            <x-form.number name="shift_tolerance" :label="__('pos.settings.shift_tolerance')" :value="$shiftTolerance" :decimals="2" required :help="__('pos.settings.shift_tolerance_help')" />
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('pos.title') }}</h2>
            <x-form.checkbox name="auto_print" :label="__('pos.settings.auto_print')" :checked="$autoPrint" :help="__('pos.settings.auto_print_help')" />
            <x-form.checkbox name="offline_enabled" :label="__('pos.settings.offline_enabled')" :checked="$offlineEnabled" :help="__('pos.settings.offline_enabled_help')" />
            {{-- batch 46 (M83.03): only for a pharmacy --}}
            @if ($receiptLots !== null)<x-form.checkbox name="receipt_lots" :label="__('med_goods.pos.setting')" :checked="$receiptLots" :help="__('med_goods.pos.setting_help')" />@endif
        </section>

        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
