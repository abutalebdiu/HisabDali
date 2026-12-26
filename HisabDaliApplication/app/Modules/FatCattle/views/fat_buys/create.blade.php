{{-- M59.01 Buying one or several animals on one day at one place. Works without javascript; the small script shows the sums. Needs $formKey, $today, $lots, $lot, $kinds, $parties, $mayParty, $payments, $payment, $rows. Added by hand (batch 36). --}}
@php
    use App\Modules\FatCattle\Support\FatBuys;
    $filled = collect((array) old('rows', []))->keys()->map(fn ($i) => (int) $i)->max() ?? -1; $filled = max($filled, collect($errors->keys())->map(fn ($k) => preg_match('/^rows\.(\d+)\./', $k, $m) ? (int) $m[1] : -1)->max() ?? -1); $shown = max(1, min($rows[1], $filled + 1));
@endphp
<x-layouts.panel :title="__('fat_buys.new')">
    <a href="{{ route('panel.fat_buys.index') }}" class="btn-link !px-0">← {{ __('fat_buys.title') }}</a>
    <h1 class="text-xl font-semibold">{{ __('fat_buys.new') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('fat_buys.help.form') }} <a class="underline" href="{{ route('panel.fat_cattle.create') }}">{{ __('fat_cattle.new') }}</a></p>
    <form method="POST" action="{{ route('panel.fat_buys.store') }}" class="max-w-3xl space-y-4" novalidate data-buy>@csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form', 'form_key', 'rows', 'unit'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.date name="done_on" :label="__('fat_buys.fields.done_on')" :value="$today" :max="$today" required />
            @include('dairy_cows::partials.radios', ['name' => 'place', 'label' => __('fat_buys.fields.place'), 'options' => (array) __('fat_cattle.places'), 'value' => 'haat', 'required' => true])
            <x-form.text name="place_name" :label="__('fat_buys.fields.place_name')" maxlength="100" />
            <div class="space-y-3">@if ($lots !== [])<x-form.select name="lot_id" :label="__('fat_cattle.fields.lot_id')" :options="$lots" :value="$lot ?? array_key_first($lots)" />@endif
                <x-form.text name="lot_name" :label="__('fat_buys.fields.lot_name')" maxlength="100" :help="__('fat_buys.help.lot_name')" /></div>
        </section>
        <section class="card">@include('fat_cattle::partials.unit')</section>
        @for ($i = 0; $i < $shown; $i++)@include('fat_cattle::fat_buys._row')@endfor
        @php $next = $shown; @endphp
        @while ($next < $rows[1])
            @php $until = min($rows[1], $next + ($next === $shown ? $rows[0] : 6)); @endphp
            <details class="rounded-xl border border-dashed border-gray-300 p-3"><summary class="cursor-pointer font-medium text-emerald-700">+ {{ __('fat_buys.more_animals', ['from' => \App\Support\Display::number($next + 1), 'to' => \App\Support\Display::number($until)]) }}</summary><div class="mt-3 space-y-4">@for ($i = $next; $i < $until; $i++)@include('fat_cattle::fat_buys._row')@endfor</div></details>
            @php $next = $until; @endphp
        @endwhile
        <section class="card space-y-3" aria-label="{{ __('fat_buys.parts.costs') }}"><h2 class="font-semibold">{{ __('fat_buys.parts.costs') }}</h2><p class="help">{{ __('fat_buys.help.costs') }}</p>
            <div class="grid gap-3 sm:grid-cols-3">@foreach (FatBuys::COSTS as $c)<x-form.number :name="$c" :label="__('fat_buys.fields.'.$c)" />@endforeach</div>
            @include('dairy_cows::partials.radios', ['name' => 'shared', 'label' => __('fat_buys.fields.shared'), 'options' => (array) __('fat_buys.shared'), 'value' => 'price'])
        </section>
        <section class="card space-y-3" aria-label="{{ __('fat_buys.parts.pay') }}"><h2 class="font-semibold">{{ __('fat_buys.parts.pay') }}</h2>
            <p class="hidden font-semibold" data-total data-word="{{ __('fat_buys.live_total') }}" aria-live="polite"></p>
            @include('dairy_cows::partials.radios', ['name' => 'pay', 'label' => __('fat_buys.fields.pay'), 'options' => (array) __('fat_buys.pays'), 'value' => 'now', 'required' => true])
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.number name="paid" :label="__('fat_buys.fields.paid')" /><x-form.select name="payment_account_id" :label="__('fat_buys.fields.payment_account_id')" :options="$payments" :value="$payment" :help="__('fat_buys.help.account')" />
                <x-form.select name="party_id" :label="__('fat_buys.fields.party_id')" :options="$parties" :help="__('fat_buys.help.party')" />@if ($mayParty)<x-form.text name="party_name" :label="__('fat_buys.fields.party_name')" maxlength="100" />@endif
            </div>
            <x-form.text name="note" :label="__('fat_buys.fields.note')" maxlength="300" />
        </section>
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-buy]'), out = form.querySelector('[data-total]'), bn = {{ app()->getLocale() === 'bn' ? 'true' : 'false' }};
            const read = (v) => parseFloat(v.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/,/g, '')) || 0;
            const say = (v) => { const s = v.toLocaleString('en-IN'); return '৳' + (bn ? s.replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : s); };
            const sum = () => {
                const prices = [...form.querySelectorAll('[name$="[price]"]')].map((e) => read(e.value)), costs = ['toll', 'broker', 'transport'].map((n) => read(form.elements[n].value)), all = (l) => l.reduce((a, b) => a + b, 0);
                out.classList.toggle('hidden', all(prices) <= 0);
                out.textContent = out.dataset.word.replace(':price', say(all(prices))).replace(':costs', say(all(costs))).replace(':total', say(all(prices) + all(costs)));
            };
            form.addEventListener('input', sum); sum();
        })();
    </script>
</x-layouts.panel>
