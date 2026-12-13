{{--
    M12.05 / M12.04 Sales settings, owner only: the most discount each
    role may give (percent of the bill, FR-M12.05-04; the owner has no
    limit) and the memo's phone, footer and "total due" line. Written by
    hand (a settings page, not a CRUD).
--}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('sales.settings.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-3">{{ __('sales.settings.title') }}</h1>

    @include('sales::partials.nav')

    <form method="POST" action="{{ route('panel.sales.settings_update') }}" class="space-y-4 max-w-2xl" novalidate>
        @csrf
        @method('PUT')

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('sales.settings.limits') }}</h2>
            <p class="help">{{ __('sales.settings.limits_help') }}</p>
            {{-- OI-177: the Owner always has 100%, not changeable (Discounts module, batch 6). --}}
            <div class="grid grid-cols-3 gap-3 items-center">
                <p class="col-span-2 text-sm font-medium">{{ __('discounts.owner_role') }}</p>
                <p class="text-sm text-gray-700">{{ __('discounts.owner_fixed', ['limit' => Display::number(100)]) }}</p>
            </div>
            @forelse ($roles as $role)
                <div class="grid grid-cols-3 gap-3 items-end">
                    <p class="col-span-2 text-sm font-medium pb-2">{{ $role['name'] }}</p>
                    <x-form.number name="limits[{{ $role['key'] }}]" :label="__('sales.settings.limit')" :value="rtrim(rtrim(number_format((float) $role['limit'], 2, '.', ''), '0'), '.')" :decimals="2" />
                </div>
            @empty
                <p class="text-sm text-gray-600">{{ __('sales.settings.no_roles') }}</p>
            @endforelse
        </section>

        <section class="card space-y-3">
            <h2 class="font-semibold">{{ __('sales.settings.memo') }}</h2>
            <x-form.mobile name="memo_phone" :label="__('sales.settings.memo_phone')" :value="old('memo_phone', $memo['phone'])" :help="__('sales.settings.memo_phone_help')" />
            <x-form.text name="memo_footer" :label="__('sales.settings.memo_footer')" :value="old('memo_footer', $memo['footer'])" maxlength="120" />
            <x-form.checkbox name="memo_show_total_due" :label="__('sales.settings.memo_show_total_due')" :checked="old('memo_show_total_due', $memo['show_total_due'])" />
        </section>

        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.sales.index') }}" class="btn-link">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
