{{-- PG-P15 Checkout (sample): who it goes to, district (sets each seller's charge tier, M19.08) and address, payment, summary. Places a sample order only. --}}
@php use App\Support\Display; use App\Modules\Settings\ShopRules; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog as C; use App\Support\Site\ShopCatalog; $pay = old('payment', 'cod'); @endphp

<x-layouts.shop :title="__('site.checkout.title')">
    @include('site.partials.checkout-steps', ['step' => 1])
    <h1 class="mt-6 text-2xl font-bold text-gray-900">{{ __('site.checkout.title') }}</h1>

    <form method="POST" action="{{ route('shop.checkout.store') }}" class="mt-5 grid gap-6 lg:grid-cols-3" novalidate>
        @csrf
        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@include('site.partials.icon', ['name' => 'user', 'class' => 'h-5 w-5 text-emerald-700']) {{ __('site.checkout.contact') }}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-auth.input name="name" icon="user" :label="__('site.checkout.fields.name')" maxlength="100" autocomplete="name" required />
                    <x-auth.input name="mobile" icon="phone" type="tel" :label="__('site.checkout.fields.mobile')" :help="__('site.checkout.mobile_help')" inputmode="tel" maxlength="14" autocomplete="tel" required />
                </div>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-5 w-5 text-emerald-700']) {{ __('site.checkout.address_title') }}</h2>
                @if ($addresses !== [])
                    @include('site.partials.saved-addresses', ['districtId' => 'district', 'upazilaId' => 'thana', 'lineId' => 'address', 'current' => ['district' => $cart['district'], 'upazila' => $thana]])
                @endif
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="district" class="label">{{ __('site.checkout.fields.district') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.location-select', ['id' => 'district', 'selected' => $cart['district'], 'required' => true, 'class' => 'input h-12'.($errors->has('district') ? ' input-error' : '')])
                        <p class="help">{{ __('site.checkout.district_help') }}</p>
                        @error('district')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="thana" class="label">{{ __('location.upazila') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.upazila-select', ['id' => 'thana', 'name' => 'thana', 'districtId' => 'district', 'required' => true, 'selected' => $thana, 'class' => 'input h-12'.($errors->has('thana') ? ' input-error' : '')])
                        @error('thana')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="mt-4 rounded-xl border border-emerald-100 bg-emerald-50 p-4">
                    <p class="flex items-center text-sm font-semibold text-emerald-900">@include('site.partials.icon', ['name' => 'truck', 'class' => 'mr-2 h-5 w-5'])<span>{{ __('site.shop.charge_table') }}</span></p>
                    <ul @class(['mt-3 grid gap-2 text-center text-sm', 'grid-cols-3' => count(ShopRules::charges()) === 3, 'grid-cols-4' => count(ShopRules::charges()) === 4])>
                        @foreach (ShopRules::charges() as $key => $amount)
                            <li class="rounded-lg border border-emerald-200 bg-white px-2 py-2"><span class="block text-xs text-gray-500">{{ __('site.shop.tiers.'.$key) }}</span><span class="block font-semibold text-gray-900">৳{{ Display::number($amount) }}</span></li>
                        @endforeach
                    </ul>
                    @if ($cart['district'])
                        <ul class="mt-3 space-y-1 text-sm text-emerald-900">
                            @foreach ($cart['groups'] as $group)
                                <li class="flex justify-between gap-4"><span class="min-w-0 flex-1">{{ C::t($group['seller']['name']) }} ({{ C::t($group['seller']['area']) }} → {{ C::t(Locations::district($cart['district'])) }})</span><span class="shrink-0 font-medium">{{ __('site.shop.tiers.'.$group['tier']) }} · {{ $group['free'] ? __('site.shop.free') : '৳'.Display::number($group['delivery']) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                    @include('site.partials.charge-rules', ['class' => 'mt-3 space-y-1 text-sm text-emerald-900'])
                    <p class="mt-2 text-xs text-emerald-800">{{ __('site.shop.per_seller_note') }}</p>
                </div>
                <div class="mt-4">
                    <x-form.textarea name="address" :label="__('site.checkout.fields.address')" :help="__('site.checkout.address_help')" :value="$line" maxlength="300" class="h-24" required />
                    <p class="mt-2 flex items-start gap-2 text-xs text-gray-600">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-4 w-4 shrink-0 text-emerald-700'])<span>{{ __('location.privacy_order') }}</span></p>
                </div>
                <div class="mt-4">
                    <x-form.textarea name="note" :label="__('site.checkout.fields.note')" maxlength="300" class="h-20" />
                </div>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@include('site.partials.icon', ['name' => 'cash', 'class' => 'h-5 w-5 text-emerald-700']) {{ __('site.checkout.payment_title') }}</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach (__('site.checkout.payments') as $key => $method)
                        <label @class(['flex items-start gap-3 rounded-xl border p-4', 'border-emerald-600 bg-emerald-50' => $pay === $key, 'border-gray-200' => $pay !== $key])>
                            <input type="radio" name="payment" value="{{ $key }}" class="mt-0.5 h-4 w-4 accent-emerald-600" @checked($pay === $key)>
                            <span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-gray-900">{{ $method['title'] }}</span><span class="block text-xs text-gray-500">{{ $method['text'] }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('payment')<p class="error">{{ $message }}</p>@enderror
            </section>
        </div>

        <aside class="h-fit rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-gray-900">{{ __('site.shop.summary') }}</h2>
            <ul class="mt-4 space-y-3 border-b border-gray-100 pb-4">
                @foreach ($cart['lines'] as $line)
                    <li class="flex items-center gap-3 text-sm">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-emerald-50 text-xl" aria-hidden="true">{{ $line['product']['icon'] }}</span>
                        <span class="min-w-0 flex-1 text-gray-700">{{ C::t($line['product']['name']) }} × {{ Display::number($line['qty']) }}</span>
                        <span class="shrink-0 font-medium text-gray-900">{{ ShopCatalog::taka($line['total_paisa'] ?? $line['total'] * 100) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">@include('site.partials.order-summary', ['cart' => $cart])</div>
            <button type="submit" class="btn-primary mt-5 h-12 w-full justify-center text-base">{{ __('site.checkout.place') }}</button>
            <p class="mt-3 text-center text-xs text-gray-500">{{ __('site.checkout.agree') }}</p>
            <a href="{{ route('shop.cart') }}" class="mt-3 block text-center text-sm font-medium text-emerald-700 hover:underline">← {{ __('site.checkout.back_to_cart') }}</a>
        </aside>
    </form>
</x-layouts.shop>
