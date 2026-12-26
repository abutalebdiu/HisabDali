{{-- M59.04 One sale: which animals at what price, where, to whom, the money, the costs, and whether they stay. Works without javascript; the script shows sums and the price of a kilo.
     Needs $picked, $others, $booked, $left, $waits, $party, $price, $today, $formKey, $parties, $mayParty, $payments, $payment, $ad. Added by hand (batch 36). --}}
@php use App\Modules\FatSales\Support\FatSaleSettings; $costs = ['toll', 'broker', 'transport']; @endphp
<x-layouts.panel :title="__('fat_sales.new')">
    <a href="{{ route('panel.fat_sales.index') }}" class="btn-link !px-0">← {{ __('fat_sales.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('fat_sales.new') }}</h1>
    @if ($picked->isEmpty() && $others->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ __('fat_sales.no_animals') }}</p>
    @else
        <form method="POST" action="{{ route('panel.fat_sales.store') }}" class="max-w-2xl space-y-4" novalidate data-sale>
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            <section class="card">
                <h2 class="font-semibold">{{ __('fat_sales.parts.animals') }}</h2>
                <p class="text-sm text-gray-600">{{ __('fat_sales.help.animals') }}</p>
                @error('rows')<p class="error">{{ $message }}</p>@enderror
                @foreach ($picked as $unit)@include('fat_sales::_animal', ['price' => $price])@endforeach
                @if ($others->isNotEmpty())
                    @if ($picked->isNotEmpty())<details><summary class="cursor-pointer py-3 font-medium">{{ __('fat_sales.more_animals') }}</summary>@endif
                    @foreach ($others as $unit)@include('fat_sales::_animal', ['price' => null])@endforeach
                    @if ($picked->isNotEmpty())</details>@endif
                @endif
                <p class="hidden pt-3 text-lg font-semibold" data-total data-word="{{ __('fat_sales.total') }}" aria-live="polite"></p>
                @if ($booked->isNotEmpty() && ($errors->has('booked_ok') || old('booked_ok')))<div class="pt-3">@error('booked_ok')<p class="error">{{ $message }}</p>@enderror<x-form.checkbox name="booked_ok" :label="__('fat_sales.fields.booked_ok')" /></div>@endif
                @if ($waits !== [])<div class="space-y-2 pt-3"><x-form.checkbox name="wait_ok" :label="__('fat_sales.fields.wait_ok')" /><x-form.text name="wait_reason" :label="__('fat_sales.fields.wait_reason')" maxlength="200" /></div>@endif
            </section>
            <section class="card grid gap-3 sm:grid-cols-2">
                <x-form.date name="done_on" :label="__('fat_sales.fields.done_on')" :value="$today" :max="$today" required />
                <x-form.select name="place" :label="__('fat_sales.fields.place')" :options="__('fat_sales.places')" value="haat" required />
                <x-form.text name="place_words" :label="__('fat_sales.fields.place_words')" maxlength="100" />
                <p class="self-end text-sm"><a class="underline" href="{{ $ad }}" target="_blank" rel="noopener">{{ __('fat_sales.ad') }}</a><span class="block text-xs text-gray-600">{{ __('fat_sales.help.ad') }}</span></p>
            </section>
            <section class="card grid gap-3 sm:grid-cols-2">
                <h2 class="font-semibold sm:col-span-2">{{ __('fat_sales.parts.buyer') }}</h2>
                <x-form.select name="party_id" :label="__('fat_sales.fields.party_id')" :options="$parties" :value="$party" />
                @if ($mayParty)<x-form.text name="party_name" :label="__('fat_sales.fields.party_name')" maxlength="100" />@endif
                <p class="text-sm text-gray-600 sm:col-span-2">{{ __('fat_sales.help.advance') }}</p>
                <x-form.select name="pay" :label="__('fat_sales.fields.pay')" :options="__('fat_sales.pays')" value="now" required />
                <x-form.number name="paid" :label="__('fat_sales.fields.paid')" :decimals="2" />
                <x-form.select name="payment_account_id" :label="__('fat_sales.fields.payment_account_id')" :options="$payments" :value="$payment" />
            </section>
            <details class="card" @if ($errors->hasAny($costs) || old('toll') || old('broker') || old('transport')) open @endif><summary class="cursor-pointer font-semibold">{{ __('fat_sales.parts.costs') }}</summary>
                <p class="my-2 text-sm text-gray-600">{{ __('fat_sales.help.costs') }}</p>
                <div class="grid gap-3 sm:grid-cols-3">@foreach ($costs as $cost)<x-form.number :name="$cost" :label="__('fat_sales.fields.'.$cost)" :decimals="2" />@endforeach</div>
            </details>
            <details class="card" @if ($errors->hasAny(['keep_until', 'keep_words']) || old('keep_until')) open @endif><summary class="cursor-pointer font-semibold">{{ __('fat_sales.parts.keep') }}</summary>
                <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.date name="keep_until" :label="__('fat_sales.fields.keep_until')" :help="__('fat_sales.help.keep')" /><x-form.text name="keep_words" :label="__('fat_sales.fields.keep_words')" maxlength="200" :help="__('fat_sales.help.keep_words')" /></div>
            </details>
            <section class="card"><x-form.text name="note" :label="__('fat_sales.fields.note')" maxlength="300" /></section>
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
        </form>
        <script>
            (() => {
                const form = document.querySelector('[data-sale]'), out = form?.querySelector('[data-total]');
                if (!out) return;
                const n = (i) => parseFloat((i?.value || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
                const taka = (v) => '৳' + v.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
                const show = () => {
                    let sum = 0;
                    form.querySelectorAll('[data-animal]').forEach((row) => {
                        const [price, kg] = [...row.querySelectorAll('input')].map(n), kilo = row.querySelector('[data-kilo]');
                        sum += price;
                        kilo.classList.toggle('hidden', !(price > 0 && kg > 0));
                        kilo.textContent = kilo.dataset.word + ': ' + taka(kg > 0 ? price / kg : 0);
                    });
                    out.classList.toggle('hidden', sum <= 0);
                    out.textContent = out.dataset.word + ': ' + taka(sum);
                };
                form.addEventListener('input', show); show();
            })();
        </script>
    @endif
</x-layouts.panel>
