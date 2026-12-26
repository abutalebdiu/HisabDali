{{--
    M57.04 One sale of a poultry farm: eggs, birds, litter, empty bags or
    something else. Works without javascript; the small script only shows what
    it comes to. Needs $what, $of, $party, $priceBy, $units, $sizes, $flocks,
    $wait, $hand, $since, $today, $parties, $mayParty, $payments, $payment,
    $formKey. Added by hand (batch 35).
--}}
@php
    use App\Modules\PoultryEggs\Support\EggSettings; use App\Modules\PoultryEggs\Support\EggWords; use App\Modules\PoultrySales\Support\FarmSales; use App\Support\Display; use Carbon\CarbonImmutable;
    $eggs = $what === 'eggs'; $birds = $what === 'birds'; $day = fn (string $d) => Display::date(CarbonImmutable::parse($d));
    $unitNames = $eggs ? array_map(fn (string $u) => __('poultry_sales.egg_units.'.$u), array_combine($units, $units)) : array_map(fn (string $u) => __('livestock_books.units.'.$u), array_combine($units, $units));
    $priceNames = array_map(fn (string $u) => __('poultry_sales.price_units.'.$u), array_combine($priceBy, $priceBy));
    $waits = $wait !== [] || $errors->has('wait_ok') || $errors->has('wait_reason') || old('wait_ok');
    $extra = $errors->hasAny(['commission', 'transport', 'shared_from', 'cut', 'cut_kg', 'cut_note']) || old('commission') || old('transport') || old('shared_from') || old('cut') || old('cut_kg');
