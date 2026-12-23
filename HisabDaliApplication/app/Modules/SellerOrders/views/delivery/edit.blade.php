{{--
    M15.06 Delivery area, own charges and pickup (/panel/seller/delivery).
    Added by hand (batch 12). Beside every own charge stands the HisabDali
    one, which it may not pass. Needs: $rule, $charges (tier => taka),
    $freeFrom, $perItem, $district.
--}}
@php
    use App\Modules\SellerOrders\Models\SellerDeliveryRule;
    use App\Support\Access\Access;
    use App\Support\Display;
    use App\Support\Site\Locations;
    use App\Support\Site\SampleCatalog;

    $canSave = Access::allows('commerce.seller.delivery.update');
    $out = \App\Support\TickBox::picked('not_served', $rule->not_served ?? []);
@endphp

<x-layouts.panel :title="__('seller_delivery_rules.title')">
    <h1 class="text-xl sm:text-2xl font-semibold">{{ __('seller_delivery_rules.title') }}</h1>
    <p class="mt-1 mb-4 max-w-2xl text-sm text-gray-600">{{ __('seller_delivery_rules.intro') }}</p>

    @if ($district === null)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('seller_delivery_rules.no_district') }}
            @allowed('commerce.seller.store.view')<a href="{{ route('panel.seller_store.edit') }}" class="font-medium underline">{{ __('seller_delivery_rules.store_link') }}</a>@endallowed
        </p>
    @endif

    <form method="POST" action="{{ route('panel.seller_delivery.update') }}" class="space-y-4" novalidate>
        @csrf
        @method('PUT')

        <section class="card">
            <h2 class="font-semibold">{{ __('seller_delivery_rules.send_title') }}</h2>
            @if ($district)<p class="help">{{ __('seller_delivery_rules.from', ['district' => SampleCatalog::t($district)]) }}</p>@endif
            <x-form.checkbox name="sends" :label="__('seller_delivery_rules.fields.sends')" :checked="$rule->sends" :help="__('seller_delivery_rules.help.sends')" />
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-form.select name="widest_scope" :label="__('seller_delivery_rules.fields.widest_scope')" :value="$rule->widest_scope" :options="__('seller_delivery_rules.options.widest_scope')" :help="__('seller_delivery_rules.help.widest_scope')" required />
                <x-form.number name="ready_hours" :label="__('seller_delivery_rules.fields.ready_hours')" :value="$rule->ready_hours" :decimals="0" :help="__('seller_delivery_rules.help.ready_hours')" required />
            </div>

            <details class="mt-4 rounded-lg border border-gray-200" @if ($errors->has('not_served') || $errors->has('not_served.*')) open @endif>
                <summary class="cursor-pointer px-4 py-3 text-sm font-medium">{{ __('seller_delivery_rules.not_served') }}
                    @if ($out !== [])<span class="ml-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('seller_delivery_rules.not_served_count', ['count' => Display::number(count($out))]) }}</span>@endif
                </summary>
                <div class="space-y-3 border-t border-gray-200 px-4 py-3">
                    {{ \App\Support\TickBox::mark('not_served') }}
                    <p class="help !mt-0">{{ __('seller_delivery_rules.not_served_help') }}</p>
                    @foreach (Locations::grouped() as $division => $districts)
                        <fieldset>
                            <legend class="text-sm font-medium text-gray-700">{{ $division }}</legend>
                            <div class="mt-1 grid grid-cols-2 gap-x-3 gap-y-1 sm:grid-cols-4">
                                @foreach ($districts as $key => $name)
                                    <label class="flex items-center gap-2 py-1 text-sm"><input type="checkbox" name="not_served[]" value="{{ $key }}" @checked(in_array($key, $out, true)) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ $name }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </details>
            @error('not_served')<p class="error">{{ $message }}</p>@enderror
        </section>

        <section class="card">
            <h2 class="font-semibold">{{ __('seller_delivery_rules.charge_title') }}</h2>
            <p class="help">{{ __('seller_delivery_rules.charge_intro') }} {{ __('seller_delivery_rules.'.($perItem ? 'per_item' : 'per_order')) }}</p>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                @foreach ($charges as $tier => $taka)
                    <x-form.number :name="'charge_'.$tier" :label="__('seller_delivery_rules.fields.charge_'.$tier)" :value="$rule->{'charge_'.$tier}" :decimals="0" :help="__('seller_delivery_rules.charge_shop', ['amount' => Display::number($taka)])" />
                @endforeach
                <x-form.number name="free_from" :label="__('seller_delivery_rules.fields.free_from')" :value="$rule->free_from" :decimals="0" :help="__('seller_delivery_rules.help.free_from')" />
            </div>
            @if (App\Modules\Settings\ShopRules::get('heavy_enabled'))
                <x-form.checkbox name="no_heavy" :label="__('seller_delivery_rules.fields.no_heavy')" :checked="$rule->no_heavy" :help="__('seller_delivery_rules.help.no_heavy')" />
            @elseif ($rule->no_heavy)
                <input type="hidden" name="no_heavy" value="1">
            @endif
            @if ($freeFrom !== null)<p class="help mt-2">{{ __('seller_delivery_rules.shop_free', ['amount' => Display::number($freeFrom)]) }}</p>@endif
        </section>

        <section class="card">
            <h2 class="font-semibold">{{ __('seller_delivery_rules.pickup_title') }}</h2>
            <x-form.checkbox name="pickup" :label="__('seller_delivery_rules.fields.pickup')" :checked="$rule->pickup" :help="__('seller_delivery_rules.help.pickup')" />
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-form.text name="pickup_place" :label="__('seller_delivery_rules.fields.pickup_place')" :value="$rule->pickup_place" maxlength="200" :help="__('seller_delivery_rules.help.pickup_place')" />
                <x-form.text name="pickup_note" :label="__('seller_delivery_rules.fields.pickup_note')" :value="$rule->pickup_note" maxlength="300" :help="__('seller_delivery_rules.help.pickup_note')" />
                <x-form.checkboxes name="pickup_days" :label="__('seller_delivery_rules.fields.pickup_days')" :value="$rule->pickup_days ?? []" :options="__('seller_store.days')" />
                <x-form.text type="time" name="pickup_opens" :label="__('seller_delivery_rules.fields.pickup_opens')" :value="$rule->pickup_opens" />
                <x-form.text type="time" name="pickup_closes" :label="__('seller_delivery_rules.fields.pickup_closes')" :value="$rule->pickup_closes" />
            </div>
        </section>

        @if ($canSave)
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        @endif
    </form>
</x-layouts.panel>
