{{--
    PG-P33 বুকিং / Book a service (M81.04, M81.05): what and how many, where, when,
    which provider (the buyer picks, with each provider's own price), name,
    mobile and how to pay after the work. The price shown here is locked; the
    provider confirms within 30 minutes or the buyer picks someone else and
    cancelling is free. Field rules: App\Http\Requests\Site\BookingRequest
    and SRS Part 8 §8.4. The providers are samples; the request itself is real
    and reaches HisabDali's admins (App\Modules\SiteMessages, batch 20).
--}}
@php
    use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SampleServices as S; use App\Http\Requests\Site\BookingRequest as R;
    $chosen = old('provider', $chosen ?? ($providers[0]['slug'] ?? null));
    $option = old('option', $service['options'][0]['key']);
    $step = fn ($n, $title) => '<span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white">'.Display::number($n).'</span><span>'.e($title).'</span>';
@endphp

<x-layouts.market :title="__('market.book.title')" active="services">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <a href="{{ route('services.show', $service['slug']) }}" class="hover:text-teal-700">{{ C::t($service['name']) }}</a></nav>
        <h1 class="mt-2 flex items-center gap-2 text-2xl font-bold text-gray-900 sm:text-3xl"><span aria-hidden="true">{{ $service['icon'] }}</span> {{ __('market.book.heading', ['service' => C::t($service['name'])]) }}</h1>

        <p class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('site_messages.book_note') }}</p>
        @if ($errors->any())
            <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $errors->first('ask') ?: __('market.post.fix_errors') }}</p>
        @endif

        <form method="POST" action="{{ route('services.book.store', $service['slug']) }}" class="mt-5 space-y-5" novalidate>
            @csrf
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(1, __('market.book.step_what')) !!}</h2>
                <fieldset class="mt-4">
                    <legend class="label">{{ __('market.book.fields.option') }} <span class="text-red-600">*</span></legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($service['options'] as $o)
                            <label @class(['flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-sm', 'border-teal-600 bg-teal-50' => $option === $o['key'], 'border-gray-300' => $option !== $o['key']])>
                                <input type="radio" name="option" value="{{ $o['key'] }}" @checked($option === $o['key']) class="h-4 w-4 accent-teal-600"> <span class="font-medium text-gray-900">{{ C::t($o) }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('option')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
                <div class="mt-4 max-w-xs">
                    <x-form.number name="quantity" :decimals="0" :label="__('market.book.fields.quantity')" required :value="old('quantity', '১')" :help="__('market.book.help.quantity')" />
                </div>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(2, __('market.book.step_where')) !!}</h2>
                @if ($addresses !== [])
                    @include('site.partials.saved-addresses', ['districtId' => 'district', 'upazilaId' => 'area', 'lineId' => 'address', 'current' => ['district' => old('district', $district), 'upazila' => $upazila]])
                @endif
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="district" class="label">{{ __('market.book.fields.district') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.location-select', ['id' => 'district', 'selected' => old('district', $district), 'required' => true, 'placeholder' => __('market.post.choose'), 'class' => 'input h-12'.($errors->has('district') ? ' input-error' : '')])
                        @error('district')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="area" class="label">{{ __('location.upazila') }} <span class="text-red-600">*</span></label>
                        @include('site.partials.upazila-select', ['id' => 'area', 'name' => 'area', 'districtId' => 'district', 'required' => true, 'selected' => $upazila, 'class' => 'input h-12'.($errors->has('area') ? ' input-error' : '')])
                        @error('area')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <x-form.textarea name="address" :label="__('market.book.fields.address')" :value="$line" required minlength="10" maxlength="300" rows="2" :help="__('market.book.help.address')" />
                </div>
                <p class="mt-3 flex items-start gap-2 text-xs text-gray-600">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-4 w-4 shrink-0 text-emerald-700'])<span>{{ __('location.privacy_order') }}</span></p>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(3, __('market.book.step_when')) !!}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-form.text type="date" name="date" :label="__('market.book.fields.date')" required :help="__('market.book.help.date', ['days' => Display::number(R::DAYS_AHEAD)])" />
                    <div>
                        <label for="slot" class="label">{{ __('market.book.fields.slot') }} <span class="text-red-600">*</span></label>
                        <select id="slot" name="slot" required @class(['input h-12', 'input-error' => $errors->has('slot')])>
                            @foreach (S::SLOTS as $s)<option value="{{ $s }}" @selected(old('slot', '11-13') === $s)>{{ __('market.slots.'.$s) }}</option>@endforeach
                        </select>
                        @error('slot')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <x-form.textarea name="problem" :label="__('market.book.fields.problem')" maxlength="500" rows="2" :help="__('market.book.help.problem')" />
                </div>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(4, __('market.book.step_provider')) !!}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('market.book.provider_note') }}</p>
                @if ($providers === [])
                    <p class="mt-3 rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-600">{{ __('market.services.no_providers') }}</p>
                @else
                    <fieldset class="mt-3 space-y-2">
                        <legend class="sr-only">{{ __('market.book.fields.provider') }}</legend>
                        @foreach ($providers as $p)
                            <label @class(['flex cursor-pointer items-start gap-3 rounded-xl border p-3', 'border-teal-600 bg-teal-50' => $chosen === $p['slug'], 'border-gray-200' => $chosen !== $p['slug']])>
                                <input type="radio" name="provider" value="{{ $p['slug'] }}" @checked($chosen === $p['slug']) class="mt-1 h-4 w-4 accent-teal-600">
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-baseline justify-between gap-2"><span class="font-semibold text-gray-900">{{ $p['icon'] }} {{ C::t($p['name']) }}</span><span class="font-bold text-teal-700">{{ S::priceLabel($service, $p, $service['price_type'] === 'visit_quote' ? null : $option) }}</span></span>
                                    <span class="mt-1 block">@include('site.partials.provider-badges', ['provider' => $p])</span>
                                    <span class="mt-1 block text-xs text-gray-500">{{ __('market.services.next_slot', ['slot' => __('market.slots.'.$p['next_slot'])]) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                @endif
                @error('provider')<p class="error">{{ $message }}</p>@enderror
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="flex items-center gap-2 font-semibold text-gray-900">{!! $step(5, __('market.book.step_you')) !!}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-form.text name="name" :label="__('market.book.fields.name')" required maxlength="100" :value="auth()->user()?->name" />
                    <x-form.mobile name="mobile" :label="__('market.book.fields.mobile')" required :value="auth()->user()?->localMobile()" />
                </div>
                <fieldset class="mt-4">
                    <legend class="label">{{ __('market.book.fields.payment') }}</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        @foreach (R::PAYMENTS as $pay)
                            <label @class(['flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-sm', 'border-teal-600 bg-teal-50' => old('payment', 'cash') === $pay, 'border-gray-300' => old('payment', 'cash') !== $pay])>
                                <input type="radio" name="payment" value="{{ $pay }}" @checked(old('payment', 'cash') === $pay) class="h-4 w-4 accent-teal-600"> <span class="font-medium text-gray-900">{{ __('market.book.payments.'.$pay) }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="help">{{ __('market.book.help.payment') }}</p>
                </fieldset>
            </section>

            <div class="rounded-2xl border border-teal-200 bg-teal-50 p-5">
                <ul class="space-y-1.5 text-sm text-teal-900">
                    @foreach (__('market.book.promises') as $line)
                        <li class="flex gap-2"><span>✔</span> {{ str_replace([':minutes', ':days'], [Display::number(S::CONFIRM_MINUTES), Display::number($service['warranty'])], $line) }}</li>
                    @endforeach
                </ul>
                <button type="submit" class="mt-4 inline-flex h-12 w-full items-center justify-center gap-2 whitespace-nowrap rounded-xl bg-teal-600 px-10 text-base font-semibold text-white hover:bg-teal-700 sm:w-auto">{{ __('market.book.submit') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</button>
            </div>
        </form>
    </div>
</x-layouts.market>