@endphp
<x-layouts.panel :title="__('poultry_sales.new.'.$what)">
    <a href="{{ route('panel.poultry_sales.index') }}" class="btn-link !px-0">← {{ __('poultry_sales.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('poultry_sales.new.'.$what) }}</h1>
    <nav class="my-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('poultry_sales.fields.what') }}">@foreach (FarmSales::WHATS as $w)<a href="{{ route('panel.poultry_sales.create', array_filter(['what' => $w, 'party' => $party])) }}" @if ($w === $what) aria-current="true" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $w === $what, 'border-gray-200 bg-white text-gray-600' => $w !== $what])>{{ __('poultry_sales.whats.'.$w) }}</a>@endforeach</nav>
    @if ($birds && $flocks === [])<p class="card max-w-3xl text-gray-600">{{ __('poultry_sales.no_flocks') }}</p>
    @else
    @if ($wait !== [])<div class="card mb-4 max-w-3xl border-red-300 text-sm text-red-800" role="alert">{{ __('poultry_sales.wait', ['who' => implode('; ', array_map(fn ($w) => __('poultry_sales.wait_one', ['name' => $w['name'], 'day' => $day($w['until'])]), $wait))]) }}</div>@endif
    <form method="POST" action="{{ route('panel.poultry_sales.store') }}" class="max-w-3xl space-y-4" novalidate data-sale data-what="{{ $what }}" data-sizes="{{ json_encode($sizes) }}">
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="what" value="{{ $what }}">@error('form_key')<p class="error" role="alert">{{ $message }}</p>@enderror
        <section class="card space-y-3" aria-label="{{ __('poultry_sales.parts.what') }}">
            @if ($eggs)<p class="text-sm">{{ __('poultry_sales.hand', ['n' => EggWords::both(max(0, (int) $hand))]) }}</p>@endif
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.date name="done_on" :label="__('poultry_sales.fields.done_on')" :value="$today" :max="$today" required />
                @if ($flocks !== [])
                    <div><label for="of" class="label">{{ __('poultry_sales.fields.of') }}</label>
                        <select id="of" name="of" class="input">@if (! $birds)<option value="">{{ __($eggs ? 'poultry_sales.all_flocks' : 'poultry_sales.no_flock') }}</option>@elseif (count($flocks) > 1)<option value="">{{ __('ui.select_one') }}</option>@endif @foreach ($flocks as $id => $name)<option value="{{ $id }}" @selected((string) $of === (string) $id)>{{ $name }}</option>@endforeach</select>
                        @if ($eggs && count($flocks) > 1)<p class="help">{{ __('poultry_sales.help.all_flocks') }}</p>@endif @error('of')<p class="error">{{ $message }}</p>@enderror</div>
                @endif
            </div>
            @if ($birds)
                <div class="grid grid-cols-2 gap-3"><x-form.number name="heads" :label="__('poultry_sales.fields.heads')" :decimals="0" class="text-lg" required /><x-form.number name="kg" :label="__('poultry_sales.fields.kg')" class="text-lg" /></div>
                <p class="help">{{ __('poultry_sales.help.kg') }} {{ __('poultry_sales.help.cull') }}</p>
            @else
                @if ($what === 'other')<x-form.text name="name" :label="__('poultry_sales.fields.name')" maxlength="80" required />@endif
                <div @class(['grid gap-3', 'grid-cols-3' => $eggs, 'grid-cols-2' => ! $eggs])>
                    <x-form.number name="count" :label="__('poultry_sales.fields.count')" class="text-lg" />
                    <div><label for="count_unit" class="label">{{ __('poultry_sales.fields.count_unit') }}</label><select id="count_unit" name="count_unit" class="input">@foreach ($unitNames as $u => $name)<option value="{{ $u }}" @selected(old('count_unit', $units[0]) === $u)>{{ $name }}</option>@endforeach</select>@error('count_unit')<p class="error">{{ $message }}</p>@enderror</div>
                    @if ($eggs)<x-form.number name="loose" :label="__('poultry_sales.fields.loose')" :decimals="0" class="text-lg" />@endif
                </div>
                @if ($eggs)<p class="help">{{ __('poultry_sales.help.eggs', ['n' => Display::number(EggSettings::tray())]) }}</p>@endif
            @endif
            @if ($errors->has('more_ok') || old('more_ok'))<div class="rounded-lg border border-amber-300 p-3 text-sm"><p class="error" role="alert">{{ $errors->first('more_ok') }}</p><label class="mt-2 flex items-start gap-2"><input type="checkbox" name="more_ok" value="1" class="mt-0.5 h-5 w-5" @checked(old('more_ok'))> {{ __('poultry_sales.fields.more_ok') }}</label></div>@endif
        </section>

        <section class="card space-y-3" aria-label="{{ __('poultry_sales.parts.price') }}">
            <div class="grid grid-cols-2 gap-3">
                <x-form.number name="rate" :label="__('poultry_sales.fields.rate')" class="text-lg" required />
                <div><label for="price_by" class="label">{{ __('poultry_sales.fields.price_by') }}</label><select id="price_by" name="price_by" class="input">@foreach ($priceNames as $u => $name)<option value="{{ $u }}" @selected(old('price_by', $priceBy[0]) === $u)>{{ $name }}</option>@endforeach</select>@error('price_by')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
            <p class="hidden font-semibold" data-total data-word="{{ __('poultry_sales.total') }}" data-one="{{ __('poultry_sales.one_egg') }}" aria-live="polite"></p>
        </section>

        @if ($waits)
            <fieldset class="card space-y-3 border-red-300"><legend class="float-left mb-1 w-full font-semibold">{{ __('poultry_sales.parts.wait') }}</legend>
                <label class="clear-both flex items-start gap-2 text-sm"><input type="checkbox" name="wait_ok" value="1" class="mt-0.5 h-5 w-5" @checked(old('wait_ok'))> {{ __('poultry_sales.fields.wait_ok') }}</label>@error('wait_ok')<p class="error" role="alert">{{ $message }}</p>@enderror
                <x-form.text name="wait_reason" :label="__('poultry_sales.fields.wait_reason')" maxlength="200" /></fieldset>
        @endif

        <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ __('poultry_sales.parts.pay') }}</legend>
            <div class="clear-both flex flex-wrap gap-2 text-sm">@foreach (['now', 'part', 'due'] as $pay)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="pay" value="{{ $pay }}" class="h-5 w-5" @checked(old('pay', 'now') === $pay)> {{ __('poultry_sales.pays.'.$pay) }}</label>@endforeach</div>
            @error('pay')<p class="error">{{ $message }}</p>@enderror
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.number name="paid" :label="__('poultry_sales.fields.paid')" />
                <x-form.select name="payment_account_id" :label="__('poultry_sales.fields.payment_account_id')" :options="$payments" :value="$payment" />
                <x-form.select name="party_id" :label="__('poultry_sales.fields.party_id')" :options="$parties" :value="$party" :help="__('poultry_sales.help.party')" />
                @if ($mayParty)<x-form.text name="party_name" :label="__('poultry_sales.fields.party_name')" maxlength="100" />@endif
            </div>
        </fieldset>
        <details class="card" @if ($extra) open @endif><summary class="cursor-pointer font-semibold">{{ __('poultry_sales.parts.extra') }}</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @if ($birds)<x-form.number name="cut_kg" :label="__('poultry_sales.fields.cut_kg')" :help="__('poultry_sales.help.cut')" />@endif
                <x-form.number name="cut" :label="__('poultry_sales.fields.cut')" />
                <x-form.text name="cut_note" :label="__('poultry_sales.fields.cut_note')" maxlength="120" />
                <x-form.number name="commission" :label="__('poultry_sales.fields.commission')" :help="__('poultry_sales.help.commission')" />
                <x-form.number name="transport" :label="__('poultry_sales.fields.transport')" :help="__('poultry_sales.help.transport')" />
                @if ($eggs && count($flocks) > 1)<x-form.date name="shared_from" :label="__('poultry_sales.fields.shared_from')" :max="$today" :help="__('poultry_sales.help.since', ['day' => $day($since)])" />@endif
            </div>
        </details>
        <section class="card"><x-form.text name="note" :label="__('poultry_sales.fields.note')" maxlength="300" /></section>
        <button type="submit" class="btn-primary w-full justify-center text-lg sm:w-auto">{{ __('poultry_sales.save') }}</button>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-sale]'), out = form?.querySelector('[data-total]');
            if (!out) return;
            const what = form.dataset.what, sizes = JSON.parse(form.dataset.sizes), v = (k) => form.elements[k]?.value ?? '';
            const n = (k) => parseFloat(v(k).replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
            const taka = (x) => '৳' + x.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
            const show = () => {
                const by = v('price_by'), rate = n('rate'), pieces = Math.floor(n('count') * (sizes[v('count_unit')] || 1)) + n('loose');
                const sum = (by === 'all' ? rate : what === 'eggs' ? pieces * rate / (sizes[by] || 1) : what === 'birds' ? (by === 'kg' ? n('kg') - n('cut_kg') : n('heads')) * rate : n('count') * rate) - n('cut');
                out.classList.toggle('hidden', !(sum > 0));
                out.textContent = out.dataset.word + ': ' + taka(sum) + (what === 'eggs' && pieces > 0 ? ' · ' + out.dataset.one + ' ' + taka(sum / pieces) : '');
            };
            form.addEventListener('input', show); show();
        })();
    </script>
    @endif
</x-layouts.panel>
