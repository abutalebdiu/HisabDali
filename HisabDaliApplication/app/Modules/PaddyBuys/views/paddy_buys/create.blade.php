{{-- M61.01 Buying paddy on one small form. Works without javascript; the small script shows the weight and the sum. Needs $formKey, $today, $goods, $maund, $stores, $store, $parties, $mayParty, $payments, $payment, $usualOff. Added by hand (batch 37). --}}
@php use App\Modules\MillRuns\Support\Kilos; $kg = Kilos::kg($maund); @endphp
<x-layouts.panel :title="__('paddy_buys.new')">
    <a href="{{ route('panel.paddy_buys.index') }}" class="btn-link !px-0">← {{ __('paddy_buys.title') }}</a>
    <h1 class="mb-3 text-xl font-semibold">{{ __('paddy_buys.new') }}</h1>
    <form method="POST" action="{{ route('panel.paddy_buys.store') }}" class="max-w-3xl space-y-4" novalidate data-paddy="{{ $maund / 1000 }}">@csrf
        <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
        @foreach (['form', 'form_key'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card grid gap-4 sm:grid-cols-2">
            @if ($parties !== [])<x-form.select name="party_id" :label="__('paddy_buys.fields.party_id')" :options="$parties" />@endif
            @if ($mayParty)<x-form.text name="party_name" :label="__($parties === [] ? 'paddy_buys.fields.party_id' : 'paddy_buys.fields.party_name')" maxlength="100" />@endif
            <x-form.date name="day" :label="__('paddy_buys.fields.day')" :value="$today" :max="$today" required />
            <x-form.select name="item_id" :label="__('paddy_buys.fields.item_id')" :options="$goods" :value="count($goods) === 1 ? array_key_first($goods) : null" required />
        </section>
        <section class="card space-y-3" aria-label="{{ __('paddy_buys.parts.weight') }}"><h2 class="font-semibold">{{ __('paddy_buys.parts.weight') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-form.number name="maunds" :label="__('paddy_buys.fields.maunds')" :decimals="3" :help="__('mill_runs.units.one_maund', ['kg' => $kg])" />
                <x-form.number name="kilos" :label="__('paddy_buys.fields.kilos')" :decimals="3" :help="__('paddy_buys.help.kilos')" />
                <x-form.number name="sacks" :label="__('paddy_buys.fields.sacks')" :decimals="0" />
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.number name="off" :label="__('paddy_buys.fields.off')" :value="$usualOff" :decimals="3" :help="__('paddy_buys.help.off')" />
                @include('dairy_cows::partials.radios', ['name' => 'off_how', 'label' => __('paddy_buys.fields.off_how'), 'options' => ['maund' => __('paddy_buys.off_hows.maund', ['kg' => $kg]), 'kg' => __('paddy_buys.off_hows.kg')], 'value' => 'maund'])
            </div>
            <p class="hidden rounded-lg bg-emerald-50 px-3 py-2 font-semibold" data-net data-word="{{ __('paddy_buys.live.net') }}" aria-live="polite"></p>
            <details @if ($errors->hasAny(['moisture', 'store_id'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('paddy_buys.more') }}</summary><div class="mt-2 grid gap-3 sm:grid-cols-2">
                <x-form.number name="moisture" :label="__('paddy_buys.fields.moisture')" :decimals="1" :help="__('paddy_buys.help.moisture')" />
                @if ($stores !== [])<x-form.select name="store_id" :label="__('paddy_buys.fields.store_id')" :options="$stores" :value="$store" />@endif
            </div></details>
        </section>
        <section class="card space-y-3" aria-label="{{ __('paddy_buys.parts.money') }}"><h2 class="font-semibold">{{ __('paddy_buys.parts.money') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-form.number name="maund_price" :label="__('paddy_buys.fields.maund_price')" required />
                <x-form.number name="carriage" :label="__('paddy_buys.fields.carriage')" /><x-form.number name="labour" :label="__('paddy_buys.fields.labour')" />
            </div>
            <p class="help !mt-1">{{ __('paddy_buys.help.charges') }}</p>
            <p class="hidden rounded-lg bg-emerald-50 px-3 py-2 font-semibold" data-total data-word="{{ __('paddy_buys.live.total') }}" aria-live="polite"></p>
            @include('dairy_cows::partials.radios', ['name' => 'pay', 'label' => __('paddy_buys.fields.pay'), 'options' => (array) __('paddy_buys.pays'), 'value' => 'full', 'required' => true])
            <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="paid" :label="__('paddy_buys.fields.paid')" :help="__('paddy_buys.help.paid')" /><x-form.select name="account_id" :label="__('paddy_buys.fields.account_id')" :options="$payments" :value="$payment" /></div>
            <x-form.text name="note" :label="__('paddy_buys.fields.note')" maxlength="300" />
        </section>
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-paddy]'), maund = parseFloat(form.dataset.paddy), bn = {{ app()->getLocale() === 'bn' ? 'true' : 'false' }};
            const read = (n) => parseFloat((form.elements[n]?.value ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/,/g, '')) || 0;
            const say = (v, most) => { const s = v.toLocaleString('en-IN', {maximumFractionDigits: most}); return bn ? s.replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : s; };
            const put = (box, on, text) => { box.classList.toggle('hidden', ! on); box.textContent = text; };
            const sum = () => {
                const gross = read('maunds') * maund + read('kilos'), off = form.querySelector('[name=off_how]:checked')?.value === 'kg' ? read('off') : gross * read('off') / maund, net = gross - off, price = net * read('maund_price') / maund;
                const n = form.querySelector('[data-net]'), t = form.querySelector('[data-total]');
                put(n, net > 0, n.dataset.word.replace(':gross', say(gross, 3)).replace(':off', say(off, 3)).replace(':net', say(net, 3)).replace(':maunds', say(net / maund, 2)));
                put(t, price > 0, t.dataset.word.replace(':price', '৳' + say(price, 2)));
            };
            form.addEventListener('input', sum); sum();
        })();
    </script>
</x-layouts.panel>
