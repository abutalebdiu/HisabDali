{{-- M44.03 A new booking (/panel/travel_bookings/create): the group, then customer, people and money on one page. Needs what BookingController::create gives. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $seat = $group ? $seats[(string) $group->getKey()] : null; @endphp
<x-layouts.panel :title="__('travel_bookings.new')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('travel_bookings.new') }}</h1>
    @if ($groups->isEmpty())
        <p class="card max-w-3xl text-gray-600">{{ __('travel_bookings.no_group') }}</p>
    @elseif ($group === null)
        <h2 class="mb-2 font-semibold">{{ __('travel_bookings.pick_group') }}</h2>
        <ul class="grid max-w-4xl gap-3 sm:grid-cols-2">
            @foreach ($groups as $one)
                @php $s = $seats[(string) $one->getKey()]; @endphp
                <li><a href="{{ route('panel.travel_bookings.create', array_filter(['group' => $one->getKey(), 'party' => $party?->getKey()])) }}" class="card block hover:border-emerald-500">
                    <span class="block font-medium">{{ $one->label() }}</span><span class="block text-sm text-gray-600">{{ $one->package?->name }}</span>
                    <span @class(['block text-sm', 'text-rose-700' => $s['left'] === 0])>{{ __('travel_bookings.seats', ['seats' => Display::number($s['seats']), 'taken' => Display::number($s['taken']), 'left' => Display::number($s['left'])]) }}@if ($s['waiting'] > 0) · {{ __('travel_bookings.waiting_n', ['n' => Display::number($s['waiting'])]) }}@endif</span>
                </a></li>
            @endforeach
        </ul>
    @else
        <section class="card mb-4 max-w-3xl">
            <p class="font-semibold">{{ $group->label() }}</p>
            <p class="text-sm text-gray-600">{{ $group->daysText() }}</p>
            <p @class(['text-sm', 'text-rose-700' => $seat['left'] === 0])>{{ __('travel_bookings.seats', ['seats' => Display::number($seat['seats']), 'taken' => Display::number($seat['taken']), 'left' => Display::number($seat['left'])]) }}@if ($seat['waiting'] > 0) · {{ __('travel_bookings.waiting_n', ['n' => Display::number($seat['waiting'])]) }}@endif</p>
            @if ($groups->count() > 1)<a href="{{ route('panel.travel_bookings.create', array_filter(['party' => $party?->getKey()])) }}" class="btn-link !px-0">{{ __('travel_bookings.other_group') }}</a>@endif
        </section>
        <form method="POST" action="{{ route('panel.travel_bookings.store') }}" class="max-w-3xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="key" value="{{ old('key', (string) Str::uuid()) }}"><input type="hidden" name="group_id" value="{{ $group->getKey() }}">
            @foreach (['group_id', 'key', 'booking', 'party_id', 'account'] as $field) @error($field)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach

            <section class="card" aria-labelledby="who-title">
                <h2 id="who-title" class="mb-2 font-semibold">{{ __('travel_bookings.parts.customer') }}</h2>
                @if ($party)
                    <input type="hidden" name="party_id" value="{{ $party->getKey() }}"><p>{{ $party->name }}</p>
                    <a href="{{ route('panel.travel_bookings.create', ['group' => $group->getKey()]) }}" class="btn-link !px-0">{{ __('travel_bookings.other_customer') }}</a>
                @else
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-form.mobile name="mobile" :label="__('travel_bookings.fields.mobile')" required />
                        <x-form.text name="name" :label="__('travel_bookings.fields.name')" maxlength="100" required />
                    </div>
                    @if ($errors->has('same_person') || old('same_person'))<x-form.checkbox name="same_person" :label="__('travel_bookings.fields.same_person')" />@endif
                @endif
            </section>

            <section class="card" aria-labelledby="people-title">
                <h2 id="people-title" class="font-semibold">{{ __('travel_bookings.parts.people') }}</h2>
                <p class="help">{{ __('travel_bookings.help.people') }}</p>
                <div class="mt-2 divide-y divide-gray-100">
                    @foreach ($group->prices->where('active', true) as $price)
                        <div class="flex items-center justify-between gap-3 py-2">
                            <label for="count_{{ $price->getKey() }}" class="min-w-0"><span class="block font-medium">{{ $price->label() }}</span><span class="block text-sm text-gray-600">{{ $price->priceText() }}</span></label>
                            <input type="text" inputmode="numeric" id="count_{{ $price->getKey() }}" name="counts[{{ $price->getKey() }}]" value="{{ old('counts.'.$price->getKey()) }}" class="input !w-20 text-center" placeholder="{{ Display::number(0) }}" data-price="{{ $price->price_paisa }}">
                        </div>
                        @error('counts.'.$price->getKey())<p class="error">{{ $message }}</p>@enderror
                    @endforeach
                </div>
                @error('counts')<p class="error" role="alert">{{ $message }}</p>@enderror
                <p class="mt-2 font-semibold" id="sum" data-locale="{{ app()->getLocale() === 'en' ? 'en-IN' : 'bn-BD' }}" hidden>{{ __('travel_bookings.sum_now') }} <span></span></p>
                @if ($errors->has('wait') || old('wait') || $seat['left'] === 0)<x-form.checkbox name="wait" :label="__('travel_bookings.fields.wait')" :help="__('travel_bookings.help.wait')" />@endif
                <div class="mt-3 max-w-xs"><x-form.number name="discount" :label="__('travel_bookings.fields.discount')" :help="$limit === null ? null : __('travel_bookings.help.limit', ['limit' => Display::number(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'))])" /></div>
            </section>

            <section class="card" aria-labelledby="plan-title">
                <h2 id="plan-title" class="mb-2 font-semibold">{{ __('travel_bookings.parts.plan') }}</h2>
                @include('travel_bookings::partials.plan', ['rows' => [], 'kind' => 'once'])
                <p class="help mt-2">{{ __('travel_bookings.help.before_day', ['date' => Display::date($group->departs_on)]) }}</p>
            </section>

            @if (Access::allows('service.travel.money.receive'))
                <section class="card" aria-labelledby="pay-title">
                    <h2 id="pay-title" class="font-semibold">{{ __('travel_bookings.parts.pay') }}</h2>
                    <p class="help">{{ __('travel_bookings.help.pay') }}</p>
                    <div class="mt-2 grid gap-3 sm:grid-cols-3">
                        <x-form.number name="pay_amount" :label="__('travel_bookings.fields.pay_amount')" />
                        <x-form.select name="pay_account" :label="__('travel_bookings.fields.pay_account')" :options="$accounts" :value="array_key_first($accounts)" />
                        <x-form.date name="pay_day" :label="__('travel_bookings.fields.pay_day')" :value="$today" />
                    </div>
                    @error('amount')<p class="error" role="alert">{{ $message }}</p>@enderror @error('day')<p class="error" role="alert">{{ $message }}</p>@enderror
                </section>
            @endif
            <section class="card"><x-form.textarea name="note" :label="__('travel_bookings.fields.note')" rows="2" maxlength="500" :help="__('travel_bookings.help.note')" /></section>
            @include('travel_reminders::partials.tick')
            <button type="submit" class="btn-primary">{{ __('travel_bookings.save') }}</button>
        </form>
        <script>
            (() => {
                const box = document.getElementById('sum'), counts = [...document.querySelectorAll('[data-price]')], bn = '০১২৩৪৫৬৭৮৯';
                const add = () => {
                    const n = counts.reduce((s, c) => s + (parseInt(c.value.replace(/[০-৯]/g, (d) => bn.indexOf(d)), 10) || 0) * Number(c.dataset.price), 0) / 100;
                    box.hidden = n === 0;
                    box.lastElementChild.textContent = '৳' + n.toLocaleString(box.dataset.locale);
                };
                counts.forEach((c) => c.addEventListener('input', add));
                add();
            })();
        </script>
    @endif
</x-layouts.panel>
