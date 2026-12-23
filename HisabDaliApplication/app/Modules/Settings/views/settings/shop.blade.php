{{-- M19.09 Shop rules (admin): delivery charge by area, same-upazila rate, how the charge is counted, free delivery, sale area per category (M15.13) and vehicle listing fee (M15.14). --}}
@php
    use App\Support\Display;
    use App\Modules\Settings\ShopRules;
    use App\Support\Site\SampleCatalog as C;

    $taka = fn ($v) => '৳'.Display::number(number_format((int) $v));
    $on = fn (string $field) => \App\Support\TickBox::on($field, $rules[$field]);
    $basis = old('basis', $rules['basis']);
    $exampleAmount = 500;
    $exampleCharge = ShopRules::freeFrom() !== null && $exampleAmount >= ShopRules::freeFrom() ? __('site.shop.free') : $taka(ShopRules::charge('country'));
@endphp

<x-layouts.admin :title="__('settings.shop.title')">
    <div class="mb-6">
        <p class="text-sm font-medium text-emerald-700">{{ __('settings.menu') }}</p>
        <h1 class="mt-1 text-2xl font-bold text-gray-900">{{ __('settings.shop.title') }}</h1>
        <p class="mt-2 max-w-3xl text-sm leading-relaxed text-gray-600">{{ __('settings.shop.intro') }}</p>
    </div>

    <section class="card mb-6">
        <p class="text-sm font-semibold text-gray-900">{{ __('settings.shop.now') }}</p>
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
            @foreach (ShopRules::charges() as $tier => $amount)
                <div class="rounded-lg bg-emerald-50 px-3 py-2"><dt class="text-xs text-emerald-800">{{ __('site.shop.tiers.'.$tier) }}</dt><dd class="text-lg font-bold text-gray-900">{{ $taka($amount) }}</dd></div>
            @endforeach
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('settings.shop.basis_title') }}</dt><dd class="font-medium text-gray-900">{{ __('settings.shop.basis.'.$rules['basis'].'.title') }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('settings.shop.free_title') }}</dt><dd class="font-medium text-gray-900">{{ ShopRules::freeFrom() === null ? __('settings.shop.off') : $taka(ShopRules::freeFrom()).'+' }}</dd></div>
            <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('settings.shop.vehicle_title') }}</dt><dd class="font-medium text-gray-900">{{ ShopRules::vehicleFee() === null ? __('settings.shop.off') : $taka(ShopRules::vehicleFee()) }}</dd></div>
            @if (count(ShopRules::charges()) === 3)
                <div class="rounded-lg bg-gray-50 px-3 py-2"><dt class="text-xs text-gray-500">{{ __('site.shop.tiers.upazila') }}</dt><dd class="font-medium text-gray-900">{{ __('settings.shop.off') }}</dd></div>
            @endif
        </dl>
        <p class="mt-3 text-sm text-gray-600"><span class="font-medium text-gray-900">{{ __('settings.shop.example_title') }}:</span> {{ __('settings.shop.example', ['amount' => Display::number($exampleAmount), 'charge' => $exampleCharge]) }}</p>
    </section>

    <form method="POST" action="{{ route('admin.settings.shop.update') }}" class="space-y-6" novalidate>
        @csrf
        @method('PUT')

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('settings.shop.charges_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('settings.shop.charges_text') }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                @foreach (['district', 'division', 'country'] as $tier)
                    <x-form.number :name="'charge_'.$tier" :label="__('settings.shop.fields.charge_'.$tier)" :value="$rules['charges'][$tier]" :decimals="0" required
                                   :help="__('settings.shop.default', ['value' => $taka($defaults['charges'][$tier])])" />
                @endforeach
            </div>
            <div class="mt-5 rounded-lg border border-gray-200 p-4">
                <label class="flex items-start">
                    {{ \App\Support\TickBox::mark('upazila_enabled') }}<input type="checkbox" name="upazila_enabled" value="1" @checked($on('upazila_enabled')) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                    <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('settings.shop.upazila_on') }}</span><span class="help block">{{ __('settings.shop.upazila_help') }}</span></span>
                </label>
                <div class="mt-3 sm:w-1/3">
                    <x-form.number name="charge_upazila" :label="__('settings.shop.fields.charge_upazila')" :value="$rules['charges']['upazila']" :decimals="0" required />
                </div>
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('settings.shop.basis_title') }}</h2>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach (ShopRules::BASES as $key)
                    <label @class(['flex items-start rounded-lg border p-4', 'border-emerald-600 bg-emerald-50 ring-2 ring-emerald-600/20' => $basis === $key, 'border-gray-200' => $basis !== $key])>
                        <input type="radio" name="basis" value="{{ $key }}" @checked($basis === $key) class="mr-3 mt-1 h-4 w-4 border-gray-300 text-emerald-600">
                        <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('settings.shop.basis.'.$key.'.title') }}</span><span class="help block">{{ __('settings.shop.basis.'.$key.'.text') }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('basis')<p class="error">{{ $message }}</p>@enderror
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('settings.shop.free_title') }}</h2>
            <label class="mt-4 flex items-start">
                {{ \App\Support\TickBox::mark('free_enabled') }}<input type="checkbox" name="free_enabled" value="1" @checked($on('free_enabled')) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('settings.shop.free_on') }}</span><span class="help block">{{ __('settings.shop.free_help') }}</span></span>
            </label>
            <div class="mt-3 sm:w-1/3">
                <x-form.number name="free_min" :label="__('settings.shop.fields.free_min')" :value="$rules['free_min']" :decimals="0" required />
            </div>
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('settings.shop.scope_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('settings.shop.scope_text') }}</p>
            <div class="mt-4 overflow-x-auto rounded-lg border border-gray-200">
                <table class="table">
                    <thead><tr><th>{{ __('settings.shop.scope_category') }}</th><th class="w-64">{{ __('settings.shop.scope_area') }}</th></tr></thead>
                    <tbody>
                        @foreach ($categories as $category)
                            <tr>
                                <td><span class="mr-2">{{ $category['icon'] }}</span>{{ C::t($category) }}</td>
                                <td><x-form.select :name="'scope['.$category['slug'].']'" :value="$rules['category_scope'][$category['slug']] ?? 'country'" :options="__('settings.shop.scopes')" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">🚚 {{ __('settings.shop.vehicles_fixed') }}</p>
            <label class="mt-4 flex items-start">
                {{ \App\Support\TickBox::mark('seller_may_narrow') }}<input type="checkbox" name="seller_may_narrow" value="1" @checked($on('seller_may_narrow')) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('settings.shop.narrow_on') }}</span><span class="help block">{{ __('settings.shop.narrow_help') }}</span></span>
            </label>
        </section>

        {{-- M15.12 Added by hand (batch 12). --}}
        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('settings.shop.review_title') }}</h2>
            <div class="mt-3 sm:w-1/3">
                <x-form.number name="review_first" :label="__('settings.shop.fields.review_first')" :value="$rules['review_first']" :decimals="0" />
            </div>
            <p class="help">{{ __('settings.shop.review_help') }}</p>
        </section>

        {{-- M17.02, M17.04, M17.07 Added by hand (batch 13). --}}
        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('settings.shop.orders_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('settings.shop.orders_text') }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (['answer_hours', 'cancel_hours', 'near_days', 'far_days', 'pickup_days', 'wrong_days', 'max_open_orders'] as $limit)
                    <x-form.number :name="$limit" :label="__('settings.shop.fields.'.$limit)" :value="$rules[$limit]" :decimals="0" :help="__('settings.shop.order_help.'.$limit)" />
                @endforeach
            </div>
            @foreach (['cancel_unsent', 'guest_orders'] as $box)
                <label class="mt-4 flex items-start">
                    {{ \App\Support\TickBox::mark($box) }}<input type="checkbox" name="{{ $box }}" value="1" @checked($on($box)) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                    <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('settings.shop.'.$box.'_on') }}</span><span class="help block">{{ __('settings.shop.'.$box.'_help') }}</span></span>
                </label>
            @endforeach
        </section>

        {{-- M17.08, M18.10, M19.02, M19.03 Added by hand (batch 14). --}}
        @foreach (['door' => ['door_code_tries', 'delivery_tries', 'pickup_more_days'], 'cod' => ['cod_max', 'cod_guest_max', 'cod_refused', 'cod_refused_days'], 'weight' => ['weight_less', 'change_hours'],
            'heavy' => ['heavy_from_kg', 'heavy_district', 'heavy_division', 'heavy_country'], 'online' => ['unpaid_minutes', 'release_days', 'refund_hours']] as $group => $limits)
            <section class="card">
                <h2 class="font-semibold text-gray-900">{{ __('settings.shop.'.$group.'_title') }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ __('settings.shop.'.$group.'_text') }}</p>
                @foreach (['door' => ['door_code'], 'heavy' => ['heavy_enabled', 'heavy_when_free']][$group] ?? [] as $box)
                    <label class="mt-4 flex items-start">
                        {{ \App\Support\TickBox::mark($box) }}<input type="checkbox" name="{{ $box }}" value="1" @checked($on($box)) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                        <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('settings.shop.'.$box.'_on') }}</span><span class="help block">{{ __('settings.shop.'.$box.'_help') }}</span></span>
                    </label>
                @endforeach
                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($limits as $limit)
                        <x-form.number :name="$limit" :label="__('settings.shop.fields.'.$limit)" :value="$rules[$limit]" :decimals="0" :help="__('settings.shop.order_help.'.$limit)" />
                    @endforeach
                </div>
            </section>
        @endforeach

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('settings.shop.vehicle_title') }}</h2>
            <label class="mt-4 flex items-start">
                {{ \App\Support\TickBox::mark('vehicle_fee_enabled') }}<input type="checkbox" name="vehicle_fee_enabled" value="1" @checked($on('vehicle_fee_enabled')) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('settings.shop.vehicle_on') }}</span><span class="help block">{{ __('settings.shop.vehicle_help') }}</span></span>
            </label>
            <div class="mt-3 grid gap-4 sm:grid-cols-3">
                <x-form.number name="vehicle_fee" :label="__('settings.shop.fields.vehicle_fee')" :value="$rules['vehicle_fee']" :decimals="0" required />
                <x-form.number name="vehicle_days" :label="__('settings.shop.fields.vehicle_days')" :value="$rules['vehicle_days']" :decimals="0" required />
            </div>
        </section>

        <div>
            <button type="submit" class="btn-primary h-11 px-6">{{ __('settings.shop.save') }}</button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.settings.shop.reset') }}" class="mt-3" onsubmit="return confirm(@js(__('settings.shop.reset_confirm')))">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn-link">{{ __('settings.shop.reset') }}</button>
    </form>
</x-layouts.admin>
