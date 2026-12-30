{{--
    PG-P22 বিক্রেতার সাথে যোগাযোগ / Contact a vehicle seller (M15.14). The
    vehicle page's call, message and viewing buttons open this page: book a
    day and time to see it, send a question, or see the seller's number
    (shown only to logged-in buyers). Only for sample vehicles: nothing is sent.
--}}
@php
    use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Http\Requests\Site\ContactRequest;
    $kind = old('kind', 'viewing');
@endphp

<x-layouts.shop :title="__('account.seller_contact.title')">
    <p class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">{{ __('site.shop.sample_page') }}</p>
    <nav aria-label="{{ __('site.common.breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-sm text-gray-500">
        <a class="hover:text-emerald-700" href="{{ route('shop.index') }}">{{ __('site.shop.title') }}</a><span aria-hidden="true">/</span>
        <a class="hover:text-emerald-700" href="{{ route('shop.show', $product['slug']) }}">{{ C::t($product['name']) }}</a><span aria-hidden="true">/</span>
        <span class="text-gray-700" aria-current="page">{{ __('account.seller_contact.title') }}</span>
    </nav>

    <div class="mt-4 flex items-center gap-4 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
        <span class="grid h-16 w-16 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-amber-50 to-orange-50 text-4xl" aria-hidden="true">{{ $product['icon'] }}</span>
        <div class="min-w-0 flex-1">
            <h1 class="text-xl font-bold text-gray-900">{{ __('account.seller_contact.title') }}</h1>
            <p class="truncate text-sm text-gray-600">{{ C::t($product['name']) }} · <span class="font-semibold text-emerald-700">৳{{ Display::number(C::lakhs($product['price'])) }}</span> · {{ C::t($seller['name']) }}, {{ C::t($product['area']) }}</p>
        </div>
    </div>

    @if (session('sample'))
        <p class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ __('site_messages.sample_vehicle') }}</p>
    @endif

    <p class="mt-5 text-sm text-gray-600">{{ __('account.seller_contact.intro') }}</p>

    <div class="mt-4 grid gap-5 lg:grid-cols-3">
        <section id="call" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="flex items-center gap-2 font-bold text-gray-900">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-5 w-5 text-emerald-600']) {{ __('account.seller_contact.call_title') }}</h2>
            @if ($signedIn)
                <p class="mt-3 text-sm text-gray-500">{{ __('account.seller_contact.call_number') }}</p>
                <p class="mt-1 text-2xl font-bold tracking-wide text-gray-900">{{ Display::digits('01XXX-XXXXXX') }}</p>
                <p class="mt-1 text-xs text-amber-700">{{ __('account.sample') }}</p>
            @else
                <p class="mt-3 text-sm text-gray-600">{{ __('account.seller_contact.call_text') }}</p>
                <a href="{{ route('login') }}" class="btn-primary mt-4 h-11 w-full justify-center">{{ __('account.seller_contact.call_login') }}</a>
            @endif
        </section>

        <section id="viewing" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm lg:col-span-2">
            <h2 class="flex items-center gap-2 font-bold text-gray-900">@include('site.partials.icon', ['name' => 'calendar', 'class' => 'h-5 w-5 text-emerald-600']) {{ __('account.seller_contact.viewing_title') }} / {{ __('account.seller_contact.message_title') }}</h2>
            <form method="POST" action="{{ route('shop.contact.store', $product['slug']) }}" class="mt-4 space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-2" role="radiogroup">
                    @foreach (ContactRequest::KINDS as $k)
                        <label @class(['flex cursor-pointer items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-medium', 'border-emerald-600 bg-emerald-50 text-emerald-800' => $kind === $k, 'border-gray-300 text-gray-700' => $kind !== $k])>
                            <input type="radio" name="kind" value="{{ $k }}" @checked($kind === $k) class="h-4 w-4 accent-emerald-600"> {{ __('account.seller_contact.'.($k === 'viewing' ? 'viewing_title' : 'message_title')) }}
                        </label>
                    @endforeach
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-auth.input name="name" icon="user" :label="__('site.contact.name')" required maxlength="100" autocomplete="name" />
                    <x-auth.input name="mobile" icon="phone" type="tel" :label="__('site.contact.mobile')" required inputmode="tel" maxlength="20" placeholder="০১৭১২-৩৪৫৬৭৮" />
                    <div>
                        <label for="date" class="label">{{ __('account.seller_contact.date') }}</label>
                        <input id="date" type="date" name="date" value="{{ old('date') }}" min="{{ now('Asia/Dhaka')->toDateString() }}" max="{{ now('Asia/Dhaka')->addDays(59)->toDateString() }}" @class(['input h-12', 'input-error' => $errors->has('date')])>
                        @error('date')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="slot" class="label">{{ __('account.seller_contact.slot') }}</label>
                        <select id="slot" name="slot" @class(['input h-12', 'input-error' => $errors->has('slot')])>
                            <option value="">—</option>
                            @foreach (ContactRequest::SLOTS as $s)
                                <option value="{{ $s }}" @selected(old('slot') === $s)>{{ __('account.seller_contact.slots.'.$s) }}</option>
                            @endforeach
                        </select>
                        @error('slot')<p class="error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <x-form.textarea name="message" :label="__('account.seller_contact.message')" maxlength="1000" rows="3" :help="__('account.seller_contact.message_help')" />
                <button type="submit" class="btn-primary h-12 w-full justify-center text-base sm:w-auto sm:px-8">{{ __('site.contact.send') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</button>
            </form>
            <p class="mt-4 flex gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5 shrink-0']) {{ __('account.seller_contact.safety') }}</p>
        </section>
    </div>

    <p class="mt-6"><a href="{{ route('shop.show', $product['slug']) }}" class="text-sm font-medium text-emerald-700 hover:underline">← {{ __('account.seller_contact.back') }}</a></p>
</x-layouts.shop>
