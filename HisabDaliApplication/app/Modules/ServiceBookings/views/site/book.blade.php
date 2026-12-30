{{--
    M81.04, M81.05 "বুক করুন" (/services/{slug}/book, PG-P33). Two forms, so that
    everything works without javascript: the first (GET) asks the page again for
    who is free, the second books with exactly what the page shows. Needs what
    Support\BookingForm::of() gives, and $taking (new bookings are taken).
    Added by hand (batch 22).
--}}
@php
    use App\Modules\ServiceBookings\Models\ServiceBooking; use App\Modules\ServiceBookings\Support\Bookings; use App\Modules\ServiceBookings\Support\BookingWords as W;
    use App\Modules\ServiceCatalog\Support\Catalog; use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceCatalog\Support\Slots;
    use App\Modules\ServiceProviders\Support\Availability; use App\Support\Display; use App\Support\Site\SampleCatalog as C;
    $box = 'rounded-2xl border border-gray-200 bg-white p-5 shadow-sm';
    $head = 'flex items-center gap-2 font-semibold text-gray-900';
    $dot = 'grid h-7 w-7 shrink-0 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white';
    $button = 'inline-flex h-12 items-center justify-center gap-2 rounded-xl px-6 text-base font-semibold';
    $self = route('services.book', $item->slug);
    $when = W::when($day, $slot);
    $place = W::place($district, (string) $upazila);
    $most_photos = (int) ServiceSettings::get('photos_max');
    $was = fn (string $key, ?string $else = null) => old($key, $kept[$key] ?? $else);
    $picked = old('provider', $wanted?->slug);
    $warranty = Catalog::warranty($item);
