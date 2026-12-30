{{--
    M85.02 The rows of fish and, when bought, their price. For a new cycle and
    for more fish. Works without javascript; the small script shows the number
    that kilos make. Needs $origin, $lots, $mayBuy, $mayParty, $parties,
    $payments, $payment, $names, $shown, $most. Added by hand (batch 47).
--}}
@php
    use App\Support\Display; $w = fn (string $k, array $v = []) => __('fish_cycles.'.$k, $v); $bought = $origin === 'bought'; $own = $origin === 'own';
    $old = (array) old('rows', []); $filled = collect($old)->keys()->contains(fn ($i) => (int) $i >= $shown); $lotNames = array_map(fn ($l) => is_array($l) ? $l['label'] : $l, $lots);
@endphp
<input type="hidden" name="origin" value="{{ $origin }}">
<fieldset class="card space-y-3" data-fish><legend class="float-left mb-1 w-full font-semibold">{{ $w('form.fish') }}</legend>
    <p class="help clear-both">{{ $w('form.count') }}</p>
    @foreach (['rows', 'origin'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($own && $lots === [])<p class="help">{{ $w('form.no_lots') }}</p>@endif
    <datalist id="fish-names">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
    @for ($i = 0; $i < $most; $i++)
        @if ($i === $shown)<details class="space-y-3" @if ($filled) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">+ {{ $w('form.more_rows') }}</summary>@endif
        <div @class(['rounded-lg border border-gray-200 p-3', 'mt-3' => $i >= $shown]) role="group" aria-label="{{ $w('form.row', ['n' => Display::quantity($i + 1)]) }}" data-row>
            @if ($own && $lotNames !== [])<div class="mb-3"><x-form.select :name="'rows['.$i.'][hatch_lot_id]'" :label="$w('fields.row_hatch_lot_id')" :options="$lotNames" /></div>@endif
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="col-span-2 sm:col-span-1"><x-form.text :name="'rows['.$i.'][name]'" :label="$w('fields.row_name')" maxlength="60" list="fish-names" autocomplete="off" /></div>
                <div class="col-span-2 sm:col-span-1"><x-form.number :name="'rows['.$i.'][heads]'" :label="$w('fields.row_heads')" :decimals="0" class="text-lg" data-heads /></div>
                <x-form.number :name="'rows['.$i.'][kg]'" :label="$w('fields.row_kg')" :decimals="3" data-kg />
                <x-form.number :name="'rows['.$i.'][per_kg]'" :label="$w('fields.row_per_kg')" :decimals="2" data-per />
            </div>
            <p class="mt-1 hidden text-sm font-semibold text-emerald-800" data-pieces data-word="{{ $w('form.pieces', ['n' => '#']) }}" aria-live="polite"></p>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                <x-form.text :name="'rows['.$i.'][size]'" :label="$w('fields.row_size')" maxlength="60" :placeholder="$i === 0 ? $w('form.size_help') : null" />
                @if ($origin !== 'had')<x-form.number :name="'rows['.$i.'][dead]'" :label="$w('fields.row_dead')" :decimals="0" />@endif
                @if ($bought && $mayBuy)<x-form.number :name="'rows['.$i.'][amount]'" :label="$w('fields.row_amount')" />@endif
                @if ($own && $mayBuy)<x-form.number :name="'rows['.$i.'][worth]'" :label="$w('fields.row_worth')" />@endif
            </div>
        </div>
    @endfor
    @if ($most > $shown)</details>@endif
    @if ($own)<p class="help">{{ $w('form.own_help') }}</p>@endif
</fieldset>
@if ($origin !== 'had')
    @if ($bought && $mayBuy)
        <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ $w('form.price') }}</legend>
            <p class="help clear-both">{{ $w('form.price_help') }}</p>
            <x-form.number name="amount" :label="$w('fields.amount')" class="text-lg" />
            <div class="flex flex-wrap gap-2 text-sm">@foreach (['now', 'part', 'due'] as $pay)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="pay" value="{{ $pay }}" class="h-5 w-5" @checked(old('pay', 'now') === $pay)> {{ __('livestock_books.pays.buy.'.$pay) }}</label>@endforeach</div>
            @error('pay')<p class="error">{{ $message }}</p>@enderror
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.number name="paid" :label="$w('fields.paid')" />
                <x-form.select name="payment_account_id" :label="$w('fields.payment_account_id')" :options="$payments" :value="$payment" />
                <x-form.select name="party_id" :label="$w('fields.party_id')" :options="$parties" />
                @if ($mayParty)<x-form.text name="party_name" :label="$w('fields.party_name')" maxlength="100" />@endif
                <x-form.number name="transport" :label="$w('fields.transport')" />
            </div>
        </fieldset>
    @endif
    <section class="card"><x-form.text name="source" :label="$w('fields.source')" maxlength="120" /></section>
@endif
<script>
    (() => {
        const n = (el) => el ? parseFloat(el.value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0 : 0;
        document.querySelectorAll('[data-fish] [data-row]').forEach((row) => {
            const out = row.querySelector('[data-pieces]');
            const show = () => {
                const sum = n(row.querySelector('[data-heads]')) ? 0 : Math.round(n(row.querySelector('[data-kg]')) * n(row.querySelector('[data-per]')));
                out.classList.toggle('hidden', sum <= 0);
                out.textContent = out.dataset.word.replace('#', sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD'));
            };
            row.addEventListener('input', show); show();
        });
    })();
</script>
