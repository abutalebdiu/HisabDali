{{--
    PG-P15 Checkout (M17.02): who it goes to, the place (sets each seller's
    charge, M19.08), how to pay, and beside it every seller's part with the
    ways to get it and the total. That part is drawn again by the server
    when the place or a way changes; without JavaScript the button brings
    the new total back before anything is ordered. Needs $cart, $user,
    $addresses, $thana, $line, $payments, $books, $key. Added by hand (batch
    13).
--}}
@php $pay = old('payment', array_key_first($payments)); @endphp

<x-layouts.shop :title="__('site.checkout.title')">
    @include('site.partials.checkout-steps', ['step' => 1])
    <h1 class="mt-6 text-2xl font-bold text-gray-900">{{ __('site.checkout.title') }}</h1>

    @if ($user === null)
        <p class="mt-3 text-sm text-gray-600">{{ __('shop_order.guest') }} <a href="{{ route('login') }}" class="font-medium text-emerald-700 hover:underline">{{ __('shop_order.guest_login') }}</a></p>
    @endif
    @error('order')<p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror

    <form id="checkout" method="POST" action="{{ route('shop.checkout.store') }}" data-quote="{{ route('shop.checkout.quote') }}" class="mt-5 grid gap-6 lg:grid-cols-3" novalidate>
        @csrf
        <input type="hidden" name="key" value="{{ $key }}">
        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@include('site.partials.icon', ['name' => 'user', 'class' => 'h-5 w-5 text-emerald-700']) {{ __('site.checkout.contact') }}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-auth.input name="name" icon="user" :label="__('site.checkout.fields.name')" :value="$user?->name" maxlength="100" autocomplete="name" required />
                    <x-auth.input name="mobile" icon="phone" type="tel" :label="__('site.checkout.fields.mobile')" :value="$user?->localMobile()" :help="__('site.checkout.mobile_help')" inputmode="tel" maxlength="14" autocomplete="tel" required />
                </div>
            </section>

            <section id="checkout_place" class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@include('site.partials.icon', ['name' => 'pin', 'class' => 'h-5 w-5 text-emerald-700']) {{ __('site.checkout.address_title') }}</h2>
                <p data-no-delivery @class(['mt-2 text-sm text-gray-600', 'hidden' => $cart['sends']])>{{ __('shop_order.no_address') }}</p>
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
                <div class="mt-4">
                    <x-form.textarea name="address" :label="__('site.checkout.fields.address')" :help="__('site.checkout.address_help')" :value="$line" maxlength="300" class="h-24" required />
                    <p class="mt-2 flex items-start gap-2 text-xs text-gray-600">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-4 w-4 shrink-0 text-emerald-700'])<span>{{ __('location.privacy_order') }}</span></p>
                </div>
                @if ($user !== null)
                    <label class="mt-3 flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="save_address" value="1" class="h-4 w-4 accent-emerald-600" @checked(old('save_address'))> {{ __('shop_order.save_address') }}</label>
                @endif
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">@include('site.partials.icon', ['name' => 'cash', 'class' => 'h-5 w-5 text-emerald-700']) {{ __('site.checkout.payment_title') }}</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($payments as $method => $text)
                        <label class="flex items-start gap-3 rounded-xl border border-gray-200 p-4 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="payment" value="{{ $method }}" class="mt-0.5 h-4 w-4 accent-emerald-600" @checked($pay === $method)>
                            <span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-gray-900">{{ $text['title'] }}</span><span class="block text-xs text-gray-500">{{ $text['text'] }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('payment')<p class="error">{{ $message }}</p>@enderror
                <div class="mt-4">
                    <x-form.textarea name="note" :label="__('site.checkout.fields.note')" maxlength="300" class="h-20" />
                </div>
                @if ($books !== [])
                    <div class="mt-4">
                        <label for="book" class="label">{{ __('buyer_entries.ask') }}</label>
                        <select id="book" name="book" class="input h-12">
                            <option value="">{{ __('buyer_entries.none') }}</option>
                            @foreach ($books as $id => $book)
                                <optgroup label="{{ $book['name'] }}">
                                    @foreach ($book['kinds'] as $kind)<option value="{{ $id }}:{{ $kind }}" @selected(old('book') === $id.':'.$kind)>{{ __('buyer_entries.kinds.'.$kind) }}</option>@endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <p class="help">{{ __('buyer_entries.ask_help') }} {{ __('buyer_entries.private') }}</p>
                        @error('book')<p class="error">{{ $message }}</p>@enderror
                    </div>
                @endif
            </section>
        </div>

        <aside id="checkout_parts" class="h-fit rounded-2xl border border-gray-200 bg-white p-6 shadow-sm" aria-live="polite">
            @include('shop_orders::partials.parts', ['cart' => $cart, 'changed' => $errors->has('total')])
        </aside>
    </form>
    <script>
        (() => {
            const form = document.getElementById('checkout'), parts = document.getElementById('checkout_parts'), place = document.getElementById('checkout_place');
            let turn = 0;
            const look = async () => {
                const mine = ++turn;
                parts.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = true; });
                try {
                    const answer = await fetch(form.dataset.quote, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (mine !== turn) return;
                    if (!answer.ok) throw new Error(answer.status);
                    parts.innerHTML = await answer.text();
                    const sends = parts.querySelector('[data-sends]')?.dataset.sends === '1';
                    place.querySelector('[data-no-delivery]').classList.toggle('hidden', sends);
                } catch {
                    // The button still works: the server looks at the total again and asks first.
                    if (mine === turn) parts.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = false; });
                }
            };
            form.addEventListener('change', (e) => {
                if (e.target.name === 'district' || e.target.name === 'thana' || e.target.name === 'saved_address' || e.target.name.startsWith('method[')) look();
            });
            // Enter: in the coupon field it puts the code in, anywhere else it orders (batch 18).
            form.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter' || e.target.tagName !== 'INPUT' || e.target.type === 'submit') return;
                e.preventDefault();
                parts.querySelector(e.target.name === 'coupon_code' ? '[data-coupon-add]' : '[data-place]')?.click();
            });
            form.addEventListener('submit', () => setTimeout(() => parts.querySelectorAll('button[type="submit"]').forEach((b) => { b.disabled = true; })));
            window.addEventListener('pageshow', (e) => { if (e.persisted) look(); });
        })();
    </script>
</x-layouts.shop>