@endphp
<x-layouts.market :title="__('service_booking.title')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500" aria-label="{{ __('market.breadcrumb') }}"><a href="{{ route('services.index') }}" class="hover:text-teal-700">{{ __('market.tabs.services') }}</a> › <a href="{{ route('services.show', $item->slug) }}" class="hover:text-teal-700">{{ $item->label() }}</a></nav>
        <h1 class="mt-2 text-2xl font-bold text-gray-900 sm:text-3xl">@if ($item->icon)<span aria-hidden="true">{{ $item->icon }}</span> @endif{{ __('service_booking.heading', ['service' => $item->label()]) }}</h1>

        @if (! $taking)<p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ __('service_booking.form.closed') }}</p>@endif
        @include('service_changes::partials.owed')
        @if ($kept !== [] && ! $errors->any() && $user !== null)<p class="mt-4 rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900" role="status">{{ __('service_booking.form.kept') }}</p>@endif
        @if ($errors->any())
            <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                <p class="font-medium">{{ __('service_booking.form.fix') }}</p>
                <ul class="mt-1 list-disc pl-5">@foreach (array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="GET" action="{{ $self }}" class="mt-5 space-y-5" data-look novalidate>
            @if ($wanted)<input type="hidden" name="provider" value="{{ $wanted->slug }}">@endif
            <section class="{{ $box }}">
                <h2 class="{{ $head }}"><span class="{{ $dot }}">{{ Display::number(1) }}</span> {{ __('service_booking.form.what') }}</h2>
                @if ($item->options->isNotEmpty())
                    <fieldset class="mt-4">
                        <legend class="label">{{ __('service_booking.fields.option') }}</legend>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($item->options as $o)
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2.5 text-sm has-checked:border-teal-600 has-checked:bg-teal-50">
                                    <input type="radio" name="option" value="{{ $o->getKey() }}" @checked($o->is($option)) class="h-4 w-4 accent-teal-600"> <span class="font-medium text-gray-900">{{ $o->label() }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                <div class="mt-4 max-w-xs">
                    <label for="quantity" class="label">{{ __('service_booking.fields.'.($item->price_type === 'hourly' ? 'hours' : 'quantity')) }}</label>
                    <input type="text" id="quantity" name="quantity" value="{{ Display::number($quantity) }}" inputmode="numeric" autocomplete="off" maxlength="3" class="input">
                    <p class="help">{{ __('service_booking.form.quantity_help', ['max' => Display::number($most)]) }}</p>
                </div>
            </section>

            <section class="{{ $box }}">
                <h2 class="{{ $head }}"><span class="{{ $dot }}">{{ Display::number(2) }}</span> {{ __('service_booking.form.where') }}</h2>
                {{-- M81.16 (batch 48): for myself or for an office. --}}
                @include('service_offices::partials.book_for')
                @if ($office === null)
                @if ($addresses !== [])
                    <p class="mt-3 text-sm text-gray-600">{{ __('service_booking.form.saved') }}</p>
                    <p class="mt-2 flex flex-wrap gap-2">
                        @foreach ($addresses as $a)
                            <a href="{{ $self.'?'.http_build_query(['saved' => $a['id']] + array_diff_key($choices, ['district' => 1, 'upazila' => 1])) }}" @class(['inline-flex min-h-10 items-center rounded-full border px-4 py-1.5 text-sm', 'border-teal-600 bg-teal-50 font-semibold text-teal-900' => $saved === $a['id'], 'border-gray-300 text-gray-700 hover:border-teal-400' => $saved !== $a['id']]) @if ($saved === $a['id']) aria-current="true" @endif>{{ C::t($a['label']) }}: {{ W::place($a['district'], $a['upazila']) }}</a>
                        @endforeach
                    </p>
                @endif
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="district" class="label">{{ __('service_booking.fields.district') }}</label>
                        @include('site.partials.location-select', ['id' => 'district', 'selected' => $district, 'required' => true, 'placeholder' => __('market.post.choose'), 'class' => 'input h-12'])
                    </div>
                    <div>
                        <label for="upazila" class="label">{{ __('service_booking.fields.upazila') }}</label>
                        @include('site.partials.upazila-select', ['id' => 'upazila', 'districtId' => 'district', 'required' => true, 'selected' => $upazila, 'class' => 'input h-12'])
                    </div>
                </div>
                @endif
            </section>

            <section class="{{ $box }}">
                <h2 class="{{ $head }}"><span class="{{ $dot }}">{{ Display::number(3) }}</span> {{ __('service_booking.form.when') }}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="day" class="label">{{ __('service_booking.fields.day') }}</label>
                        <input type="date" id="day" name="day" value="{{ $day }}" min="{{ Availability::firstDay() }}" max="{{ Availability::lastDay() }}" class="input h-12">
                        <p class="help">{{ __('service_booking.form.day_help', ['days' => Display::number((int) ServiceSettings::get('days_ahead'))]) }}</p>
                    </div>
                    <div>
                        <label for="slot" class="label">{{ __('service_booking.fields.slot') }}</label>
                        <select id="slot" name="slot" class="input h-12">@foreach ($slots as $s)<option value="{{ $s }}" @selected($s === $slot)>{{ Slots::label($s) }}</option>@endforeach</select>
                    </div>
                    <div>
                        <label for="sort" class="label">{{ __('service_booking.fields.sort') }}</label>
                        <select id="sort" name="sort" class="input h-12">@foreach (__('service_booking.sorts') as $key => $words)<option value="{{ $key }}" @selected($key === $sort)>{{ $words }}</option>@endforeach</select>
                    </div>
                </div>
                <button type="submit" class="{{ $button }} mt-4 w-full border border-teal-600 text-teal-700 hover:bg-teal-50 sm:w-auto">{{ __('service_booking.form.look') }}</button>
                <p class="help">{{ __('service_booking.form.look_help') }}</p>
            </section>
        </form>

        <section class="{{ $box }} mt-5" id="who">
            <h2 class="{{ $head }}"><span class="{{ $dot }}">{{ Display::number(4) }}</span> {{ __('service_booking.form.who') }}</h2>
            @if (! $open)
                <p class="mt-3 rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-700">{{ __('service_booking.form.shut') }} <a href="{{ route('services.show', $item->slug) }}" class="font-medium text-teal-700 hover:underline">{{ __('service_booking.form.shut_ask') }}</a></p>
            @elseif ($upazila === null)
                <p class="mt-3 rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-700">{{ __('service_booking.form.upazila_first') }}</p>
            @else
                @if ($wanted && ! $chosen)
                    <p class="mt-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('service_booking.form.'.($busy ? 'busy' : 'not_here'), ['provider' => $wanted->name]) }}
                        @if ($busy?->next){{ __('service_booking.form.busy_next', ['when' => W::when($busy->next['day'], $busy->next['slot'])]) }} <a href="{{ $self.'?'.http_build_query(['day' => $busy->next['day'], 'slot' => $busy->next['slot']] + $choices) }}#who" class="font-semibold text-teal-700 hover:underline">{{ __('service_booking.form.see_time') }}</a>@endif</p>
                @endif
                @if ($cards->isNotEmpty())
                    <p class="mt-1 text-sm text-gray-600">{{ __('service_booking.form.who_note', ['when' => $when, 'place' => $place]) }}</p>
                @elseif ($others->isNotEmpty())
                    <p class="mt-3 rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-700">{{ __('service_booking.form.who_none', ['when' => $when]) }}</p>
                    <h3 class="mt-4 text-sm font-semibold text-gray-900">{{ __('service_booking.form.who_others') }}</h3>
                    <div class="mt-2 space-y-3">
                        @foreach ($others as $card)
                            @php $link = '<a href="'.e($self.'?'.http_build_query(['day' => $card->next['day'], 'slot' => $card->next['slot'], 'provider' => $card->provider->slug] + $choices)).'#who" class="inline-flex h-10 items-center justify-center rounded-xl border border-teal-600 px-4 text-sm font-semibold text-teal-700 hover:bg-teal-50">'.e(__('service_booking.form.see_time')).'</a>'; @endphp
                            @include('service_providers::partials.card', ['card' => $card, 'button' => $link, 'choice' => null])
                        @endforeach
                    </div>
                @else
                    <p class="mt-3 rounded-xl border border-dashed border-gray-300 p-5 text-center text-sm text-gray-700">{{ __('service_booking.form.who_nobody') }} <a href="{{ route('services.show', $item->slug) }}" class="font-medium text-teal-700 hover:underline">{{ __('service_booking.form.shut_ask') }}</a></p>
                @endif
            @endif

            @if ($cards->isNotEmpty())
                <form method="POST" action="{{ route('services.book.store', $item->slug) }}" enctype="multipart/form-data" class="mt-4" id="book" novalidate>
                    @csrf
                    <input type="hidden" name="form_key" value="{{ old('form_key', (string) Illuminate\Support\Str::uuid()) }}">
                    <input type="hidden" name="option" value="{{ $option?->getKey() }}">
                    @foreach (['quantity' => $quantity, 'district' => $district, 'upazila' => $upazila, 'day' => $day, 'slot' => $slot] as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                    <fieldset class="space-y-3">
                        <legend class="sr-only">{{ __('service_booking.fields.provider') }}</legend>
                        @foreach ($cards as $card)
                            <input type="hidden" name="seen[{{ $card->provider->slug }}]" value="{{ Bookings::seen(['unit_paisa' => $card->unit, 'visit_paisa' => $card->visit, 'estimate_paisa' => $card->estimate]).\App\Modules\ServiceMembers\Support\MemberView::mark($card->provider) }}">
                            @include('service_providers::partials.card', ['card' => $card, 'button' => null, 'choice' => ['name' => 'provider', 'checked' => $picked === $card->provider->slug]])
                        @endforeach
                    </fieldset>
                    @error('provider')<p class="error">{{ $message }}</p>@enderror

                    <h2 class="{{ $head }} mt-8 border-t border-gray-200 pt-5"><span class="{{ $dot }}">{{ Display::number(5) }}</span> {{ __('service_booking.form.you') }}</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        @if ($office !== null)
                            @include('service_offices::partials.book_door')
                        @else
                        <x-form.textarea name="address" :label="__('service_booking.fields.address').' ('.$place.')'" :value="$kept['address'] ?? $line" required minlength="10" maxlength="300" rows="2" autocomplete="street-address" :help="__('service_booking.form.address_help')" />
                        @if ($user && ! $saved)<label class="-mt-2 flex items-center gap-2 text-sm text-gray-700 sm:col-span-2"><input type="checkbox" name="remember" value="1" @checked(old('remember')) class="h-4 w-4 accent-teal-600"> {{ __('service_booking.form.remember') }}</label>@endif
                        @endif
                        <x-form.textarea name="problem" :label="__('service_booking.fields.problem')" :value="$kept['problem'] ?? null" maxlength="500" rows="3" :help="__('service_booking.form.problem_help')" />
                        @if ($most_photos > 0)
                            <div class="sm:col-span-2">
                                @if ($user)
                                    <label for="photos" class="label">{{ __('service_booking.fields.photos') }}</label>
                                    <input type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="input h-auto py-2">
                                    <p class="help">{{ __('service_booking.form.photos_help', ['max' => Display::number($most_photos)]) }}</p>
                                    @foreach (['photos', 'photos.*'] as $key)@error($key)<p class="error">{{ $message }}</p>@enderror @endforeach
                                @else
                                    <p class="help">{{ __('service_booking.form.photos_later') }}</p>
                                @endif
                            </div>
                        @endif
                        @if ($office === null)
                        <x-form.text name="name" :label="__('service_booking.fields.name')" :value="$kept['name'] ?? $user?->name" required maxlength="100" autocomplete="name" :help="__('service_booking.form.name_help')" />
                        <x-form.mobile name="mobile" :label="__('service_booking.fields.mobile')" :value="$kept['mobile'] ?? $user?->localMobile()" required />
                        @endif
                    </div>
                    <fieldset class="mt-4">
                        <legend class="label">{{ __('service_booking.fields.payment') }}</legend>
                        <div class="grid gap-2 sm:grid-cols-3">
                            @foreach (ServiceBooking::PAYMENTS as $pay)
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2.5 text-sm has-checked:border-teal-600 has-checked:bg-teal-50"><input type="radio" name="payment" value="{{ $pay }}" @checked($was('payment', 'cash') === $pay) class="h-4 w-4 accent-teal-600"> <span class="font-medium text-gray-900">{{ __('service_booking.payments.'.$pay) }}</span></label>
                            @endforeach
                        </div>
                        <p class="help">{{ __('service_booking.form.payment_help') }}</p>
                    </fieldset>

                    <div class="mt-6 rounded-2xl border border-teal-200 bg-teal-50 p-5 text-sm text-teal-900">
                        <h2 class="font-semibold">{{ __('service_booking.form.summary') }}</h2>
                        <p class="mt-1">{{ $item->label() }}@if ($option), {{ $option->label() }}@endif × {{ Display::number($quantity) }}<br>{{ $when }}<br>{{ $place }}</p>
                        <ul class="mt-3 list-disc space-y-1 pl-5">
                            @if ($item->isQuoted())<li>{{ __('service_booking.form.quoted') }}</li>@endif
                            @foreach (__('service_booking.form.promises') as $line)<li>{{ str_replace(':minutes', Display::number((int) ServiceSettings::get('confirm_minutes')), $line) }}</li>@endforeach
                            <li>{{ \App\Modules\ServiceChanges\Support\Cancels::promise() }}</li>
                            @if (($fee = \App\Modules\ServiceMembers\Support\MemberView::fee(\App\Modules\ServiceChanges\Support\PolicyWords::buyerFee())) !== null)<li>{{ $fee }}</li>@endif
                            @include('service_members::partials.form')
                            @if ($warranty > 0)<li>{{ __('service_booking.form.warranty', ['days' => Display::number($warranty)]) }}</li>@endif
                        </ul>
                        @if (! $user)<p class="mt-3 font-medium">{{ __('service_booking.form.guest') }}</p>@endif
                        <p class="mt-3 hidden font-semibold text-red-700" data-changed role="alert">{{ __('service_booking.form.changed') }}</p>
                        <button type="submit" @disabled(! $taking) class="{{ $button }} mt-4 w-full bg-teal-600 text-white hover:bg-teal-700 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto">{{ __('service_booking.form.book') }}</button>
                    </div>
                </form>
            @endif
        </section>
    </div>
    {{-- With javascript: what stands below no longer fits once something above was changed; and what was typed below comes back after a new look. --}}
    <script>
        (() => {
            const look = document.querySelector('form[data-look]'), book = document.getElementById('book'), key = 'hd.book', all = ['address', 'problem', 'name', 'mobile'];
            if (!book) return;
            const names = all.filter((n) => book.elements[n]);
            look.addEventListener('change', () => {
                book.querySelector('[data-changed]').classList.remove('hidden');
                book.querySelector('button[type=submit]').disabled = true;
            });
            try {
                const kept = JSON.parse(sessionStorage.getItem(key) || 'null');
                sessionStorage.removeItem(key);
                if (kept && kept.at === location.pathname) names.forEach((n) => { if (kept[n]) book.elements[n].value = kept[n]; });
                look.addEventListener('submit', () => sessionStorage.setItem(key, JSON.stringify(Object.fromEntries([['at', location.pathname], ...names.map((n) => [n, book.elements[n].value])]))));
            } catch (e) { /* no storage: nothing is kept */ }
        })();
    </script>
</x-layouts.market>
